<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Parser CSV eksportu transakcji Qonto (średnik, UTF-8, kolumna Banque=Qonto).
 *
 * To historia operacji (nie klasyczny wyciąg), ale zawiera IBAN, kwoty i daty —
 * ten sam kontrakt wyjściowy co {@see Mt940Parser}.
 */
class QontoCsvParser
{
    /**
     * @return list<array{
     *     transaction_reference: ?string,
     *     account_identification: string,
     *     statement_number: ?string,
     *     statement_sequence: ?int,
     *     opening_balance_date: ?string,
     *     opening_balance_dc: ?string,
     *     opening_balance: ?string,
     *     closing_balance_date: ?string,
     *     closing_balance_dc: ?string,
     *     closing_balance: ?string,
     *     currency: ?string,
     *     transactions: list<array<string, mixed>>
     * }>
     */
    public function parse(string $content): array
    {
        $content = $this->normalize($content);
        if ($content === '') {
            throw new InvalidArgumentException('Plik CSV jest pusty.');
        }

        $lines = preg_split('/\n+/', $content) ?: [];
        $lines = array_values(array_filter($lines, static fn (string $line) => trim($line) !== ''));
        if ($lines === []) {
            throw new InvalidArgumentException('Plik CSV jest pusty.');
        }

        if (! $this->isDataHeader($lines[0])) {
            throw new InvalidArgumentException(
                'Nie znaleziono nagłówka CSV Qonto (IBAN du compte / Identifiant de transaction).'
            );
        }

        $columns = $this->mapColumns($lines[0]);
        /** @var array<string, array{currency: string, transactions: list<array<string, mixed>>, closing: ?array{date: string, amount: string}, opening: ?array{date: string, amount: string, debit: string, credit: string}}> $byAccount */
        $byAccount = [];

        for ($i = 1, $n = count($lines); $i < $n; $i++) {
            $row = $this->parseDataRow($lines[$i], $columns);
            if ($row === null) {
                continue;
            }

            $accountId = $row['account_id'];
            if ($accountId === '') {
                continue;
            }

            if (! isset($byAccount[$accountId])) {
                $byAccount[$accountId] = [
                    'currency' => $row['currency'],
                    'transactions' => [],
                    'closing' => null,
                    'opening' => null,
                ];
            }

            if ($byAccount[$accountId]['closing'] === null && $row['balance'] !== null) {
                $byAccount[$accountId]['closing'] = [
                    'date' => $row['value_date'],
                    'amount' => $row['balance'],
                ];
            }

            // Plik idzie od najnowszych — ostatni wiersz z saldem ≈ stan po najstarszej operacji.
            if ($row['balance'] !== null) {
                $byAccount[$accountId]['opening'] = [
                    'date' => $row['value_date'],
                    'amount' => $row['balance'],
                    'debit' => $row['debit_credit'] === 'D' ? $row['amount'] : '0.00',
                    'credit' => $row['debit_credit'] === 'C' ? $row['amount'] : '0.00',
                ];
            }

            if ($byAccount[$accountId]['currency'] === '' && $row['currency'] !== '') {
                $byAccount[$accountId]['currency'] = $row['currency'];
            }

            unset($row['account_id'], $row['balance']);
            $byAccount[$accountId]['transactions'][] = $row;
        }

        if ($byAccount === []) {
            throw new InvalidArgumentException('Plik CSV Qonto nie zawiera żadnych wykonanych operacji.');
        }

        $statements = [];
        foreach ($byAccount as $accountId => $bucket) {
            $txs = $bucket['transactions'];
            $dates = array_column($txs, 'value_date');
            sort($dates);
            $periodStart = $dates[0] ?? null;
            $periodEnd = $dates !== [] ? $dates[array_key_last($dates)] : null;
            $statementNumber = ($periodStart && $periodEnd)
                ? str_replace('-', '', $periodStart).'-'.str_replace('-', '', $periodEnd)
                : null;

            $closing = $bucket['closing'];
            $openingRaw = $bucket['opening'];
            $openingBalance = null;
            $openingDate = $periodStart;
            if ($openingRaw !== null) {
                $openingDate = $openingRaw['date'];
                // Saldo w wierszu jest po operacji → cofnij efekt najstarszej.
                $after = $this->signedAmount($openingRaw['amount']);
                $openingBalance = number_format(
                    $after + $this->signedAmount($openingRaw['debit']) - $this->signedAmount($openingRaw['credit']),
                    2,
                    '.',
                    ''
                );
            }

            $statements[] = [
                'transaction_reference' => $statementNumber ? 'QONTO-'.$statementNumber : 'QONTO-CSV',
                'account_identification' => $accountId,
                'statement_number' => $statementNumber,
                'statement_sequence' => 1,
                'opening_balance_date' => $openingDate,
                'opening_balance_dc' => $openingBalance !== null
                    ? ($this->signedAmount($openingBalance) < 0 ? 'D' : 'C')
                    : null,
                'opening_balance' => $openingBalance !== null
                    ? $this->absoluteAmount($openingBalance)
                    : null,
                'closing_balance_date' => $closing['date'] ?? $periodEnd,
                'closing_balance_dc' => isset($closing['amount'])
                    ? ($this->signedAmount($closing['amount']) < 0 ? 'D' : 'C')
                    : null,
                'closing_balance' => isset($closing['amount'])
                    ? $this->absoluteAmount($closing['amount'])
                    : null,
                'currency' => $bucket['currency'] !== '' ? $bucket['currency'] : 'EUR',
                'transactions' => $txs,
            ];
        }

        return $statements;
    }

    /**
     * @param  array<string, int>  $columns
     * @return array<string, mixed>|null
     */
    private function parseDataRow(string $line, array $columns): ?array
    {
        $cells = str_getcsv($line, ';', '"', '\\');
        if (count($cells) < 5) {
            return null;
        }

        $status = mb_strtolower($this->cell($cells, $columns, 'status'));
        // Qonto: Exécuté / Completed — pomijaj anulowane / odrzucone / oczekujące.
        if ($status !== '' && (
            str_contains($status, 'annul')
            || str_contains($status, 'cancel')
            || str_contains($status, 'refus')
            || str_contains($status, 'declin')
            || str_contains($status, 'pending')
            || str_contains($status, 'attente')
        )) {
            return null;
        }

        $debitRaw = $this->cell($cells, $columns, 'debit');
        $creditRaw = $this->cell($cells, $columns, 'credit');
        $hasDebit = $debitRaw !== '';
        $hasCredit = $creditRaw !== '';
        if (! $hasDebit && ! $hasCredit) {
            $ttc = $this->cell($cells, $columns, 'ttc');
            if ($ttc === '') {
                return null;
            }
            $signed = $this->signedAmount($ttc);
            if ($signed < 0) {
                $hasDebit = true;
                $debitRaw = (string) abs($signed);
            } elseif ($signed > 0) {
                $hasCredit = true;
                $creditRaw = (string) $signed;
            } else {
                return null;
            }
        }

        $debitCredit = $hasDebit ? 'D' : 'C';
        $amount = $this->absoluteAmount($hasDebit ? $debitRaw : $creditRaw);

        $valueDate = $this->parseQontoDate($this->cell($cells, $columns, 'value_local'))
            ?? $this->parseQontoDate($this->cell($cells, $columns, 'value_utc'))
            ?? $this->parseQontoDate($this->cell($cells, $columns, 'operation_local'))
            ?? $this->parseQontoDate($this->cell($cells, $columns, 'operation_utc'));
        if ($valueDate === null) {
            throw new InvalidArgumentException("Brak daty waluty w wierszu CSV Qonto: {$line}");
        }

        $entryDate = $this->parseQontoDate($this->cell($cells, $columns, 'operation_local'))
            ?? $this->parseQontoDate($this->cell($cells, $columns, 'operation_utc'))
            ?? $valueDate;

        $iban = BankAccount::normalizeAccountId($this->cell($cells, $columns, 'iban'));
        $accountIdCol = BankAccount::normalizeAccountId($this->cell($cells, $columns, 'account_id'));
        $accountId = $iban !== '' ? $iban : $accountIdCol;

        $counterparty = $this->cell($cells, $columns, 'counterparty');
        $counterpartyIban = BankAccount::normalizeAccountId($this->cell($cells, $columns, 'counterparty_iban'));
        $reference = $this->cleanQuoted($this->cell($cells, $columns, 'reference'));
        $note = $this->cleanQuoted($this->cell($cells, $columns, 'note'));
        $txId = $this->cell($cells, $columns, 'tx_id');
        $method = $this->cell($cells, $columns, 'method');
        $currency = strtoupper($this->cell($cells, $columns, 'currency') ?: 'EUR');
        $balanceRaw = $this->cell($cells, $columns, 'balance');

        $information = $reference !== '' ? $reference : ($note !== '' ? $note : null);
        if ($information === null && $method !== '') {
            $information = $method;
        }

        $fingerprint = hash('sha256', implode('|', [
            'qonto-csv',
            $accountId,
            $txId !== '' ? $txId : ($valueDate.'|'.$debitCredit.'|'.$amount.'|'.$counterparty.'|'.$reference),
        ]));

        return [
            'account_id' => $accountId,
            'balance' => $balanceRaw !== '' ? $this->absoluteAmount($balanceRaw) : null,
            'value_date' => $valueDate,
            'entry_date' => $entryDate,
            'debit_credit' => $debitCredit,
            'amount' => $amount,
            'currency' => $currency,
            'funds_code' => null,
            'transaction_type' => $method !== '' ? mb_substr($method, 0, 64) : null,
            'customer_reference' => $reference !== '' ? mb_substr($reference, 0, 64) : null,
            // Unikalny fragment UUID jest na końcu — trzymaj ostatnie 64 znaki (limit kolumny).
            'bank_reference' => $txId !== '' ? mb_substr($txId, -64) : null,
            'supplementary_details' => $note !== '' ? $note : null,
            'information' => $information,
            'counterparty_name' => $counterparty !== '' ? $counterparty : null,
            'counterparty_iban' => $counterpartyIban !== '' ? $counterpartyIban : null,
            'counterparty_account' => null,
            'counterparty_bic' => null,
            'fingerprint' => $fingerprint,
            'raw_61' => mb_substr($line, 0, 512),
            'raw_86' => $information,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function mapColumns(string $headerLine): array
    {
        $headers = str_getcsv($headerLine, ';', '"', '\\');
        $map = [];

        foreach ($headers as $i => $raw) {
            $name = $this->normalizeHeader((string) $raw);
            $key = match (true) {
                $name === 'statut' || $name === 'status' => 'status',
                str_contains($name, 'date de la valeur') && str_contains($name, 'local') => 'value_local',
                str_contains($name, 'date de la valeur') && str_contains($name, 'utc') => 'value_utc',
                str_contains($name, 'date de loperation') && str_contains($name, 'local') => 'operation_local',
                str_contains($name, 'date de loperation') && str_contains($name, 'utc') => 'operation_utc',
                str_contains($name, 'montant total (ttc)') && ! str_contains($name, 'local') => 'ttc',
                $name === 'debit' || str_starts_with($name, 'debit') => 'debit',
                $name === 'credit' || str_starts_with($name, 'credit') => 'credit',
                $name === 'solde' || $name === 'balance' => 'balance',
                $name === 'devise' || $name === 'currency' => 'currency',
                str_contains($name, 'iban du compte') => 'iban',
                $name === 'id du compte' || $name === 'account id' => 'account_id',
                str_contains($name, 'nom de la contrepartie') || $name === 'counterparty' => 'counterparty',
                str_contains($name, 'iban de la contrepartie') => 'counterparty_iban',
                str_contains($name, 'methode de paiement') || $name === 'payment method' => 'method',
                str_contains($name, 'identifiant de transaction') || $name === 'transaction id' => 'tx_id',
                $name === 'reference' || str_starts_with($name, 'reference') => 'reference',
                $name === 'note' => 'note',
                default => null,
            };
            if ($key !== null && ! isset($map[$key])) {
                $map[$key] = $i;
            }
        }

        if (! isset($map['iban']) && ! isset($map['account_id'])) {
            throw new InvalidArgumentException('Brak kolumny IBAN du compte w CSV Qonto.');
        }
        if (! isset($map['debit']) && ! isset($map['credit']) && ! isset($map['ttc'])) {
            throw new InvalidArgumentException('Brak kolumn Débit/Crédit w CSV Qonto.');
        }

        return $map;
    }

    private function isDataHeader(string $line): bool
    {
        $hasIban = stripos($line, 'IBAN du compte') !== false || stripos($line, 'Account IBAN') !== false;
        $hasTx = stripos($line, 'Identifiant de transaction') !== false
            || stripos($line, 'Transaction ID') !== false;
        $hasQontoHint = stripos($line, 'Banque') !== false || stripos($line, 'Qonto') !== false;

        return $hasIban && ($hasTx || $hasQontoHint);
    }

    private function normalizeHeader(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, [
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'à' => 'a', 'â' => 'a',
            'î' => 'i', 'ï' => 'i',
            'ô' => 'o',
            'ù' => 'u', 'û' => 'u',
            'ç' => 'c',
            '’' => "'",
        ]);
        $value = str_replace("'", '', $value);

        return preg_replace('/\s+/', ' ', $value) ?? $value;
    }

    /**
     * @param  list<string|null>  $cells
     * @param  array<string, int>  $columns
     */
    private function cell(array $cells, array $columns, string $key): string
    {
        if (! isset($columns[$key])) {
            return '';
        }

        return trim((string) ($cells[$columns[$key]] ?? ''));
    }

    private function cleanQuoted(string $value): string
    {
        $value = trim($value);
        if ($value === '""' || $value === "''") {
            return '';
        }

        return $value;
    }

    private function parseQontoDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        // 31-10-2026 10:27:23 albo 31-10-2026
        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})/', $value, $m)) {
            try {
                return CarbonImmutable::createFromFormat('d-m-Y', "{$m[1]}-{$m[2]}-{$m[3]}")->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }

        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $value, $m)) {
            try {
                return CarbonImmutable::createFromFormat('d/m/Y', "{$m[1]}/{$m[2]}/{$m[3]}")->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        return null;
    }

    private function absoluteAmount(string $raw): string
    {
        return number_format(abs($this->signedAmount($raw)), 2, '.', '');
    }

    private function signedAmount(string $raw): float
    {
        $raw = trim(str_replace(["\u{00A0}", ' '], '', $raw));
        if ($raw === '') {
            return 0.0;
        }

        $negative = str_starts_with($raw, '-');
        $raw = ltrim($raw, '+-');
        $raw = str_replace(',', '.', $raw);
        if (! is_numeric($raw)) {
            throw new InvalidArgumentException("Niepoprawna kwota CSV Qonto: {$raw}");
        }

        $value = (float) $raw;

        return $negative ? -$value : $value;
    }

    private function normalize(string $content): string
    {
        $content = $this->toUtf8($content);
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        return trim($content);
    }

    private function toUtf8(string $content): string
    {
        if ($content === '' || mb_check_encoding($content, 'UTF-8')) {
            return $content;
        }

        foreach (['CP1252', 'ISO-8859-1', 'CP1250'] as $from) {
            $converted = @iconv($from, 'UTF-8//IGNORE', $content);
            if (is_string($converted) && $converted !== '' && mb_check_encoding($converted, 'UTF-8')) {
                return $converted;
            }
        }

        return $content;
    }
}
