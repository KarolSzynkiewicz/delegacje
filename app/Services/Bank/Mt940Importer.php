<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use App\Models\BankImportAttempt;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Import wyciągu (MT940 / CSV BPN / CSV Qonto): parsuje komunikaty, zakłada/dopasowuje konto,
 * zapisuje operacje bez dubli (fingerprint per konto + hash pliku).
 */
class Mt940Importer
{
    public function __construct(
        private readonly Mt940Parser $parser,
        private readonly BanquePopulaireNordCsvParser $bpnCsvParser,
        private readonly QontoCsvParser $qontoCsvParser,
        private readonly SocieteGeneraleCsvParser $sgCsvParser,
        private readonly CreditAgricolePdfParser $caPdfParser,
        private readonly QontoPdfParser $qontoPdfParser,
        private readonly MbankPdfParser $mbankPdfParser,
        private readonly BanquePopulaireNordPdfParser $bpnPdfParser,
        private readonly SocieteGeneralePdfParser $sgPdfParser,
        private readonly WisePdfParser $wisePdfParser,
        private readonly BnpParibasPdfParser $bnpPdfParser,
        private readonly RevolutPdfParser $revolutPdfParser,
        private readonly PdfTextExtractor $pdfExtractor,
        private readonly BankStatementDetector $detector,
        private readonly BankTransactionMatcher $matcher,
        private readonly BankImportAttemptLogger $attempts,
    ) {}

    /**
     * Podgląd rachunków z pliku + dopasowanie do istniejących kont w systemie.
     *
     * @return list<array{
     *     account_identification: string,
     *     currency: string,
     *     transaction_count: int,
     *     account: ?BankAccount
     * }>
     */
    public function previewAccounts(string $content, ?BankAccount $fallbackAccount = null): array
    {
        $statements = $this->parseStatements($content, $fallbackAccount);
        $byId = [];

        foreach ($statements as $statement) {
            $id = BankAccount::normalizeAccountId($statement['account_identification']);
            if ($id === '') {
                continue;
            }
            if (! isset($byId[$id])) {
                $byId[$id] = [
                    'account_identification' => $id,
                    'currency' => (string) ($statement['currency'] ?? 'PLN'),
                    'transaction_count' => 0,
                    'account' => $this->findAccountByIdentification($id) ?? $fallbackAccount,
                ];
            }
            $byId[$id]['transaction_count'] += count($statement['transactions']);
            if (($statement['currency'] ?? null) && ! filled($byId[$id]['currency'])) {
                $byId[$id]['currency'] = (string) $statement['currency'];
            }
        }

        return array_values($byId);
    }

    /**
     * Podgląd operacji z pliku: nowe / już w systemie / propozycje wzbogacenia (np. PDF po MT940).
     * Nic nie zapisuje.
     *
     * @return list<array<string, mixed>>
     */
    public function previewLines(string $content, ?BankAccount $fallbackAccount = null): array
    {
        $statements = $this->parseStatements($content, $fallbackAccount);
        $grouped = [];

        foreach ($statements as $statement) {
            $id = BankAccount::normalizeAccountId($statement['account_identification']);
            if ($id === '') {
                continue;
            }
            foreach ($statement['transactions'] as $tx) {
                $grouped[$id][] = $tx;
            }
        }

        $rows = [];
        foreach ($grouped as $id => $txs) {
            $account = $this->findAccountByIdentification($id) ?? (
                $fallbackAccount && BankAccount::normalizeAccountId(
                    (string) ($fallbackAccount->account_identification ?: $fallbackAccount->iban)
                ) === $id
                    ? $fallbackAccount
                    : null
            );

            $matched = $account
                ? $this->matcher->match($account, $txs)
                : array_map(static fn (array $tx) => [
                    'tx' => $tx,
                    'existing' => null,
                    'match_status' => 'new',
                    'enrich_proposal' => [],
                ], $txs);

            foreach ($matched as $item) {
                $tx = $item['tx'];
                $found = $item['existing'];
                $status = $item['match_status'];
                $presented = $this->presentParsedTransaction($tx);
                // Tytuł ręczny tylko gdy już jest w bazie — nie seeduj opisem z wyciągu.
                $custom = $found ? trim((string) $found->title) : '';
                $shown = $custom !== '' ? mb_substr($custom, 0, 255) : '';
                $suggested = $presented['title'];
                $existingCp = $found ? trim((string) ($found->counterparty_name ?? '')) : '';
                $existingInfo = $found ? trim((string) ($found->information ?? '')) : '';

                $rows[] = [
                    'fingerprint' => (string) $tx['fingerprint'],
                    'account_identification' => $id,
                    'account_label' => $account?->shortLabel() ?? $id,
                    'company_name' => $account?->company?->name,
                    'value_date' => (string) $tx['value_date'],
                    'debit_credit' => (string) $tx['debit_credit'],
                    'amount' => (string) $tx['amount'],
                    'currency' => (string) ($tx['currency'] ?? 'PLN'),
                    'counterparty' => $presented['counterparty'],
                    'exists' => $found !== null,
                    'match_status' => $status,
                    'existing_id' => $found?->id,
                    'existing_counterparty' => $existingCp,
                    'existing_information' => $existingInfo === '' ? '' : $existingInfo,
                    'enrich_proposal' => $item['enrich_proposal'],
                    'apply_enrich' => $status === 'enrich',
                    'title' => $shown,
                    'original' => $shown,
                    'suggested' => $suggested,
                    'title_truncated' => mb_strlen($suggested) > 255
                        || ($custom !== '' && mb_strlen($custom) > 255),
                ];
            }
        }

        return $rows;
    }

    /**
     * Zapisuje tytuły zmienione na podglądzie. Puste pole czyści ręczny tytuł.
     *
     * @param  list<array{fingerprint?: string, account_identification?: string, title?: string, original?: string}>  $rows
     */
    public function applyTitleEdits(array $rows): int
    {
        $changed = 0;

        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            $original = trim((string) ($row['original'] ?? ''));
            if ($title === $original || blank($row['fingerprint'] ?? null) || blank($row['account_identification'] ?? null)) {
                continue;
            }

            $account = $this->findAccountByIdentification((string) $row['account_identification']);
            if ($account === null) {
                continue;
            }

            $tx = null;
            $existingId = (int) ($row['existing_id'] ?? 0);
            if ($existingId > 0) {
                $tx = BankTransaction::query()
                    ->where('bank_account_id', $account->id)
                    ->whereKey($existingId)
                    ->first();
            }
            if ($tx === null) {
                $tx = BankTransaction::query()
                    ->where('bank_account_id', $account->id)
                    ->where('fingerprint', (string) $row['fingerprint'])
                    ->first();
            }
            if ($tx === null) {
                continue;
            }

            $tx->title = $title !== '' ? mb_substr($title, 0, 255) : null;
            $tx->save();
            $changed++;
        }

        return $changed;
    }

    /**
     * Operacje dopisane z palca na podglądzie, podpięte pod wyciąg z tego importu.
     *
     * @param  list<BankStatementImport>  $imports
     * @param  list<array{uid?: string, account_identification?: string, value_date?: string, debit_credit?: string, amount?: string, title?: string}>  $manualRows
     */
    public function addManualLines(array $imports, array $manualRows): int
    {
        $byAccount = [];
        foreach ($imports as $import) {
            $byAccount[(int) $import->bank_account_id] = $import;
        }

        $created = 0;
        foreach ($manualRows as $row) {
            $account = $this->findAccountByIdentification((string) ($row['account_identification'] ?? ''));
            if ($account === null) {
                throw new InvalidArgumentException('Nie ma rachunku dla dopisanej operacji.');
            }

            $import = $byAccount[(int) $account->id] ?? null;
            if ($import === null) {
                throw new InvalidArgumentException('Dopisana operacja nie należy do rachunku z tego pliku.');
            }

            $date = \Carbon\Carbon::parse((string) $row['value_date']);
            $title = trim((string) ($row['title'] ?? ''));
            $uid = (string) ($row['uid'] ?? '');

            try {
                BankTransaction::create([
                    'company_id' => $account->company_id,
                    'bank_account_id' => $account->id,
                    'bank_statement_import_id' => $import->id,
                    'value_date' => $date->toDateString(),
                    'entry_date' => $date->toDateString(),
                    'debit_credit' => $row['debit_credit'] === 'C' ? 'C' : 'D',
                    'amount' => $row['amount'],
                    'currency' => $account->currency ?: 'PLN',
                    'information' => $title !== '' ? $title : null,
                    'title' => $title !== '' ? mb_substr($title, 0, 255) : null,
                    'fingerprint' => hash('sha256', 'manual|'.$account->id.'|'.$uid),
                    'period_year' => (int) $date->format('Y'),
                    'period_month' => (int) $date->format('n'),
                ]);
                $created++;
            } catch (UniqueConstraintViolationException) {
                // Ten sam wiersz zatwierdzony drugi raz.
            }
        }

        return $created;
    }

    public function findAccountByIdentification(string $accountIdentification): ?BankAccount
    {
        $id = BankAccount::normalizeAccountId($accountIdentification);
        if ($id === '') {
            return null;
        }

        $found = BankAccount::query()
            ->with('company:id,name')
            ->where(function ($q) use ($id) {
                $q->where('account_identification', $id)
                    ->orWhere('iban', $id);
            })
            ->first();

        if ($found) {
            return $found;
        }

        // FR: krajowy numer / RIB (10–23 cyfry) vs pełny IBAN FR… przechowywany w spółce.
        if (preg_match('/^\d{10,23}$/', $id)) {
            return BankAccount::query()
                ->with('company:id,name')
                ->where(function ($q) use ($id) {
                    $q->where('iban', 'like', 'FR%'.$id)
                        ->orWhere('iban', 'like', 'FR%'.$id.'%')
                        ->orWhere('account_identification', 'like', '%'.$id);
                })
                ->first();
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $previewDecisions  wiersze z podglądu (fingerprint → apply_enrich)
     * @return list<BankStatementImport>
     */
    public function importString(
        string $content,
        Company $company,
        ?User $importedBy = null,
        ?string $originalFilename = null,
        ?BankAccount $account = null,
        ?BankAccount $accountFallback = null,
        array $previewDecisions = [],
    ): array {
        $format = $this->detector->detect($content);
        $statements = $this->parseStatements($content, $account ?? $accountFallback);
        $sha = hash('sha256', $content);
        $imports = [];
        $importFormat = match ($format) {
            BankStatementDetector::FORMAT_BPN_CSV => BankStatementImport::FORMAT_BPN_CSV,
            BankStatementDetector::FORMAT_QONTO_CSV => BankStatementImport::FORMAT_QONTO_CSV,
            BankStatementDetector::FORMAT_SG_CSV => BankStatementImport::FORMAT_SG_CSV,
            BankStatementDetector::FORMAT_CA_PDF => BankStatementImport::FORMAT_CA_PDF,
            BankStatementDetector::FORMAT_QONTO_PDF => BankStatementImport::FORMAT_QONTO_PDF,
            BankStatementDetector::FORMAT_MBANK_PDF => BankStatementImport::FORMAT_MBANK_PDF,
            BankStatementDetector::FORMAT_BPN_PDF => BankStatementImport::FORMAT_BPN_PDF,
            BankStatementDetector::FORMAT_SG_PDF => BankStatementImport::FORMAT_SG_PDF,
            BankStatementDetector::FORMAT_WISE_PDF => BankStatementImport::FORMAT_WISE_PDF,
            BankStatementDetector::FORMAT_BNP_PDF => BankStatementImport::FORMAT_BNP_PDF,
            BankStatementDetector::FORMAT_REVOLUT_PDF => BankStatementImport::FORMAT_REVOLUT_PDF,
            default => BankStatementImport::FORMAT_MT940,
        };
        $decisionsByFp = collect($previewDecisions)->keyBy(fn (array $row) => (string) ($row['fingerprint'] ?? ''));

        foreach ($statements as $statement) {
            $imports[] = DB::transaction(function () use ($statement, $company, $importedBy, $originalFilename, $account, $sha, $content, $importFormat, $decisionsByFp) {
                $fileAccountId = BankAccount::normalizeAccountId($statement['account_identification']);
                $currency = $statement['currency'] ?? 'PLN';

                if ($account !== null) {
                    if ($account->company_id !== $company->id) {
                        throw new InvalidArgumentException('Wybrane konto bankowe nie należy do tej spółki.');
                    }
                    $this->assertAccountMatchesStatement($account, $fileAccountId);
                    $bankAccount = $account;
                    if ($fileAccountId !== '') {
                        $this->syncAccountMeta($bankAccount, $fileAccountId, $currency);
                    } elseif (filled($currency) && ! filled($bankAccount->currency)) {
                        $bankAccount->currency = $currency;
                        $bankAccount->save();
                    }
                } else {
                    if ($fileAccountId === '') {
                        throw new InvalidArgumentException(
                            'Plik CSV nie zawiera numeru rachunku. Uruchom import z listy rachunku (Impek).'
                        );
                    }
                    $bankAccount = $this->resolveAccount($company, $fileAccountId, $currency);
                }

                $bankLabel = match ($importFormat) {
                    BankStatementImport::FORMAT_QONTO_CSV,
                    BankStatementImport::FORMAT_QONTO_PDF => ['code' => 'qonto', 'name' => 'Qonto'],
                    BankStatementImport::FORMAT_SG_CSV,
                    BankStatementImport::FORMAT_SG_PDF => ['code' => 'sg', 'name' => 'Société Générale'],
                    BankStatementImport::FORMAT_BPN_CSV,
                    BankStatementImport::FORMAT_BPN_PDF => ['code' => 'bpn', 'name' => 'Banque Populaire'],
                    BankStatementImport::FORMAT_CA_PDF => ['code' => 'ca', 'name' => 'Credit Agricole'],
                    BankStatementImport::FORMAT_MBANK_PDF => ['code' => 'mbank', 'name' => 'mBank'],
                    BankStatementImport::FORMAT_WISE_PDF => ['code' => 'wise', 'name' => 'Wise'],
                    BankStatementImport::FORMAT_BNP_PDF => ['code' => 'paribas', 'name' => 'BNP Paribas'],
                    BankStatementImport::FORMAT_REVOLUT_PDF => ['code' => 'revolut', 'name' => 'Revolut'],
                    default => null,
                };
                if ($bankLabel !== null
                    && (! filled($bankAccount->bank_code) || $bankAccount->bank_code === 'other')) {
                    $bankAccount->bank_code = $bankLabel['code'];
                    if (! filled($bankAccount->name) || str_starts_with((string) $bankAccount->name, 'Konto ')) {
                        $last4 = strlen($fileAccountId) >= 4 ? substr($fileAccountId, -4) : null;
                        $bankAccount->name = $last4
                            ? "{$bankLabel['name']} {$currency} …{$last4}"
                            : "{$bankLabel['name']} {$currency}";
                    }
                    $bankAccount->save();
                }

                $ownerCompanyId = (int) $bankAccount->company_id;

                $existing = BankStatementImport::query()
                    ->where('bank_account_id', $bankAccount->id)
                    ->where('content_sha256', $sha)
                    ->first();
                if ($existing) {
                    // Flaga runtime (bez zapisu) — ten sam plik (SHA), nic nie dodano.
                    $existing->setAttribute('skipped_duplicate_file', true);
                    $this->logNoNew($bankAccount, $existing, $importedBy, $statement);

                    return $existing;
                }

                $path = $this->storeRaw($ownerCompanyId, $sha, $content, $originalFilename);

                $import = BankStatementImport::create([
                    'company_id' => $ownerCompanyId,
                    'bank_account_id' => $bankAccount->id,
                    'format' => $importFormat,
                    'transaction_reference' => $statement['transaction_reference'],
                    'statement_number' => $statement['statement_number'],
                    'statement_sequence' => $statement['statement_sequence'],
                    'opening_balance_date' => $statement['opening_balance_date'],
                    'opening_balance_dc' => $statement['opening_balance_dc'],
                    'opening_balance' => $statement['opening_balance'],
                    'closing_balance_date' => $statement['closing_balance_date'],
                    'closing_balance_dc' => $statement['closing_balance_dc'],
                    'closing_balance' => $statement['closing_balance'],
                    'currency' => $statement['currency'],
                    'original_filename' => $originalFilename,
                    'content_sha256' => $sha,
                    'storage_path' => $path,
                    'transaction_count' => count($statement['transactions']),
                    'status' => BankStatementImport::STATUS_IMPORTED,
                    'imported_by' => $importedBy?->id,
                    'imported_at' => now(),
                ]);

                $created = 0;
                $duplicates = 0;
                $enriched = 0;
                $createdMonths = [];
                $matched = $this->matcher->match($bankAccount, $statement['transactions']);

                foreach ($matched as $item) {
                    $tx = $item['tx'];
                    $status = $item['match_status'];
                    $existingTx = $item['existing'];
                    $proposal = $item['enrich_proposal'];

                    if ($status === 'same') {
                        $duplicates++;

                        continue;
                    }

                    if ($status === 'enrich' && $existingTx !== null) {
                        $decision = $decisionsByFp->get((string) ($tx['fingerprint'] ?? ''));
                        $apply = $decision === null
                            ? true
                            : filter_var($decision['apply_enrich'] ?? true, FILTER_VALIDATE_BOOLEAN);
                        if ($apply && $proposal !== []) {
                            if ($this->matcher->applyEnrichment($existingTx, $proposal)) {
                                $enriched++;
                            } else {
                                $duplicates++;
                            }
                        } else {
                            $duplicates++;
                        }

                        continue;
                    }

                    try {
                        $valueDate = \Carbon\Carbon::parse($tx['value_date']);
                        BankTransaction::create([
                            'company_id' => $ownerCompanyId,
                            'bank_account_id' => $bankAccount->id,
                            'bank_statement_import_id' => $import->id,
                            'value_date' => $tx['value_date'],
                            'entry_date' => $tx['entry_date'],
                            'debit_credit' => $tx['debit_credit'],
                            'amount' => $tx['amount'],
                            'currency' => $tx['currency'],
                            'funds_code' => $tx['funds_code'] ?? null,
                            'transaction_type' => $tx['transaction_type'] ?? null,
                            'customer_reference' => $tx['customer_reference'] ?? null,
                            'bank_reference' => $tx['bank_reference'] ?? null,
                            'supplementary_details' => $tx['supplementary_details'] ?? null,
                            'information' => $tx['information'] ?? null,
                            'counterparty_name' => $tx['counterparty_name'] ?? null,
                            'counterparty_iban' => $tx['counterparty_iban'] ?? null,
                            'counterparty_account' => $tx['counterparty_account'] ?? null,
                            'counterparty_bic' => $tx['counterparty_bic'] ?? null,
                            'fingerprint' => $tx['fingerprint'],
                            'raw_61' => $tx['raw_61'] ?? null,
                            'raw_86' => $tx['raw_86'] ?? null,
                            'period_year' => (int) $valueDate->format('Y'),
                            'period_month' => (int) $valueDate->format('n'),
                        ]);
                        $created++;
                        $createdMonths[$valueDate->format('Y-n')] = [(int) $valueDate->format('Y'), (int) $valueDate->format('n')];
                    } catch (UniqueConstraintViolationException) {
                        $duplicates++;
                    }
                }

                $import->forceFill([
                    'created_count' => $created,
                    'duplicate_count' => $duplicates,
                ])->save();
                $import->setAttribute('enriched_count', $enriched);

                $this->logStatementMonths($bankAccount, $import, $importedBy, $statement, $createdMonths);

                return $import->fresh()?->setAttribute('enriched_count', $enriched) ?? $import;
            });
        }

        return $imports;
    }

    public function importFile(string $absolutePath, Company $company, ?User $importedBy = null, ?BankAccount $account = null): array
    {
        if (! is_readable($absolutePath)) {
            throw new InvalidArgumentException("Nie można odczytać pliku: {$absolutePath}");
        }

        return $this->importString(
            file_get_contents($absolutePath) ?: '',
            $company,
            $importedBy,
            basename($absolutePath),
            $account,
        );
    }

    /**
     * @param  array<string, mixed>  $statement
     * @param  array<string, array{0: int, 1: int}>  $createdMonths
     */
    private function logStatementMonths(
        BankAccount $account,
        BankStatementImport $import,
        ?User $user,
        array $statement,
        array $createdMonths,
    ): void {
        $months = $createdMonths;
        foreach ($statement['transactions'] as $tx) {
            if (empty($tx['value_date'])) {
                continue;
            }
            $date = \Carbon\Carbon::parse($tx['value_date']);
            $key = $date->format('Y-n');
            $months[$key] ??= [(int) $date->format('Y'), (int) $date->format('n')];
        }

        if ($months === []) {
            $fallback = $statement['closing_balance_date'] ?? $statement['opening_balance_date'] ?? null;
            if ($fallback) {
                $date = \Carbon\Carbon::parse($fallback);
                $months[$date->format('Y-n')] = [(int) $date->format('Y'), (int) $date->format('n')];
            }
        }

        foreach ($months as $key => [$year, $month]) {
            $this->attempts->record(
                $account,
                $year,
                $month,
                isset($createdMonths[$key]) ? BankImportAttempt::IMPORTED : BankImportAttempt::NO_NEW,
                $user,
                $import,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $statement
     */
    private function logNoNew(BankAccount $account, BankStatementImport $existing, ?User $user, array $statement): void
    {
        $fallback = $statement['closing_balance_date']
            ?? $statement['opening_balance_date']
            ?? $existing->closing_balance_date
            ?? $existing->imported_at;
        if (! $fallback) {
            return;
        }

        $date = \Carbon\Carbon::parse($fallback);
        $this->attempts->record(
            $account,
            (int) $date->format('Y'),
            (int) $date->format('n'),
            BankImportAttempt::NO_NEW,
            $user,
            $existing,
        );
    }

    /**
     * @param  array<string, mixed>  $tx
     * @return array{title: string, counterparty: string}
     */
    private function presentParsedTransaction(array $tx): array
    {
        $ghost = new BankTransaction([
            'information' => $tx['information'] ?? null,
            'raw_86' => $tx['raw_86'] ?? null,
            'counterparty_name' => $tx['counterparty_name'] ?? null,
            'transaction_type' => $tx['transaction_type'] ?? null,
            'customer_reference' => $tx['customer_reference'] ?? null,
            'supplementary_details' => $tx['supplementary_details'] ?? null,
        ]);
        $info = $ghost->statementInformation();

        return [
            'title' => $info === '—' ? '' : $info,
            'counterparty' => $ghost->displayCounterpartyName() ?? '',
        ];
    }

    private function assertAccountMatchesStatement(BankAccount $account, string $fileAccountId): void
    {
        // CSV bez nagłówka rachunku — ufamy intended_account z Impek.
        if ($fileAccountId === '') {
            return;
        }

        $known = array_values(array_filter([
            BankAccount::normalizeAccountId((string) $account->account_identification),
            $account->iban ? BankAccount::normalizeAccountId($account->iban) : null,
        ]));

        if (in_array($fileAccountId, $known, true)) {
            return;
        }

        foreach ($known as $knownId) {
            if ($knownId !== '' && (str_contains($knownId, $fileAccountId) || str_contains($fileAccountId, $knownId))) {
                return;
            }
        }

        $expected = $account->iban ?: $account->account_identification;
        throw new InvalidArgumentException(
            "Plik dotyczy rachunku {$fileAccountId}, a wybrano {$expected}."
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parseStatements(string $content, ?BankAccount $fallbackAccount = null): array
    {
        $format = $this->detector->detect($content);
        $statements = match ($format) {
            BankStatementDetector::FORMAT_BPN_CSV => $this->bpnCsvParser->parse($content),
            BankStatementDetector::FORMAT_QONTO_CSV => $this->qontoCsvParser->parse($content),
            BankStatementDetector::FORMAT_SG_CSV => $this->sgCsvParser->parse($content),
            BankStatementDetector::FORMAT_CA_PDF => $this->caPdfParser->parse($this->pdfExtractor->extract($content)),
            BankStatementDetector::FORMAT_QONTO_PDF => $this->qontoPdfParser->parse($this->pdfExtractor->extract($content)),
            BankStatementDetector::FORMAT_MBANK_PDF => $this->mbankPdfParser->parse($this->pdfExtractor->extract($content)),
            BankStatementDetector::FORMAT_BPN_PDF => $this->bpnPdfParser->parse($this->pdfExtractor->extract($content)),
            BankStatementDetector::FORMAT_SG_PDF => $this->sgPdfParser->parse($this->pdfExtractor->extract($content)),
            BankStatementDetector::FORMAT_WISE_PDF => $this->wisePdfParser->parse($this->pdfExtractor->extract($content)),
            BankStatementDetector::FORMAT_BNP_PDF => $this->bnpPdfParser->parse($this->pdfExtractor->extract($content)),
            BankStatementDetector::FORMAT_REVOLUT_PDF => $this->revolutPdfParser->parse($this->pdfExtractor->extract($content)),
            default => $this->parser->parse($content),
        };

        foreach ($statements as $i => $statement) {
            $id = BankAccount::normalizeAccountId((string) ($statement['account_identification'] ?? ''));
            if ($id !== '') {
                continue;
            }
            if ($fallbackAccount === null) {
                throw new InvalidArgumentException(
                    'Plik CSV nie zawiera numeru rachunku. Uruchom import z listy rachunku (Impek).'
                );
            }
            $fallbackId = BankAccount::normalizeAccountId(
                (string) ($fallbackAccount->account_identification ?: $fallbackAccount->iban)
            );
            if ($fallbackId === '') {
                throw new InvalidArgumentException(
                    'Wybrany rachunek nie ma numeru — uzupełnij IBAN lub identyfikator konta.'
                );
            }
            $statements[$i]['account_identification'] = $fallbackId;
            if (! filled($statements[$i]['currency'] ?? null) && filled($fallbackAccount->currency)) {
                $statements[$i]['currency'] = $fallbackAccount->currency;
            }
        }

        return $statements;
    }

    private function resolveAccount(Company $company, string $accountIdentification, string $currency): BankAccount
    {
        $id = BankAccount::normalizeAccountId($accountIdentification);

        // Najpierw globalnie — nie twórz drugiego konta pod inną spółką dla tego samego IBAN.
        $existing = $this->findAccountByIdentification($id);
        if ($existing) {
            $this->syncAccountMeta($existing, $id, $currency);

            return $existing->fresh() ?? $existing;
        }

        $iban = preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]+$/', $id) ? $id : null;
        $bankCode = BankAccount::guessBankCodeFromIban($iban ?: $id);
        $bankName = BankAccount::bankNameForCode($bankCode);
        $last4 = $iban && strlen($iban) >= 4 ? substr($iban, -4) : null;
        $defaultName = $bankName && $last4
            ? "{$bankName} {$currency} …{$last4}"
            : ($iban ? "Konto {$iban}" : "Konto {$id}");

        $account = BankAccount::query()->create([
            'company_id' => $company->id,
            'account_identification' => $id,
            'name' => $defaultName,
            'iban' => $iban,
            'bank_code' => $bankCode,
            'currency' => $currency,
            'is_active' => true,
        ]);

        return $account;
    }

    private function syncAccountMeta(BankAccount $account, string $accountIdentification, string $currency): void
    {
        $dirty = false;
        $iban = preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]+$/', $accountIdentification) ? $accountIdentification : null;

        if ($iban && ! filled($account->iban)) {
            $account->iban = $iban;
            $dirty = true;
        }
        if (! filled($account->bank_code)) {
            $account->ensureBankCodeFromIban();
            if (filled($account->bank_code)) {
                $dirty = true;
            }
        }
        if (! filled($account->currency) && filled($currency)) {
            $account->currency = $currency;
            $dirty = true;
        }
        if ($dirty) {
            $account->save();
        }
    }

    private function storeRaw(int $companyId, string $sha, string $content, ?string $originalFilename): string
    {
        $ext = $originalFilename && str_contains($originalFilename, '.')
            ? pathinfo($originalFilename, PATHINFO_EXTENSION)
            : 'sta';
        $path = "bank-statements/{$companyId}/{$sha}.".strtolower($ext ?: 'sta');
        Storage::disk('local')->put($path, $content);

        return $path;
    }
}
