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
 * Import pliku MT940: parsuje komunikaty, zakłada/dopasowuje konto, zapisuje
 * operacje bez dubli (fingerprint per konto + hash pliku).
 */
class Mt940Importer
{
    public function __construct(
        private readonly Mt940Parser $parser,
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
    public function previewAccounts(string $content): array
    {
        $statements = $this->parser->parse($content);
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
                    'account' => $this->findAccountByIdentification($id),
                ];
            }
            $byId[$id]['transaction_count'] += count($statement['transactions']);
            if (($statement['currency'] ?? null) && ! filled($byId[$id]['currency'])) {
                $byId[$id]['currency'] = (string) $statement['currency'];
            }
        }

        return array_values($byId);
    }

    public function findAccountByIdentification(string $accountIdentification): ?BankAccount
    {
        $id = BankAccount::normalizeAccountId($accountIdentification);
        if ($id === '') {
            return null;
        }

        return BankAccount::query()
            ->with('company:id,name')
            ->where(function ($q) use ($id) {
                $q->where('account_identification', $id)
                    ->orWhere('iban', $id);
            })
            ->first();
    }

    /**
     * @return list<BankStatementImport>
     */
    public function importString(
        string $content,
        Company $company,
        ?User $importedBy = null,
        ?string $originalFilename = null,
        ?BankAccount $account = null,
    ): array {
        $statements = $this->parser->parse($content);
        $sha = hash('sha256', $content);
        $imports = [];

        foreach ($statements as $statement) {
            $imports[] = DB::transaction(function () use ($statement, $company, $importedBy, $originalFilename, $account, $sha, $content) {
                $fileAccountId = BankAccount::normalizeAccountId($statement['account_identification']);
                $currency = $statement['currency'] ?? 'PLN';

                if ($account !== null) {
                    if ($account->company_id !== $company->id) {
                        throw new InvalidArgumentException('Wybrane konto bankowe nie należy do tej spółki.');
                    }
                    $this->assertAccountMatchesStatement($account, $fileAccountId);
                    $bankAccount = $account;
                    $this->syncAccountMeta($bankAccount, $fileAccountId, $currency);
                } else {
                    $bankAccount = $this->resolveAccount($company, $fileAccountId, $currency);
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
                    'format' => BankStatementImport::FORMAT_MT940,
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
                $createdMonths = [];
                foreach ($statement['transactions'] as $tx) {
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
                            'funds_code' => $tx['funds_code'],
                            'transaction_type' => $tx['transaction_type'],
                            'customer_reference' => $tx['customer_reference'],
                            'bank_reference' => $tx['bank_reference'],
                            'supplementary_details' => $tx['supplementary_details'],
                            'information' => $tx['information'],
                            'counterparty_name' => $tx['counterparty_name'],
                            'counterparty_iban' => $tx['counterparty_iban'],
                            'counterparty_account' => $tx['counterparty_account'],
                            'counterparty_bic' => $tx['counterparty_bic'],
                            'fingerprint' => $tx['fingerprint'],
                            'raw_61' => $tx['raw_61'],
                            'raw_86' => $tx['raw_86'],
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

                $this->logStatementMonths($bankAccount, $import, $importedBy, $statement, $createdMonths);

                return $import->fresh();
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

    private function assertAccountMatchesStatement(BankAccount $account, string $fileAccountId): void
    {
        $known = array_filter([
            BankAccount::normalizeAccountId((string) $account->account_identification),
            $account->iban ? BankAccount::normalizeAccountId($account->iban) : null,
        ]);

        if (! in_array($fileAccountId, $known, true)) {
            $expected = $account->iban ?: $account->account_identification;
            throw new InvalidArgumentException(
                "Plik MT940 dotyczy rachunku {$fileAccountId}, a wybrano {$expected}."
            );
        }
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
