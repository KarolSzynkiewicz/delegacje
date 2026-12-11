<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Parser tekstu z PDF wyciągu Wise („Wyciąg z rachunku” / Account statement).
 */
class WisePdfParser
{
    private const MONTHS = [
        'stycznia' => 1,
        'lutego' => 2,
        'marca' => 3,
        'kwietnia' => 4,
        'maja' => 5,
        'czerwca' => 6,
        'lipca' => 7,
        'sierpnia' => 8,
        'września' => 9,
        'października' => 10,
        'listopada' => 11,
        'grudnia' => 12,
        // EN fallback
        'january' => 1,
        'february' => 2,
        'march' => 3,
        'april' => 4,
        'may' => 5,
        'june' => 6,
        'july' => 7,
        'august' => 8,
        'september' => 9,
        'october' => 10,
        'november' => 11,
        'december' => 12,
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function parse(string $text): array
    {
        $text = $this->normalizeText($text);
        if ($text === '' || (stripos($text, 'Wise') === false && stripos($text, 'TRWIBEB') === false)) {
            throw new InvalidArgumentException('Nie rozpoznano PDF Wise.');
        }

        if (! preg_match('/IBAN\s*\n?\s*((?:BE|PL|DE|FR|GB|EE|LT|LV)[\d\s]+)/iu', $text, $im)) {
            throw new InvalidArgumentException('Brak IBAN w PDF Wise.');
        }
        $accountId = BankAccount::normalizeAccountId($im[1]);

        $currency = 'EUR';
        if (preg_match('/Wyci[aą]g z rachunku w\s+([A-Z]{3})/iu', $text, $cm)
            || preg_match('/Account statement in\s+([A-Z]{3})/iu', $text, $cm)) {
            $currency = strtoupper($cm[1]);
        }

        $periodStart = null;
        $periodEnd = null;
        if (preg_match(
            '/(\d{1,2}\s+\p{L}+\s+\d{4})\s*\[[^\]]+\]\s*-\s*(\d{1,2}\s+\p{L}+\s+\d{4})/u',
            $text,
            $pm
        )) {
            $periodStart = $this->parsePolishDate($pm[1]);
            $periodEnd = $this->parsePolishDate($pm[2]);
        }

        $closing = null;
        if (preg_match('/'.$currency.'\s+na dzie[nń][^\n]*?\t?([\d\s\x{00A0}]+,\d{2})\s+'.$currency.'/iu', $text, $clm)) {
            $closing = BankAmount::absolute($clm[1]);
        }

        $body = $text;
        if (preg_match('/Opis\s+Przychodz[aą]ce\s+Wychodz[aą]ce\s+Kwota([\s\S]+)/iu', $text, $bm)
            || preg_match('/Description\s+Money in\s+Money out\s+Amount([\s\S]+)/iu', $text, $bm)) {
            $body = $bm[1];
        }
        // Stopka prawna / kolejna strona.
        $body = preg_replace('/ref:[a-f0-9-]+\s+\d+\s*\/\s*\d+/iu', "\n", $body) ?? $body;
        if (preg_match('/Wise to nazwa handlowa|Wise is a trading name|Potrzebujesz pomocy\?/iu', $body, $cut, PREG_OFFSET_CAPTURE)) {
            $body = substr($body, 0, $cut[0][1]);
        }

        $monthAlt = implode('|', array_map(static fn (string $m) => preg_quote($m, '/'), array_keys(self::MONTHS)));
        if (! preg_match_all(
            '/(?P<meta>(?P<day>\d{1,2})\s+(?P<month>'.$monthAlt.')\s+(?P<year>\d{4})\s*\|\s*(?P<details>[^\n]+))/iu',
            $body,
            $matches,
            PREG_OFFSET_CAPTURE | PREG_SET_ORDER
        )) {
            throw new InvalidArgumentException('Nie znaleziono operacji w PDF Wise.');
        }

        $transactions = [];
        foreach ($matches as $i => $m) {
            $valueDate = $this->parsePolishDate(trim($m['day'][0].' '.$m['month'][0].' '.$m['year'][0]));
            if ($valueDate === null) {
                continue;
            }

            $start = $i === 0 ? 0 : ($matches[$i - 1][0][1] + strlen($matches[$i - 1][0][0]));
            $end = $m[0][1];
            $pre = trim(substr($body, $start, $end - $start));
            if ($pre === '') {
                continue;
            }

            $money = $this->extractAmountAndBalance($pre);
            if ($money === null) {
                continue;
            }

            [$amountSigned, $description] = $money;
            $debitCredit = $amountSigned < 0 ? 'D' : 'C';
            $amount = number_format(abs($amountSigned), 2, '.', '');

            $details = trim($m['details'][0]);
            $txId = null;
            $title = null;
            if (preg_match('/Transakcja:\s*(\S+)/iu', $details, $xm)) {
                $txId = rtrim($xm[1], '|');
            }
            if (preg_match('/Tytuł:\s*(.+)$/iu', $details, $xm)) {
                $title = trim($xm[1]);
            }

            $counterparty = $this->extractCounterparty($description);
            $type = $this->guessType($description, $txId);
            $information = trim(implode("\n", array_filter([$description, $title, $details])));

            $fingerprint = hash('sha256', implode('|', [
                'wise-pdf',
                $accountId,
                $valueDate,
                $debitCredit,
                $amount,
                $txId ?? $description,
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
                'customer_reference' => $title !== null ? mb_substr($title, 0, 64) : ($txId !== null ? mb_substr($txId, 0, 64) : null),
                'bank_reference' => $txId !== null ? mb_substr($txId, 0, 64) : null,
                'supplementary_details' => null,
                'information' => $information !== '' ? $information : null,
                'counterparty_name' => $counterparty,
                'counterparty_iban' => null,
                'counterparty_account' => null,
                'counterparty_bic' => null,
                'fingerprint' => $fingerprint,
                'raw_61' => mb_substr($m[0][0], 0, 512),
                'raw_86' => mb_substr($pre."\n".$details, 0, 2000),
            ];
        }

        if ($transactions === []) {
            throw new InvalidArgumentException('PDF Wise nie zawiera rozpoznawalnych operacji.');
        }

        $statementNumber = ($periodStart && $periodEnd)
            ? str_replace('-', '', $periodStart).'-'.str_replace('-', '', $periodEnd)
            : null;

        return [[
            'transaction_reference' => $statementNumber ? 'WISE-PDF-'.$statementNumber : 'WISE-PDF',
            'account_identification' => $accountId,
            'statement_number' => $statementNumber,
            'statement_sequence' => 1,
            'opening_balance_date' => $periodStart,
            'opening_balance_dc' => null,
            'opening_balance' => null,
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

        return trim($text);
    }

    /**
     * @return array{0: float, 1: string}|null [signed amount, description]
     */
    private function extractAmountAndBalance(string $pre): ?array
    {
        // Opis + kwota (+ opcjonalne saldo). Kwoty: -1 147,20 / 30 000,00 / 94,16
        if (! preg_match(
            '/^(?P<desc>[\s\S]*?)(?P<amt>[+-]?\d{1,3}(?:[ \d]{0,12})?,\d{2})(?:\s+(?P<bal>\d{1,3}(?:[ \d]{0,12})?,\d{2}))?\s*$/u',
            trim($pre),
            $m
        )) {
            return null;
        }

        $desc = trim(preg_replace('/\s+/u', ' ', $m['desc']) ?? $m['desc']);
        $signed = BankAmount::signed($m['amt']);

        return [$signed, $desc];
    }

    private function extractCounterparty(string $description): ?string
    {
        if (preg_match('/Wysłano pieni[aą]dze do\s+(.+)$/iu', $description, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/Otrzymano pieni[aą]dze od\s+(.+?)(?:\s+z tytułem\b|$)/iu', $description, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/wydana przez\s+(.+)$/iu', $description, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/Sent money to\s+(.+)$/iu', $description, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/Received money from\s+(.+?)(?:\s+with reference\b|$)/iu', $description, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    private function guessType(string $description, ?string $txId): ?string
    {
        $d = mb_strtolower($description);
        if (str_contains($d, 'kart') || ($txId !== null && str_starts_with($txId, 'CARD-'))) {
            return 'Card';
        }
        if (str_contains($d, 'cashback')) {
            return 'Cashback';
        }
        if (str_contains($d, 'wymieniono') || str_contains($d, 'converted') || ($txId !== null && str_starts_with($txId, 'BALANCE-'))) {
            return 'Conversion';
        }
        if (str_contains($d, 'wysłano') || str_contains($d, 'otrzymano') || ($txId !== null && str_starts_with($txId, 'TRANSFER-'))) {
            return 'Transfer';
        }

        return null;
    }

    private function parsePolishDate(string $raw): ?string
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
