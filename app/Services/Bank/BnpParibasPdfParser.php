<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Parser tekstu z PDF „Wyciąg bankowy” BNP Paribas Bank Polska.
 */
class BnpParibasPdfParser
{
    /**
     * @return list<array<string, mixed>>
     */
    public function parse(string $text): array
    {
        $text = $this->normalizeText($text);
        if ($text === '' || (
            stripos($text, 'BNP Paribas') === false
            && stripos($text, 'PPABPLPK') === false
            && ! preg_match('/Wyci[aą]g bankowy nr/iu', $text)
        )) {
            throw new InvalidArgumentException('Nie rozpoznano PDF BNP Paribas.');
        }

        $accountId = '';
        if (preg_match('/IBAN\s*(PL[\d\s]+)/iu', $text, $im)) {
            $accountId = BankAccount::normalizeAccountId($im[1]);
        } elseif (preg_match('/NRB\s*([\d\s]+)/iu', $text, $nm)) {
            $digits = preg_replace('/\D+/', '', $nm[1]) ?? '';
            $accountId = strlen($digits) === 26 ? 'PL'.$digits : BankAccount::normalizeAccountId($digits);
        }
        if ($accountId === '') {
            throw new InvalidArgumentException('Brak IBAN / NRB w PDF BNP Paribas.');
        }

        $currency = 'PLN';
        if (preg_match('/Waluta rachunku\s+([A-Z]{3})/iu', $text, $cm)) {
            $currency = $cm[1];
        }

        $periodStart = null;
        $periodEnd = null;
        if (preg_match('/Za okres\s+(\d{2})\.(\d{2})\.(\d{4})\s*-\s*(\d{2})\.(\d{2})\.(\d{4})/u', $text, $pm)) {
            $periodStart = "{$pm[3]}-{$pm[2]}-{$pm[1]}";
            $periodEnd = "{$pm[6]}-{$pm[5]}-{$pm[4]}";
        }

        $statementNumber = null;
        if (preg_match('/Wyci[aą]g bankowy nr\s+(\S+)/iu', $text, $sm)) {
            $statementNumber = rtrim($sm[1], '.');
        }

        $opening = null;
        $closing = null;
        if (preg_match('/Saldo ksi[eę]gowe otwarcia\s+(-?[\d\s]+,\d{2})/iu', $text, $om)) {
            $opening = BankAmount::absolute($om[1]);
        }
        if (preg_match('/Saldo ksi[eę]gowe zamkni[eę]cia\s+(-?[\d\s]+,\d{2})/iu', $text, $cm2)) {
            $closing = BankAmount::absolute($cm2[1]);
        }

        $body = $text;
        if (preg_match('/Saldo\s+po operacji([\s\S]+)/iu', $text, $bm)) {
            $body = $bm[1];
        }
        if (preg_match('/Obci[aą][zż]enia\s+-?[\d\s]+,\d{2}/iu', $body, $cut, PREG_OFFSET_CAPTURE)) {
            $body = substr($body, 0, $cut[0][1]);
        }

        // Stopki stron.
        $body = preg_replace('/BNP Paribas Bank Polska[\s\S]{0,800}?www\.bnpparibas\.pl/iu', "\n", $body) ?? $body;
        $body = preg_replace('/Strona\s+\d+\s+z\s+\d+/iu', "\n", $body) ?? $body;
        $body = preg_replace('/Data\s+Data waluty\s+Rodzaj oraz szczegóły operacji[\s\S]{0,80}?po operacji/iu', "\n", $body) ?? $body;

        $lines = preg_split('/\n+/', $body) ?: [];
        $transactions = [];
        $current = null;
        $seq = 0;

        foreach ($lines as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $line) ?? $line);
            if ($line === '') {
                continue;
            }

            if (preg_match(
                '/^(?P<entry>\d{2}\.\d{2}\.\d{4})\s+(?P<value>\d{2}\.\d{2}\.\d{4})\s+(?P<label>.+?)\s+(?P<amt>-?[\d\s]+,\d{2})\s+(?P<bal>-?[\d\s]+,\d{2})$/u',
                $line,
                $m
            )) {
                if ($current !== null) {
                    $tx = $this->finalize($current, $accountId, $currency, $seq++);
                    if ($tx !== null) {
                        $transactions[] = $tx;
                    }
                }
                $current = [
                    'entry' => $m['entry'],
                    'value' => $m['value'],
                    'nature' => trim($m['label']),
                    'amount' => $m['amt'],
                    'lines' => [trim($m['label'])],
                ];

                continue;
            }

            if ($current === null) {
                continue;
            }

            $current['lines'][] = $line;
        }

        if ($current !== null) {
            $tx = $this->finalize($current, $accountId, $currency, $seq);
            if ($tx !== null) {
                $transactions[] = $tx;
            }
        }

        if ($transactions === []) {
            throw new InvalidArgumentException('PDF BNP Paribas nie zawiera rozpoznawalnych operacji.');
        }

        return [[
            'transaction_reference' => $statementNumber ? 'BNP-'.$statementNumber : 'BNP-PDF',
            'account_identification' => $accountId,
            'statement_number' => $statementNumber,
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

    /**
     * @param  array{entry: string, value: string, nature: string, amount: string, lines: list<string>}  $current
     * @return array<string, mixed>|null
     */
    private function finalize(array $current, string $accountId, string $currency, int $seq): ?array
    {
        $entryDate = $this->dmy($current['entry']);
        $valueDate = $this->dmy($current['value']);
        if ($entryDate === null || $valueDate === null) {
            return null;
        }

        $signed = BankAmount::signed($current['amount']);
        $debitCredit = $signed < 0 ? 'D' : 'C';
        $amount = number_format(abs($signed), 2, '.', '');
        $nature = $current['nature'];
        $block = implode("\n", $current['lines']);

        $counterparty = null;
        foreach ($current['lines'] as $line) {
            if (preg_match('/^1\/(.+)$/u', $line, $m)) {
                $counterparty = trim($m[1]);
                break;
            }
        }
        if ($counterparty === null) {
            foreach ($current['lines'] as $i => $line) {
                if ($i === 0) {
                    continue;
                }
                if (preg_match('/^\d{4,}/', $line) || preg_match('/^[A-Z]{2}\d{2}/', $line)) {
                    continue;
                }
                if (preg_match('/EUR|PLN|USD|PSD|CEN|SFX|TWG|SEPA|\d+\.\d{4}/', $line)) {
                    continue;
                }
                if (preg_match('/^[A-ZŁĄĆĘŃÓŚŹŻ][A-Za-zŁąęćńóśźżĄĘĆŃÓŚŹŻ .\'-]{2,}$/u', $line)
                    || preg_match('/^[A-Z0-9 .\/-]{3,}$/u', $line)) {
                    $counterparty = trim($line);
                    break;
                }
            }
        }

        $information = trim($block);
        $fingerprint = hash('sha256', implode('|', [
            'bnp-pdf',
            $accountId,
            $valueDate,
            $entryDate,
            $debitCredit,
            $amount,
            $nature,
            (string) $seq,
        ]));

        return [
            'value_date' => $valueDate,
            'entry_date' => $entryDate,
            'debit_credit' => $debitCredit,
            'amount' => $amount,
            'currency' => $currency,
            'funds_code' => null,
            'transaction_type' => mb_substr($nature, 0, 64),
            'customer_reference' => null,
            'bank_reference' => null,
            'supplementary_details' => null,
            'information' => $information !== '' ? $information : $nature,
            'counterparty_name' => $counterparty,
            'counterparty_iban' => $this->findIban($block),
            'counterparty_account' => null,
            'counterparty_bic' => null,
            'fingerprint' => $fingerprint,
            'raw_61' => mb_substr($current['entry'].' '.$current['value'].' '.$nature.' '.$current['amount'], 0, 512),
            'raw_86' => mb_substr($block, 0, 2000),
        ];
    }

    private function findIban(string $block): ?string
    {
        if (preg_match('/\b([A-Z]{2}\d{2}[A-Z0-9 ]{10,34})\b/u', strtoupper(preg_replace('/\s+/', '', $block) ?? ''), $m)) {
            return BankAccount::normalizeAccountId($m[1]);
        }
        if (preg_match('/\b([A-Z]{2}\d{2}(?:\s?[A-Z0-9]){10,30})\b/u', $block, $m)) {
            return BankAccount::normalizeAccountId($m[1]);
        }

        return null;
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace("\u{00A0}", ' ', $text);

        return trim($text);
    }

    private function dmy(string $raw): ?string
    {
        if (! preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $raw, $m)) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat(
                'Y-m-d',
                sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1])
            )->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
