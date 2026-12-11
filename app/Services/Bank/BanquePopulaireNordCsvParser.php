<?php

namespace App\Services\Bank;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Parser CSV wyciągu Banque Populaire Nord (średnik, FR, opcjonalne salda / nagłówek rachunku).
 *
 * Zwraca ten sam kształt tablicy co {@see Mt940Parser}.
 */
class BanquePopulaireNordCsvParser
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
            'bank_code' => null,
            'agency_code' => null,
            'account_number' => null,
            'currency' => 'EUR',
            'period_start' => null,
            'period_end' => null,
            'opening_balance' => null,
            'closing_balance' => null,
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
                'Nie znaleziono nagłówka CSV Banque Populaire Nord (Date comptable / Libelle).'
            );
        }

        $columns = $this->mapColumns($lines[$headerIndex]);
        $transactions = [];

        for ($i = $headerIndex + 1, $n = count($lines); $i < $n; $i++) {
            $line = $lines[$i];
            if ($this->absorbBalanceLine($line, $meta)) {
                continue;
            }
            if ($this->isDataHeader($line)) {
                continue;
            }

            $tx = $this->parseDataRow($line, $columns, $meta);
            if ($tx !== null) {
                $transactions[] = $tx;
            }
        }

        if ($transactions === []) {
            throw new InvalidArgumentException('Plik CSV nie zawiera żadnych operacji.');
        }

        $accountId = $this->resolveAccountIdentification($meta);
        $periodStart = $meta['period_start'];
        $periodEnd = $meta['period_end'];
        $statementNumber = ($periodStart && $periodEnd)
            ? str_replace('-', '', $periodStart).'-'.str_replace('-', '', $periodEnd)
            : null;

        $openingDc = $meta['opening_balance'] !== null
            ? ($this->signedAmount($meta['opening_balance']) < 0 ? 'D' : 'C')
            : null;
        $closingDc = $meta['closing_balance'] !== null
            ? ($this->signedAmount($meta['closing_balance']) < 0 ? 'D' : 'C')
            : null;

        return [[
            'transaction_reference' => $statementNumber ? 'BPN-'.$statementNumber : 'BPN-CSV',
            'account_identification' => $accountId,
            'statement_number' => $statementNumber,
            'statement_sequence' => 1,
            'opening_balance_date' => $periodStart,
            'opening_balance_dc' => $openingDc,
            'opening_balance' => $meta['opening_balance'] !== null
                ? $this->absoluteAmount($meta['opening_balance'])
                : null,
            'closing_balance_date' => $periodEnd,
            'closing_balance_dc' => $closingDc,
            'closing_balance' => $meta['closing_balance'] !== null
                ? $this->absoluteAmount($meta['closing_balance'])
                : null,
            'currency' => $meta['currency'] ?: 'EUR',
            'transactions' => $transactions,
        ]];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, int>  $columns
     * @return array<string, mixed>|null
     */
    private function parseDataRow(string $line, array $columns, array $meta): ?array
    {
        $cells = str_getcsv($line, ';', '"', '\\');
        if (count($cells) < 3) {
            return null;
        }

        $debitRaw = $this->cell($cells, $columns, 'debit');
        $creditRaw = $this->cell($cells, $columns, 'credit');
        $hasDebit = $debitRaw !== '';
        $hasCredit = $creditRaw !== '';
        if (! $hasDebit && ! $hasCredit) {
            return null;
        }

        $debitCredit = $hasDebit ? 'D' : 'C';
        $amount = $this->absoluteAmount($hasDebit ? $debitRaw : $creditRaw);
        if ($amount === '0.00' && ! $hasDebit && ! $hasCredit) {
            return null;
        }

        $valueDate = $this->parseFrDate($this->cell($cells, $columns, 'value_date'))
            ?? $this->parseFrDate($this->cell($cells, $columns, 'booking_date'))
            ?? $this->parseFrDate($this->cell($cells, $columns, 'operation_date'));
        if ($valueDate === null) {
            throw new InvalidArgumentException("Brak daty waluty w wierszu CSV: {$line}");
        }

        $entryDate = $this->parseFrDate($this->cell($cells, $columns, 'booking_date'))
            ?? $this->parseFrDate($this->cell($cells, $columns, 'operation_date'))
            ?? $valueDate;

        $libelle = $this->cell($cells, $columns, 'libelle');
        $info = $this->cell($cells, $columns, 'info');
        $reference = $this->cell($cells, $columns, 'reference');
        $type = $this->cell($cells, $columns, 'type');
        $currency = (string) ($meta['currency'] ?: 'EUR');
        $accountId = $this->resolveAccountIdentification($meta);

        if ($info !== '') {
            $information = $info;
            $counterparty = $libelle !== '' ? $libelle : null;
        } else {
            $information = $libelle !== '' ? $libelle : null;
            $counterparty = null;
        }

        $fingerprint = hash('sha256', implode('|', [
            'bpn-csv',
            $accountId,
            $valueDate,
            $entryDate,
            $debitCredit,
            $amount,
            $reference,
            $libelle,
            $info,
        ]));

        return [
            'value_date' => $valueDate,
            'entry_date' => $entryDate,
            'debit_credit' => $debitCredit,
            'amount' => $amount,
            'currency' => $currency,
            'funds_code' => null,
            'transaction_type' => $type !== '' ? mb_substr($type, 0, 64) : null,
            'customer_reference' => $reference !== '' ? mb_substr($reference, 0, 64) : null,
            'bank_reference' => null,
            'supplementary_details' => null,
            'information' => $information,
            'counterparty_name' => $counterparty,
            'counterparty_iban' => null,
            'counterparty_account' => null,
            'counterparty_bic' => null,
            'fingerprint' => $fingerprint,
            'raw_61' => mb_substr($line, 0, 512),
            'raw_86' => $info !== '' ? $info : $libelle,
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function resolveAccountIdentification(array $meta): string
    {
        $account = preg_replace('/\D+/', '', (string) ($meta['account_number'] ?? '')) ?? '';

        return $account;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function absorbMetaLine(string $line, array &$meta): void
    {
        if ($this->absorbBalanceLine($line, $meta)) {
            return;
        }

        if (preg_match('/Code de la banque\s*:\s*(\d+)/iu', $line, $m)) {
            $meta['bank_code'] = $m[1];
        }
        if (preg_match('/Code de l[\'’]?agence\s*:\s*(\d+)/iu', $line, $m)) {
            $meta['agency_code'] = $m[1];
        }
        if (preg_match('/Date de d[ée]but de t[ée]l[ée]chargement\s*:\s*(\d{2}\/\d{2}\/\d{4})/iu', $line, $m)) {
            $meta['period_start'] = $this->parseFrDate($m[1]);
        }
        if (preg_match('/Date de fin de t[ée]l[ée]chargement\s*:\s*(\d{2}\/\d{2}\/\d{4})/iu', $line, $m)) {
            $meta['period_end'] = $this->parseFrDate($m[1]);
        }
        if (preg_match('/Num[ée]ro de compte\s*:\s*(\d+)/iu', $line, $m)) {
            $meta['account_number'] = $m[1];
        }
        if (preg_match('/Devise\s*:\s*([A-Z]{3})/iu', $line, $m)) {
            $meta['currency'] = strtoupper($m[1]);
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function absorbBalanceLine(string $line, array &$meta): bool
    {
        if (preg_match('/Solde en fin de p[ée]riode;+([^;]+)/iu', $line, $m)) {
            $meta['closing_balance'] = trim($m[1]);

            return true;
        }
        if (preg_match('/Solde en d[ée]but de p[ée]riode;+([^;]+)/iu', $line, $m)) {
            $meta['opening_balance'] = trim($m[1]);

            return true;
        }

        return false;
    }

    private function isDataHeader(string $line): bool
    {
        return stripos($line, 'Date comptable') !== false
            && (stripos($line, 'Libelle') !== false || stripos($line, 'Libell') !== false);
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
                str_contains($name, 'date comptable') => 'booking_date',
                str_contains($name, 'libelle') => 'libelle',
                $name === 'reference' || str_starts_with($name, 'reference') => 'reference',
                str_contains($name, 'information') => 'info',
                str_contains($name, 'type operation') || $name === 'type' => 'type',
                $name === 'debit' => 'debit',
                $name === 'credit' => 'credit',
                str_contains($name, 'date operation') => 'operation_date',
                str_contains($name, 'date de valeur') => 'value_date',
                default => null,
            };
            if ($key !== null && ! isset($map[$key])) {
                $map[$key] = $i;
            }
        }

        foreach (['booking_date', 'libelle', 'debit', 'credit'] as $required) {
            if (! isset($map[$required]) && ! in_array($required, ['debit', 'credit'], true)) {
                throw new InvalidArgumentException("Brak kolumny CSV: {$required}");
            }
        }
        if (! isset($map['debit']) && ! isset($map['credit'])) {
            throw new InvalidArgumentException('Brak kolumn Debit/Credit w CSV.');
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
        ]);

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
        if ($value === '' || ! preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value, $m)) {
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
            throw new InvalidArgumentException("Niepoprawna kwota CSV: {$raw}");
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
