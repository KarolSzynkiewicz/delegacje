<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Parser tekstu z PDF „Relevés de compte” Qonto — merchant / tytuł bogatszy niż surowy eksport.
 */
class QontoPdfParser
{
    /**
     * @return list<array<string, mixed>>
     */
    public function parse(string $text): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') {
            throw new InvalidArgumentException('Nie rozpoznano PDF Qonto.');
        }
        if (stripos($text, 'Qonto') === false && stripos($text, 'QNTO') === false
            && ! preg_match('/IBAN:\s*FR\d{2}/i', $text)) {
            throw new InvalidArgumentException('Nie rozpoznano PDF Qonto.');
        }

        if (! preg_match('/IBAN:\s*(FR[\d\s]+)/i', $text, $im)) {
            throw new InvalidArgumentException('Brak IBAN w PDF Qonto.');
        }
        $accountId = BankAccount::normalizeAccountId($im[1]);

        $year = (int) date('Y');
        $periodStart = null;
        $periodEnd = null;
        if (preg_match('/Du\s+(\d{2})\/(\d{2})\/(\d{4})\s+au\s+(\d{2})\/(\d{2})\/(\d{4})/u', $text, $pm)) {
            $periodStart = "{$pm[3]}-{$pm[2]}-{$pm[1]}";
            $periodEnd = "{$pm[6]}-{$pm[5]}-{$pm[4]}";
            $year = (int) $pm[3];
        }

        $opening = null;
        $closing = null;
        if (preg_match_all('/Solde au \d{2}\/\d{2}\s*\t?\+\s*([\d.]+)\s*EUR/u', $text, $oms)) {
            $opening = number_format((float) $oms[1][0], 2, '.', '');
            $closing = number_format((float) $oms[1][array_key_last($oms[1])], 2, '.', '');
        }

        $body = $this->operationBody($text);

        $transactions = [];
        // Data operacji to DD/MM, nie fragment z DD/MM/YYYY w stopce „Du … au …”.
        if (! preg_match_all(
            '/(?<![\d\/])(?P<d>\d{2}\/\d{2})(?!\/\d)[ \t]*(?P<body>[\s\S]*?)(?P<amt>[+-]\s*[\d.]+)\s*EUR/u',
            $body,
            $matches,
            PREG_SET_ORDER
        )) {
            throw new InvalidArgumentException('Nie znaleziono operacji w PDF Qonto.');
        }

        foreach ($matches as $i => $m) {
            [$day, $month] = explode('/', $m['d']);
            try {
                $valueDate = CarbonImmutable::createFromFormat(
                    'Y-m-d',
                    sprintf('%04d-%02d-%02d', $year, (int) $month, (int) $day)
                )->toDateString();
            } catch (\Throwable) {
                continue;
            }

            $lines = preg_split('/\n+/', trim($m['body'])) ?: [];
            $lines = array_values(array_filter(array_map('trim', $lines), static function (string $l): bool {
                if ($l === '') {
                    return false;
                }
                if (str_starts_with($l, 'Date de valeur')) {
                    return false;
                }
                if (preg_match('/^\d+\/\d+$/', $l)) {
                    return false;
                }
                if (str_contains($l, 'Apple Pay') || str_contains($l, 'Qonto SA') || str_contains($l, 'ACPR')) {
                    return false;
                }
                if (preg_match('/^Du\s+\d{2}\/\d{2}\/\d{4}/u', $l)) {
                    return false;
                }
                if (preg_match('/\(FR\d{2}/', $l) && str_contains($l, 'IBAN') === false) {
                    // Stopka z IBAN w nawiasie, nie kontrahent.
                    return false;
                }

                return true;
            }));

            if ($lines === []) {
                continue;
            }

            $counterparty = $lines[0];
            $detail = isset($lines[1]) ? implode("\n", array_slice($lines, 1)) : null;
            $signed = BankAmount::signed($m['amt']);
            $debitCredit = $signed < 0 ? 'D' : 'C';
            $amount = number_format(abs($signed), 2, '.', '');

            $type = null;
            $detailLower = $detail ? mb_strtolower($detail) : '';
            if ($detailLower !== '' && str_contains($detailLower, 'carte')) {
                $type = 'Carte';
            } elseif ($detailLower !== '' && (str_contains($detailLower, 'prélèvement') || str_contains($detailLower, 'prelevement'))) {
                $type = 'Prélèvement';
            } elseif ($detailLower !== '' && (str_contains($detailLower, 'transf') || str_contains($detailLower, 'virement'))) {
                $type = 'Transférer';
            }

            $information = $detail !== null && $detail !== ''
                ? $detail
                : $counterparty;

            $fingerprint = hash('sha256', implode('|', [
                'qonto-pdf',
                $accountId,
                $valueDate,
                $debitCredit,
                $amount,
                $counterparty,
                $detail ?? '',
                (string) $i,
            ]));

            $transactions[] = [
                'value_date' => $valueDate,
                'entry_date' => $valueDate,
                'debit_credit' => $debitCredit,
                'amount' => $amount,
                'currency' => 'EUR',
                'funds_code' => null,
                'transaction_type' => $type,
                'customer_reference' => $detail !== null ? mb_substr(str_replace("\n", ' ', $detail), 0, 64) : null,
                'bank_reference' => null,
                'supplementary_details' => null,
                'information' => $information,
                'counterparty_name' => $counterparty,
                'counterparty_iban' => null,
                'counterparty_account' => null,
                'counterparty_bic' => null,
                'fingerprint' => $fingerprint,
                'raw_61' => mb_substr($m[0], 0, 512),
                'raw_86' => $detail,
            ];
        }

        if ($transactions === []) {
            throw new InvalidArgumentException('PDF Qonto nie zawiera rozpoznawalnych operacji.');
        }

        $statementNumber = ($periodStart && $periodEnd)
            ? str_replace('-', '', $periodStart).'-'.str_replace('-', '', $periodEnd)
            : null;

        return [[
            'transaction_reference' => $statementNumber ? 'QONTO-PDF-'.$statementNumber : 'QONTO-PDF',
            'account_identification' => $accountId,
            'statement_number' => $statementNumber,
            'statement_sequence' => 1,
            'opening_balance_date' => $periodStart,
            'opening_balance_dc' => $opening !== null ? 'C' : null,
            'opening_balance' => $opening,
            'closing_balance_date' => $periodEnd,
            'closing_balance_dc' => $closing !== null ? 'C' : null,
            'closing_balance' => $closing,
            'currency' => 'EUR',
            'transactions' => $transactions,
        ]];
    }

    private function operationBody(string $text): string
    {
        $body = $text;
        if (preg_match('/Date de valeurTransactions\s*Débit Crédit([\s\S]+)/u', $text, $bm)) {
            $body = $bm[1];
        }

        // Stopki stron: nazwa + IBAN + okres + „2/3”.
        $body = preg_replace(
            '/[^\n]*\(FR\d{2}[\d\s]+\)\s*\n\s*Du\s+\d{2}\/\d{2}\/\d{4}\s+au\s+\d{2}\/\d{2}\/\d{4}\s*\n\s*\d+\s*\/\s*\d+/u',
            "\n",
            $body
        ) ?? $body;
        $body = preg_replace(
            '/Du\s+\d{2}\/\d{2}\/\d{4}\s+au\s+\d{2}\/\d{2}\/\d{4}\s*\n\s*\d+\s*\/\s*\d+/u',
            "\n",
            $body
        ) ?? $body;

        // Promo Apple Pay + tekst prawny Qonto SA — NIE kotwiczyć w „16958.”
        // (na nowszych PDF-ach numer ACPR jest dopiero na ostatniej stronie i
        // nienasycony match wycinałby wszystkie operacje ze środka wyciągu).
        $body = preg_replace(
            '/Toutes les cartes[\s\S]*?(?=Date de valeurTransactions|(?<![\d\/])\d{2}\/\d{2}(?!\/\d)|$)/u',
            "\n",
            $body
        ) ?? $body;
        $body = preg_replace(
            '/Qonto SA,[\s\S]*?(?=Date de valeurTransactions|(?<![\d\/])\d{2}\/\d{2}(?!\/\d)|$)/u',
            "\n",
            $body
        ) ?? $body;
        $body = preg_replace(
            '/et supervisé par l\'Autorité[\s\S]*?16958\./u',
            "\n",
            $body
        ) ?? $body;
        $body = preg_replace('/Date de valeurTransactions\s*Débit Crédit/u', "\n", $body) ?? $body;

        return $body;
    }
}
