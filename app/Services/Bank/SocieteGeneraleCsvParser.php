<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Parser CSV Société Générale (średnik, UTF-8 BOM, wiersze kontynuacji bez daty).
 *
 * Zwraca ten sam kształt tablicy co {@see Mt940Parser}.
 */
class SocieteGeneraleCsvParser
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

        $meta = [
            'iban' => null,
            'currency' => 'EUR',
            'closing_balance' => null,
            'closing_balance_date' => null,
        ];

        $headerIndex = null;
        foreach ($lines as $i => $line) {
            if ($this->isDataHeader($line)) {
                $headerIndex = $i;
                break;
            }
            $this->absorbMetaLine($line, $meta);
        }

        if ($headerIndex === null) {
            throw new InvalidArgumentException(
                'Nie znaleziono nagłówka CSV Société Générale (Nature de l\'opération).'
            );
        }

        $columns = $this->mapColumns($lines[$headerIndex]);
        $transactions = [];
        $current = null;
        $seq = 0;

        for ($i = $headerIndex + 1, $n = count($lines); $i < $n; $i++) {
            $cells = str_getcsv($lines[$i], ';', '"', '\\');
            $dateRaw = $this->cell($cells, $columns, 'date');
            $nature = $this->cell($cells, $columns, 'nature');
            $debitRaw = $this->cell($cells, $columns, 'debit');
            $creditRaw = $this->cell($cells, $columns, 'credit');

            if ($dateRaw === '') {
                if ($current === null) {
                    continue;
                }
                if ($nature !== '') {
                    $extra = trim((string) ($current['information'] ?? ''));
                    $current['information'] = $extra !== '' ? $extra."\n".$nature : $nature;
                    if (preg_match('/^REF:\s*(.+)$/iu', $nature, $m) && blank($current['customer_reference'] ?? null)) {
                        $current['customer_reference'] = mb_substr(trim($m[1]), 0, 64);
                    }
                    if (preg_match('/^POUR:\s*(.+)$/iu', $nature, $m) && blank($current['counterparty_name'] ?? null)) {
                        $current['counterparty_name'] = trim($m[1]);
                    }
                    if (preg_match('/^DE:\s*(.+)$/iu', $nature, $m) && blank($current['counterparty_name'] ?? null)) {
                        $current['counterparty_name'] = trim($m[1]);
                    }
                }
                $current['raw_61'] = mb_substr(($current['raw_61'] ?? '')."\n".$lines[$i], 0, 512);

                continue;
            }

            if ($current !== null) {
                $transactions[] = $this->finalize($current, $meta);
            }

            $hasDebit = $debitRaw !== '';
            $hasCredit = $creditRaw !== '';
            if (! $hasDebit && ! $hasCredit) {
                $current = null;

                continue;
            }

            $debitCredit = $hasDebit ? 'D' : 'C';
            $amount = $this->absoluteAmount($hasDebit ? $debitRaw : $creditRaw);
            $valueDate = $this->parseFrDate($this->cell($cells, $columns, 'value_date'))
                ?? $this->parseFrDate($dateRaw);
            $entryDate = $this->parseFrDate($dateRaw) ?? $valueDate;
            if ($valueDate === null || $entryDate === null) {
                throw new InvalidArgumentException("Brak daty w wierszu CSV SG: {$lines[$i]}");
            }

            $libelle = $this->cell($cells, $columns, 'libelle');
            $currency = strtoupper($this->cell($cells, $columns, 'currency') ?: (string) $meta['currency']);
            $seq++;

            $current = [
                'seq' => $seq,
                'value_date' => $valueDate,
                'entry_date' => $entryDate,
                'debit_credit' => $debitCredit,
                'amount' => $amount,
                'currency' => $currency,
                'nature' => $nature,
                'libelle' => $libelle,
                'information' => $nature !== '' ? $nature : ($libelle !== '' ? $libelle : null),
                'counterparty_name' => null,
                'customer_reference' => null,
                'raw_61' => mb_substr($lines[$i], 0, 512),
            ];
        }

        if ($current !== null) {
            $transactions[] = $this->finalize($current, $meta);
        }

        if ($transactions === []) {
            throw new InvalidArgumentException('Plik CSV Société Générale nie zawiera żadnych operacji.');
        }

        $iban = BankAccount::normalizeAccountId((string) ($meta['iban'] ?? ''));
        $dates = array_column($transactions, 'value_date');
        sort($dates);
        $periodStart = $dates[0] ?? null;
        $periodEnd = $dates !== [] ? $dates[array_key_last($dates)] : null;
        $statementNumber = ($periodStart && $periodEnd)
            ? str_replace('-', '', $periodStart).'-'.str_replace('-', '', $periodEnd)
            : null;

        $closing = $meta['closing_balance'];
        $closingDate = $meta['closing_balance_date'] ?? $periodEnd;

        return [[
            'transaction_reference' => $statementNumber ? 'SG-'.$statementNumber : 'SG-CSV',
            'account_identification' => $iban,
            'statement_number' => $statementNumber,
            'statement_sequence' => 1,
            'opening_balance_date' => $periodStart,
            'opening_balance_dc' => null,
            'opening_balance' => null,
            'closing_balance_date' => $closingDate,
            'closing_balance_dc' => $closing !== null
                ? ($this->signedAmount($closing) < 0 ? 'D' : 'C')
                : null,
            'closing_balance' => $closing !== null ? $this->absoluteAmount($closing) : null,
            'currency' => $meta['currency'] ?: 'EUR',
            'transactions' => $transactions,
        ]];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function finalize(array $current, array $meta): array
    {
        $iban = BankAccount::normalizeAccountId((string) ($meta['iban'] ?? ''));
        $nature = (string) ($current['nature'] ?? '');
        $info = trim((string) ($current['information'] ?? ''));
        $libelle = (string) ($current['libelle'] ?? '');

        $fingerprint = hash('sha256', implode('|', [
            'sg-csv',
            $iban,
            (string) $current['seq'],
            $current['value_date'],
            $current['entry_date'],
            $current['debit_credit'],
            $current['amount'],
            $nature,
            $libelle,
        ]));

        return [
            'value_date' => $current['value_date'],
            'entry_date' => $current['entry_date'],
            'debit_credit' => $current['debit_credit'],
            'amount' => $current['amount'],
            'currency' => $current['currency'],
            'funds_code' => null,
            'transaction_type' => $libelle !== '' ? mb_substr($libelle, 0, 64) : null,
            'customer_reference' => $current['customer_reference'] ?? null,
            'bank_reference' => null,
            'supplementary_details' => null,
            'information' => $info !== '' ? $info : null,
            'counterparty_name' => $current['counterparty_name'] ?? null,
            'counterparty_iban' => null,
            'counterparty_account' => null,
            'counterparty_bic' => null,
            'fingerprint' => $fingerprint,
            'raw_61' => $current['raw_61'] ?? null,
            'raw_86' => $info !== '' ? $info : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function absorbMetaLine(string $line, array &$meta): void
    {
        $cells = str_getcsv($line, ';', '"', '\\');
        $first = trim((string) ($cells[0] ?? ''));
        $second = trim((string) ($cells[1] ?? ''));
        $third = trim((string) ($cells[2] ?? ''));

        if (preg_match('/^FR\d{2}/i', preg_replace('/\s+/', '', $first) ?? '')) {
            $meta['iban'] = BankAccount::normalizeAccountId($first);

            return;
        }

        if (strcasecmp($first, 'Solde au') === 0 && $second !== '') {
            $meta['closing_balance_date'] = $this->parseFrDate($second);

            return;
        }

        if (strcasecmp($first, 'Solde') === 0 && $second !== '') {
            $meta['closing_balance'] = $second;
            if ($third !== '' && preg_match('/^[A-Z]{3}$/i', $third)) {
                $meta['currency'] = strtoupper($third);
            }
        }
    }

    private function isDataHeader(string $line): bool
    {
        return stripos($line, "Nature de l'opération") !== false
            || stripos($line, 'Nature de loperation') !== false
            || (stripos($line, 'Date') !== false && stripos($line, 'Libell') !== false && stripos($line, 'interbancaire') !== false);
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
                $name === 'date' => 'date',
                str_contains($name, 'nature') => 'nature',
                $name === 'debit' || str_starts_with($name, 'debit') => 'debit',
                $name === 'credit' || str_starts_with($name, 'credit') => 'credit',
                $name === 'devise' || $name === 'currency' => 'currency',
                str_contains($name, 'date de valeur') => 'value_date',
                str_contains($name, 'libelle') => 'libelle',
                default => null,
            };
            if ($key !== null && ! isset($map[$key])) {
                $map[$key] = $i;
            }
        }

        if (! isset($map['date'], $map['nature'])) {
            throw new InvalidArgumentException('Brak kolumn Date / Nature w CSV Société Générale.');
        }

        return $map;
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

    private function parseFrDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || ! preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('d/m/Y', $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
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
            throw new InvalidArgumentException("Niepoprawna kwota CSV SG: {$raw}");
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
