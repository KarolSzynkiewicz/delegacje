<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use InvalidArgumentException;

/**
 * Parser tekstu z PDF wyciągu Credit Agricole (PL) — bogatsze pola niż typowe MT940.
 * Jeden plik często zawiera kilka rachunków (np. PLN + EUR) — każdy jako osobny statement.
 */
class CreditAgricolePdfParser
{
    /**
     * @return list<array<string, mixed>>
     */
    public function parse(string $text): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') {
            throw new InvalidArgumentException('Pusty tekst wyciągu Credit Agricole.');
        }

        // Usuń stopki CA powtarzane na stronach — limit długości, żeby urwany footer
        // nie „zjadł” operacji z kolejnych stron aż do następnego Regon.
        $clean = preg_replace(
            '/DOKUMENT SPORZĄDZONY ELEKTRONICZNIE,[\s\S]{0,1200}?Regon:\s*\d+\./u',
            "\n",
            $text
        ) ?? $text;
        $clean = preg_replace(
            '/DOKUMENT SPORZĄDZONY ELEKTRONICZNIE,[^\n]*(?:\n[^\n]{0,200}){0,8}/u',
            "\n",
            $clean
        ) ?? $clean;

        if (! preg_match_all(
            '/Podsumowanie stanu konta\s+([\d\s]+)\s+z dnia\s+(\d{4}-\d{2}-\d{2})/u',
            $clean,
            $headers,
            PREG_OFFSET_CAPTURE | PREG_SET_ORDER
        )) {
            throw new InvalidArgumentException('Nie znaleziono numeru rachunku w PDF Credit Agricole.');
        }

        $statements = [];
        foreach ($headers as $i => $header) {
            $start = $header[0][1];
            $end = isset($headers[$i + 1]) ? $headers[$i + 1][0][1] : strlen($clean);
            $section = substr($clean, $start, $end - $start);
            $statements[] = $this->parseAccountSection($section, $header[1][0], $header[2][0], $i);
        }

        if ($statements === []) {
            throw new InvalidArgumentException('Nie znaleziono rachunków w PDF Credit Agricole.');
        }

        return $statements;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseAccountSection(string $section, string $accountRaw, string $closingDate, int $sectionIndex): array
    {
        $digits = preg_replace('/\D+/', '', $accountRaw) ?? '';
        $accountId = strlen($digits) === 26 ? 'PL'.$digits : BankAccount::normalizeAccountId($digits);
        if ($accountId === '') {
            throw new InvalidArgumentException('Pusty numer rachunku w sekcji Credit Agricole.');
        }

        $currency = 'PLN';
        if (preg_match('/Wszystkie kwoty w\s+([A-Z]{3})/u', $section, $cm)) {
            $currency = $cm[1];
        }

        $periodStart = null;
        $periodEnd = null;
        if (preg_match('/za okres od\s+(\d{4}-\d{2}-\d{2})\s+do\s+(\d{4}-\d{2}-\d{2})/u', $section, $pm)) {
            $periodStart = $pm[1];
            $periodEnd = $pm[2];
        }

        $opening = null;
        $openingDc = null;
        if (preg_match('/SALDO POCZĄTKOWE\s+(-?[\d\s]+,\d{2})/u', $section, $om)) {
            $openingSigned = BankAmount::signed($om[1]);
            $opening = number_format(abs($openingSigned), 2, '.', '');
            $openingDc = $openingSigned < 0 ? 'D' : 'C';
        }

        $statementNumber = null;
        if (preg_match('/Numer wyciągu:\s*(\d+)/u', $section, $nm)) {
            $statementNumber = $nm[1];
        }

        $transactions = [];
        $matches = [];
        // Kwota bywa w tej samej linii co opis albo 1–2 linie niżej (np. „Walutowa EUR”).
        if (preg_match_all(
            '/(\d{4}-\d{2}-\d{2})\s+Opis operacji:\s*(.+?)(?:\n(?!\d{4}-\d{2}-\d{2}\s+Opis operacji:)[^\n]*){0,3}?\s+(-?[\d\s]+,\d{2})(?:\s+(-?[\d\s]+,\d{2}))?(?=\n|$)/u',
            $section,
            $matches,
            PREG_OFFSET_CAPTURE | PREG_SET_ORDER
        )) {
            foreach ($matches as $i => $m) {
                $start = $m[0][1] + strlen($m[0][0]);
                $end = isset($matches[$i + 1]) ? $matches[$i + 1][0][1] : strlen($section);
                $block = trim(substr($section, $start, $end - $start));

                $date = $m[1][0];
                $opisRaw = trim($m[2][0]);
                $opis = trim(explode("\n", $opisRaw)[0] ?? $opisRaw);
                // Odfiltruj kwoty przypadkiem złapane w opis przy układzie wieloliniowym.
                $opis = trim(preg_replace('/\s+-?[\d\s]+,\d{2}(?:\s+-?[\d\s]+,\d{2})?$/u', '', $opis) ?? $opis);
                $amountSigned = BankAmount::signed($m[3][0]);
                $debitCredit = $amountSigned < 0 ? 'D' : 'C';
                $amount = number_format(abs($amountSigned), 2, '.', '');

                $counterparty = null;
                $title = null;
                $bankRef = null;
                $counterpartyAccount = null;
                $extra = [];

                if (preg_match('/Wpłacający:\s*(.+)/u', $block, $x)) {
                    $counterparty = trim($x[1]);
                }
                if (preg_match('/Odbiorca:\s*(.+)/u', $block, $x)) {
                    $counterparty = trim($x[1]);
                }
                if (preg_match('/Tytuł operacji:\s*(.+)/u', $block, $x)) {
                    $title = trim($x[1]);
                }
                if (preg_match('/Identyfikator operacji:\s*(\S+)/u', $block, $x)) {
                    $bankRef = trim($x[1]);
                }
                if (preg_match('/"Drugi" rachunek:\s*(\d+)/u', $block, $x)) {
                    $counterpartyAccount = $x[1];
                }
                if (preg_match('/Miejsce transakcji:\s*([^\t\n]+)/u', $block, $x)) {
                    $place = trim($x[1]);
                    $extra[] = 'Miejsce: '.$place;
                    if ($counterparty === null) {
                        $counterparty = $place;
                    }
                }
                if (preg_match('/Numer karty:\s*(\S+)/u', $block, $x)) {
                    $extra[] = 'Karta: '.$x[1];
                }
                if (preg_match('/Rachunek odbiorcy:\s*(\d+)/u', $block, $x)) {
                    $counterpartyAccount = $x[1];
                }

                $infoParts = array_filter([$opis, $title, ...$extra]);
                $information = implode("\n", $infoParts);

                $fingerprint = hash('sha256', implode('|', [
                    'ca-pdf',
                    $accountId,
                    $date,
                    $debitCredit,
                    $amount,
                    $opis,
                    $title ?? '',
                    $bankRef ?? '',
                    (string) $i,
                ]));

                $transactions[] = [
                    'value_date' => $date,
                    'entry_date' => $date,
                    'debit_credit' => $debitCredit,
                    'amount' => $amount,
                    'currency' => $currency,
                    'funds_code' => null,
                    'transaction_type' => mb_substr($opis, 0, 64),
                    'customer_reference' => $title !== null ? mb_substr($title, 0, 64) : null,
                    'bank_reference' => $bankRef !== null ? mb_substr($bankRef, 0, 64) : null,
                    'supplementary_details' => null,
                    'information' => $information !== '' ? $information : null,
                    'counterparty_name' => $counterparty,
                    'counterparty_iban' => null,
                    'counterparty_account' => $counterpartyAccount,
                    'counterparty_bic' => null,
                    'fingerprint' => $fingerprint,
                    'raw_61' => mb_substr($m[0][0], 0, 512),
                    'raw_86' => mb_substr($block, 0, 2000),
                ];
            }
        }

        if ($transactions === [] && ! preg_match('/SALDO POCZĄTKOWE/u', $section)) {
            throw new InvalidArgumentException('Nie znaleziono operacji w sekcji Credit Agricole ('.$accountId.').');
        }

        $closing = null;
        if (preg_match('/SALDO KOŃCOWE\s+(-?[\d\s]+,\d{2})/u', $section, $clm)) {
            $closing = BankAmount::absolute($clm[1]);
        } elseif ($transactions !== [] && ! empty($matches[array_key_last($matches)][4][0] ?? null)) {
            $closing = BankAmount::absolute($matches[array_key_last($matches)][4][0]);
        }

        $suffix = $statementNumber
            ? 'CA-'.$statementNumber.($sectionIndex > 0 ? '-'.$currency : '')
            : 'CA-PDF-'.$currency;

        return [
            'transaction_reference' => $suffix,
            'account_identification' => $accountId,
            'statement_number' => $statementNumber,
            'statement_sequence' => $sectionIndex + 1,
            'opening_balance_date' => $periodStart,
            'opening_balance_dc' => $openingDc,
            'opening_balance' => $opening,
            'closing_balance_date' => $closingDate ?: $periodEnd,
            'closing_balance_dc' => $closing !== null ? 'C' : null,
            'closing_balance' => $closing,
            'currency' => $currency,
            'transactions' => $transactions,
        ];
    }
}
