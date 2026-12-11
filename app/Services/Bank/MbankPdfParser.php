<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use InvalidArgumentException;

/**
 * Parser tekstu z PDF mBank „Elektroniczne zestawienie operacji”.
 * Często bogatszy opis niż raport MT940 (kontrahent + tytuł faktury).
 */
class MbankPdfParser
{
    /**
     * @return list<array<string, mixed>>
     */
    public function parse(string $text): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '' || stripos($text, 'mBank') === false) {
            throw new InvalidArgumentException('Nie rozpoznano PDF mBank.');
        }

        if (! preg_match('/Nr rachunku\s+([\d\s]+)/u', $text, $am)) {
            throw new InvalidArgumentException('Brak numeru rachunku w PDF mBank.');
        }
        $digits = preg_replace('/\D+/', '', $am[1]) ?? '';
        $accountId = strlen($digits) === 26 ? 'PL'.$digits : BankAccount::normalizeAccountId($digits);

        $currency = 'PLN';
        if (preg_match('/Waluta\s+([A-Z]{3})/u', $text, $cm)) {
            $currency = $cm[1];
        }

        $periodStart = null;
        $periodEnd = null;
        if (preg_match('/za okres od\s+(\d{4}-\d{2}-\d{2})\s+do\s+(\d{4}-\d{2}-\d{2})/u', $text, $pm)) {
            $periodStart = $pm[1];
            $periodEnd = $pm[2];
        }

        $opening = null;
        if (preg_match('/Saldo początkowe:\s*(-?[\d\s]+,\d{2})/u', $text, $om)) {
            $opening = BankAmount::absolute($om[1]);
        }

        // Wycinek od „Operacje” / Saldo początkowe.
        $body = $text;
        if (preg_match('/Saldo początkowe:[^\n]*\n([\s\S]+)/u', $text, $bm)) {
            $body = $bm[1];
        }
        $body = preg_replace('/Strona\s*:\s*\d+\s*\/\s*\d+/u', "\n", $body) ?? $body;
        $body = preg_replace('/Data\s*\nksięgowania\s*\nData\s*\noperacji\s*\nOpis operacji\s*Kwota Saldo po\s*\noperacji/u', "\n", $body) ?? $body;
        $body = preg_replace('/\nSaldo końcowe:.*$/us', "\n", $body) ?? $body;
        // Nagłówki powtórzone na kolejnych stronach (po numerze strony).
        $body = preg_replace(
            '/mBank S\.A\.[\s\S]{0,400}?Elektroniczne zestawienie operacji[^\n]*\n/u',
            "\n",
            $body
        ) ?? $body;

        if (! preg_match_all(
            '/(?P<head>(\d{4}-\d{2}-\d{2})(\d{4}-\d{2}-\d{2})([^\n]+))\n(?P<rest>[\s\S]*?)(?=(?:\d{4}-\d{2}-\d{2}\d{4}-\d{2}-\d{2})|\z)/u',
            $body,
            $matches,
            PREG_SET_ORDER
        )) {
            throw new InvalidArgumentException('Nie znaleziono operacji w PDF mBank.');
        }

        $transactions = [];
        foreach ($matches as $i => $m) {
            $entryDate = $m[2];
            $valueDate = $m[3];
            $typeLine = trim($m[4]);
            $rest = trim($m['rest']);

            // Ostatnia linia z kwotą i saldem (bez \n w kwocie — [\d ] nie \s).
            // Czasem brak salda (urwanie na końcu strony) — wystarczy sama kwota.
            if (! preg_match('/(-?[0-9 ]+,\d{2})(?: +(-?[0-9 ]+,\d{2}))? *$/u', $rest, $money)) {
                if (preg_match('/^(.+?)\t(-?[0-9 ]+,\d{2})(?: +(-?[0-9 ]+,\d{2}))?$/u', $typeLine, $tm)) {
                    $typeLine = trim($tm[1]);
                    $money = [1 => $tm[2], 2 => $tm[3] ?? null];
                    $rest = '';
                } else {
                    continue;
                }
            }

            $amountSigned = BankAmount::signed($money[1]);
            $debitCredit = $amountSigned < 0 ? 'D' : 'C';
            $amount = number_format(abs($amountSigned), 2, '.', '');

            $detailLines = preg_split('/\n+/', $rest) ?: [];
            $detailLines = array_values(array_filter(array_map('trim', $detailLines), static function (string $l): bool {
                return $l !== '' && ! preg_match('/^-?[0-9 ]+,\d{2} +-?[0-9 ]+,\d{2}$/u', $l);
            }));

            $counterparty = $detailLines[0] ?? null;
            $title = null;
            $counterpartyAccount = null;
            foreach ($detailLines as $line) {
                if (preg_match('/^\d{26}$/', preg_replace('/\s+/', '', $line) ?? '')) {
                    $counterpartyAccount = preg_replace('/\s+/', '', $line);
                } elseif (preg_match('/FAKTURA|OPŁAT|WYNAGRODZENIE|POLISA|NO\./iu', $line)) {
                    $title = $line;
                }
            }
            if ($title === null && isset($detailLines[2])) {
                $title = $detailLines[array_key_last($detailLines)];
            }

            $information = trim(implode("\n", array_filter([$typeLine, ...$detailLines])));

            $fingerprint = hash('sha256', implode('|', [
                'mbank-pdf',
                $accountId,
                $valueDate,
                $entryDate,
                $debitCredit,
                $amount,
                $typeLine,
                $title ?? '',
                (string) $i,
            ]));

            $transactions[] = [
                'value_date' => $valueDate,
                'entry_date' => $entryDate,
                'debit_credit' => $debitCredit,
                'amount' => $amount,
                'currency' => $currency,
                'funds_code' => null,
                'transaction_type' => mb_substr($typeLine, 0, 64),
                'customer_reference' => $title !== null ? mb_substr($title, 0, 64) : null,
                'bank_reference' => null,
                'supplementary_details' => null,
                'information' => $information !== '' ? $information : null,
                'counterparty_name' => $counterparty,
                'counterparty_iban' => null,
                'counterparty_account' => $counterpartyAccount,
                'counterparty_bic' => null,
                'fingerprint' => $fingerprint,
                'raw_61' => mb_substr($m['head'], 0, 512),
                'raw_86' => mb_substr($rest, 0, 2000),
            ];
        }

        if ($transactions === []) {
            throw new InvalidArgumentException('PDF mBank nie zawiera rozpoznawalnych operacji.');
        }

        $closing = null;
        if (preg_match_all('/(-?[0-9 ]+,\d{2}) +(-?[0-9 ]+,\d{2}) *$/um', $body, $cm)) {
            $closing = BankAmount::absolute($cm[2][array_key_last($cm[2])]);
        }

        return [[
            'transaction_reference' => 'MBANK-PDF',
            'account_identification' => $accountId,
            'statement_number' => ($periodStart && $periodEnd)
                ? str_replace('-', '', $periodStart).'-'.str_replace('-', '', $periodEnd)
                : null,
            'statement_sequence' => 1,
            'opening_balance_date' => $periodStart,
            'opening_balance_dc' => $opening !== null ? 'C' : null,
            'opening_balance' => $opening,
            'closing_balance_date' => $periodEnd,
            'closing_balance_dc' => $closing !== null ? 'C' : null,
            'closing_balance' => $closing,
            'currency' => $currency,
            'transactions' => $transactions,
        ]];
    }
}
