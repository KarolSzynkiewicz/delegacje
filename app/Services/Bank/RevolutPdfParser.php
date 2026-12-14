<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Parser tekstu z PDF wyciągu Revolut Business („Wyciąg z konta”).
 *
 * Wiersze: „28 lis 2026 CAR Merchant … €51.76 €96 491.29”
 * Typy: CAR / MOA / MOR / MOS / FEE / ATM / EXO / EXI.
 */
class RevolutPdfParser
{
    private const MONTHS = [
        'sty' => 1, 'lut' => 2, 'mar' => 3, 'kwi' => 4, 'maj' => 5, 'cze' => 6,
        'lip' => 7, 'sie' => 8, 'wrz' => 9, 'paź' => 10, 'paz' => 10, 'lis' => 11, 'gru' => 12,
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
        // pełne PL (gdy PDF nie skróci)
        'stycznia' => 1, 'lutego' => 2, 'marca' => 3, 'kwietnia' => 4, 'maja' => 5,
        'czerwca' => 6, 'lipca' => 7, 'sierpnia' => 8, 'września' => 9,
        'października' => 10, 'listopada' => 11, 'grudnia' => 12,
    ];

    private const TYPES = 'CAR|MOA|MOR|MOS|FEE|ATM|EXO|EXI';

    private const CREDIT_TYPES = ['MOA', 'MOR', 'EXI'];

    /**
     * @return list<array<string, mixed>>
     */
    public function parse(string $text): array
    {
        $text = $this->normalizeText($text);
        if ($text === '' || (stripos($text, 'Revolut') === false && stripos($text, 'REVOLT21') === false)) {
            throw new InvalidArgumentException('Nie rozpoznano PDF Revolut.');
        }

        if (! preg_match('/IBAN\s+(LT[\d\s]+)/iu', $text, $im)
            && ! preg_match('/IBAN\s*((?:LT|PL|DE|FR|GB|BE)[\d\s]{14,40})/iu', $text, $im)) {
            throw new InvalidArgumentException('Brak IBAN w PDF Revolut.');
        }
        $accountId = BankAccount::normalizeAccountId($im[1]);

        $currency = 'EUR';
        if (preg_match('/Waluta\s+([A-Z]{3})/iu', $text, $cm)) {
            $currency = strtoupper($cm[1]);
        }

        $opening = null;
        if (preg_match('/Saldo pocz[aą]tkowe\s+€?\s*([\d\s]+[.,]\d{2})/iu', $text, $om)) {
            $opening = BankAmount::absolute($om[1]);
        }
        $closing = null;
        if (preg_match('/Saldo ko[nń]cowe\s+€?\s*([\d\s]+[.,]\d{2})/iu', $text, $clm)) {
            $closing = BankAmount::absolute($clm[1]);
        }

        $periodStart = null;
        $periodEnd = null;
        if (preg_match(
            '/Transakcje\s*od\s*(\d{1,2}\s+\p{L}+\s+\d{4})\s*do\s*(\d{1,2}\s+\p{L}+\s+\d{4})/iu',
            $text,
            $pm
        )) {
            $periodStart = $this->parseDate($pm[1]);
            $periodEnd = $this->parseDate($pm[2]);
        }

        $body = $text;
        if (preg_match('/Data\s*\(UTC\)\s*Opis([\s\S]+)/iu', $text, $bm)) {
            $body = $bm[1];
        }
        if (preg_match('/Rodzaje transakcji/iu', $body, $cut, PREG_OFFSET_CAPTURE)) {
            $body = substr($body, 0, $cut[0][1]);
        }

        $monthAlt = implode('|', array_map(
            static fn (string $m) => preg_quote($m, '/'),
            array_keys(self::MONTHS)
        ));
        $typeAlt = self::TYPES;

        if (! preg_match_all(
            '/(?P<head>(?P<day>\d{1,2})\s+(?P<mon>'.$monthAlt.')\s+(?P<year>\d{4})\s+(?P<type>'.$typeAlt.')\s+(?P<label>[^\n]*))/iu',
            $body,
            $matches,
            PREG_OFFSET_CAPTURE | PREG_SET_ORDER
        )) {
            throw new InvalidArgumentException('Nie znaleziono operacji w PDF Revolut.');
        }

        $transactions = [];
        foreach ($matches as $i => $m) {
            $valueDate = $this->parseDate(trim($m['day'][0].' '.$m['mon'][0].' '.$m['year'][0]));
            if ($valueDate === null) {
                continue;
            }

            $type = strtoupper($m['type'][0]);
            $label = trim($m['label'][0]);
            $start = $m[0][1] + strlen($m[0][0]);
            $end = isset($matches[$i + 1]) ? $matches[$i + 1][0][1] : strlen($body);
            $tail = substr($body, $start, $end - $start);
            // Stopka Revolut między stronami — obetnij.
            if (preg_match('/Zg[lł]o[sś]\s+utrat[eę]|Revolut Bank UAB to instytucja/iu', $tail, $fc, PREG_OFFSET_CAPTURE)) {
                $tail = substr($tail, 0, $fc[0][1]);
            }

            $block = trim($label."\n".$tail);
            $amount = $this->extractEuroAmount($block);
            if ($amount === null) {
                continue;
            }

            $debitCredit = in_array($type, self::CREDIT_TYPES, true) ? 'C' : 'D';
            $description = $this->cleanDescription($type, $label, $tail);
            $counterparty = $this->extractCounterparty($type, $description);
            $information = $description;
            if (preg_match('/Kurs wymiany[^\n]+/iu', $tail, $xm)) {
                $information = trim($description."\n".trim($xm[0]));
            }

            $fingerprint = hash('sha256', implode('|', [
                'revolut-pdf',
                $accountId,
                $valueDate,
                $debitCredit,
                $amount,
                $type,
                $description,
                (string) $i,
            ]));

            $transactions[] = [
                'value_date' => $valueDate,
                'entry_date' => $valueDate,
                'debit_credit' => $debitCredit,
                'amount' => $amount,
                'currency' => $currency,
                'funds_code' => null,
                'transaction_type' => $type,
                'customer_reference' => null,
                'bank_reference' => null,
                'supplementary_details' => null,
                'information' => $information !== '' ? $information : $type,
                'counterparty_name' => $counterparty,
                'counterparty_iban' => null,
                'counterparty_account' => null,
                'counterparty_bic' => null,
                'fingerprint' => $fingerprint,
                'raw_61' => mb_substr($m[0][0], 0, 512),
                'raw_86' => mb_substr($block, 0, 2000),
            ];
        }

        if ($transactions === []) {
            throw new InvalidArgumentException('PDF Revolut nie zawiera rozpoznawalnych operacji.');
        }

        return [[
            'transaction_reference' => 'REVOLUT-PDF',
            'account_identification' => $accountId,
            'statement_number' => $periodStart && $periodEnd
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

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace("\u{00A0}", ' ', $text);
        // PDF skleja „Transakcjeod1 listopada…”
        $text = preg_replace('/Transakcje\s*od/iu', 'Transakcje od ', $text) ?? $text;
        $text = preg_replace('/(\d{4})\s*do\s*/iu', '$1 do ', $text) ?? $text;

        return trim($text);
    }

    private function extractEuroAmount(string $block): ?string
    {
        if (! preg_match_all('/€\s*([+-]?[\d\s]+[.,]\d{2})/u', $block, $mm)) {
            // Bez symbolu euro — pierwsza kwota w stylu Revolut.
            if (! preg_match_all('/(?<![\d.,])([+-]?[\d\s]+[.,]\d{2})(?!\s*PLN)/u', $block, $mm)) {
                return null;
            }
        }

        $raw = $mm[1][0] ?? null;

        return $raw !== null ? BankAmount::absolute($raw) : null;
    }

    private function cleanDescription(string $type, string $label, string $tail): string
    {
        $extra = [];
        foreach (preg_split('/\n+/', $tail) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/^€|Kurs wymiany|\d+[.,]\d{2}\s*PLN/iu', $line)) {
                continue;
            }
            if (preg_match('/^Zg[lł]o[sś]|Revolut Bank|Uzyskaj pomoc|Zeskanuj/iu', $line)) {
                break;
            }
            $extra[] = $line;
        }

        $desc = trim(preg_replace('/\s+/u', ' ', $label.' '.implode(' ', $extra)) ?? $label);
        // Usuń kwoty/salda wklejone w tę samą linię.
        $desc = trim(preg_replace('/€\s*[\d\s]+[.,]\d{2}/u', '', $desc) ?? $desc);

        return trim($desc);
    }

    private function extractCounterparty(string $type, string $description): ?string
    {
        if (preg_match('/Wp[lł]ata [sś]rodk[oó]w przez:\s*(.+?)(?:\s*[•·]|$)/iu', $description, $m)) {
            return mb_substr(trim($m[1]), 0, 255);
        }
        if (preg_match('/(?:Wys[lł]ano|Przelew do)\s*:?\s*(.+)$/iu', $description, $m)) {
            return mb_substr(trim($m[1]), 0, 255);
        }
        if (in_array($type, ['FEE', 'EXO', 'EXI'], true)) {
            return null;
        }
        if (in_array($type, ['CAR', 'ATM', 'MOS', 'MOR', 'MOA'], true)) {
            $name = trim(preg_replace('/^(CAR|ATM|MOS|MOR|MOA)\s+/iu', '', $description) ?? $description);
            $name = trim(preg_replace('/\s*[•·].*$/u', '', $name) ?? $name);
            if ($name !== '' && ! preg_match('/^Op[lł]ata\b/iu', $name)) {
                return mb_substr($name, 0, 255);
            }
        }

        return null;
    }

    private function parseDate(string $raw): ?string
    {
        $raw = trim(preg_replace('/\s+/u', ' ', $raw) ?? $raw);
        if (! preg_match('/^(\d{1,2})\s+(\p{L}+)\s+(\d{4})$/u', $raw, $m)) {
            return null;
        }
        $month = self::MONTHS[mb_strtolower($m[2])] ?? null;
        if ($month === null) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat(
                'Y-m-d',
                sprintf('%04d-%02d-%02d', (int) $m[3], $month, (int) $m[1])
            )->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
