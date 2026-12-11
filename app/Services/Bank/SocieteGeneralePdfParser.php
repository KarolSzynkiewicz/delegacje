<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Parser tekstu z PDF „RELEVÉ DE COMPTE” Société Générale
 * (po odblokowaniu Ghostscriptem — bankowy PDF jest szyfrowany).
 */
class SocieteGeneralePdfParser
{
    /**
     * @return list<array<string, mixed>>
     */
    public function parse(string $text): array
    {
        $text = $this->normalizeText($text);
        if ($text === '' || (stripos($text, 'Société Générale') === false && stripos($text, 'SOCIETE GENERALE') === false)) {
            throw new InvalidArgumentException('Nie rozpoznano PDF Société Générale.');
        }

        $accountId = $this->extractAccountId($text);
        if ($accountId === '') {
            throw new InvalidArgumentException('Brak numeru rachunku w PDF Société Générale.');
        }

        $periodStart = null;
        $periodEnd = null;
        if (preg_match('/du\s+(\d{2})\/(\d{2})\/(\d{4})\s+au\s+(\d{2})\/(\d{2})\/(\d{4})/iu', $text, $pm)) {
            $periodStart = "{$pm[3]}-{$pm[2]}-{$pm[1]}";
            $periodEnd = "{$pm[6]}-{$pm[5]}-{$pm[4]}";
        }

        $opening = null;
        $openingDate = null;
        if (preg_match('/SOLDE PR[ÉE]C[ÉE]DENT AU\s+(\d{2})\/(\d{2})\/(\d{4})\s+([+-]?[\d.\s]+,\d{2})/iu', $text, $om)) {
            $openingDate = "{$om[3]}-{$om[2]}-{$om[1]}";
            $opening = BankAmount::absolute($om[4]);
        }

        $closing = null;
        $closingDate = null;
        if (preg_match('/NOUVEAU SOLDE AU\s+(\d{2})\/(\d{2})\/(\d{4})\s+([+-]?[\d.\s]+,\d{2})/iu', $text, $cm)) {
            $closingDate = "{$cm[3]}-{$cm[2]}-{$cm[1]}";
            $closing = BankAmount::absolute($cm[4]);
        }

        $statementNumber = null;
        if (preg_match('/envoi n[°º]?\s*(\d+)/iu', $text, $nm)) {
            $statementNumber = $nm[1];
        }

        $body = $text;
        if (preg_match('/RELEV[ÉE] DES OP[ÉE]RATIONS([\s\S]+)/iu', $text, $bm)) {
            $body = $bm[1];
        }
        if (preg_match('/TOTAUX DES MOUVEMENTS|NOUVEAU SOLDE AU/iu', $body, $cut, PREG_OFFSET_CAPTURE)) {
            $body = substr($body, 0, $cut[0][1]);
        }

        // Stopki stron (ADEME + kapitał 290,00) wlatują w kontynuację i kradną kwotę.
        $body = preg_replace('/N°\s*ADEME\s*:[\s\S]{0,1200}?Date Valeur Nature de l\'opération Débit Crédit/iu', "\n", $body) ?? $body;
        $body = preg_replace('/Société Générale[\s\S]{0,400}?Date Valeur Nature de l\'opération Débit Crédit/iu', "\n", $body) ?? $body;
        $body = preg_replace('/S\.A\.\s+au capital[\s\S]{0,200}$/imu', '', $body) ?? $body;
        $body = preg_replace('/suite\s*>>>/iu', "\n", $body) ?? $body;
        $body = preg_replace('/Date Valeur Nature de l\'opération Débit Crédit/u', "\n", $body) ?? $body;

        $lines = preg_split('/\n+/', $body) ?: [];
        $transactions = [];
        $current = null;
        $seq = 0;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/^SOLDE PR/iu', $line)) {
                continue;
            }

            if (preg_match('/^(\d{2}\/\d{2}\/\d{4})\s+(\d{2}\/\d{2}\/\d{4})\s+(.+)$/u', $line, $m)) {
                if ($current !== null) {
                    $tx = $this->finalize($current, $accountId, $seq++);
                    if ($tx !== null) {
                        $transactions[] = $tx;
                    }
                }
                $current = [
                    'entry' => $m[1],
                    'value' => $m[2],
                    'nature' => trim($m[3]),
                    'lines' => [trim($m[3])],
                ];

                continue;
            }

            if ($current === null) {
                continue;
            }

            $current['lines'][] = $line;
        }

        if ($current !== null) {
            $tx = $this->finalize($current, $accountId, $seq);
            if ($tx !== null) {
                $transactions[] = $tx;
            }
        }

        if ($transactions === []) {
            throw new InvalidArgumentException('PDF Société Générale nie zawiera rozpoznawalnych operacji.');
        }

        return [[
            'transaction_reference' => $statementNumber ? 'SG-PDF-'.$statementNumber : 'SG-PDF',
            'account_identification' => $accountId,
            'statement_number' => $statementNumber,
            'statement_sequence' => 1,
            'opening_balance_date' => $openingDate ?? $periodStart,
            'opening_balance_dc' => $opening !== null ? 'C' : null,
            'opening_balance' => $opening,
            'closing_balance_date' => $closingDate ?? $periodEnd,
            'closing_balance_dc' => $closing !== null ? 'C' : null,
            'closing_balance' => $closing,
            'currency' => 'EUR',
            'transactions' => $transactions,
        ]];
    }

    /**
     * @param  array{entry: string, value: string, nature: string, lines: list<string>}  $current
     * @return array<string, mixed>|null
     */
    private function finalize(array $current, string $accountId, int $seq): ?array
    {
        $entryDate = $this->dmy($current['entry']);
        $valueDate = $this->dmy($current['value']);
        if ($entryDate === null || $valueDate === null) {
            return null;
        }

        $block = implode("\n", $current['lines']);
        $amountRaw = $this->extractAmount($block);
        if ($amountRaw === null) {
            return null;
        }

        $nature = $current['nature'];
        $debitCredit = $this->guessDebitCredit($nature, $block);
        $amount = BankAmount::absolute($amountRaw);

        $counterparty = null;
        if (preg_match('/(?:POUR|DE):\s*(.+)/iu', $block, $xm)) {
            $counterparty = trim($xm[1]);
        } elseif (preg_match('/^CARTE\s+\S+\s+\d{2}\/\d{2}\s+(.+?)(?:\s+[\d.\s]+,\d{2})?$/iu', $nature, $xm)) {
            $counterparty = trim($xm[1]);
        }

        $information = trim($block);
        $type = $this->shortNature($nature);
        $fingerprint = hash('sha256', implode('|', [
            'sg-pdf',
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
            'currency' => 'EUR',
            'funds_code' => null,
            'transaction_type' => mb_substr($type, 0, 64),
            'customer_reference' => preg_match('/REF:\s*(.+)/iu', $block, $rm)
                ? mb_substr(trim($rm[1]), 0, 64)
                : null,
            'bank_reference' => null,
            'supplementary_details' => null,
            'information' => $information !== '' ? $information : $nature,
            'counterparty_name' => $counterparty,
            'counterparty_iban' => null,
            'counterparty_account' => null,
            'counterparty_bic' => null,
            'fingerprint' => $fingerprint,
            'raw_61' => mb_substr($current['entry'].' '.$current['value'].' '.$nature, 0, 512),
            'raw_86' => mb_substr($block, 0, 2000),
        ];
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Kwoty rozcięte tabulatorem: "2,\t10" / "2\t,00" / "1.498,9\t7"
        $text = preg_replace('/\t+(?=,)|(?<=,)\t+/u', '', $text) ?? $text;
        $text = preg_replace('/(?<=\d)\t+(?=\d)/u', '', $text) ?? $text;

        return trim($text);
    }

    private function extractAccountId(string $text): string
    {
        if (preg_match('/IBAN\s*:\s*(FR[\d\s]+)/i', $text, $m)) {
            return BankAccount::normalizeAccountId($m[1]);
        }

        // Nagłówek PDF: „n° 30003 00795 00022002996 49” (RIB bez FR+klucza IBAN).
        if (preg_match('/n[°º]?\s*((?:\d{5}\s*){2}\d{11}\s*\d{2})/iu', $text, $m)) {
            $digits = preg_replace('/\D+/', '', $m[1]) ?? '';
            if (strlen($digits) === 23) {
                return BankAccount::frenchIbanFromRib($digits)
                    ?? BankAccount::normalizeAccountId($digits);
            }
            if (strlen($digits) >= 21) {
                return BankAccount::normalizeAccountId($digits);
            }
        }

        return '';
    }

    private function extractAmount(string $block): ?string
    {
        // Odrzuć stopki (kapitał SG „290,00 Eur”) zanim wybierzemy ostatnią kwotę.
        $clean = preg_replace('/^.*\b(capital|ADEME|RCS Paris|Siège Social)\b.*$/imu', '', $block) ?? $block;
        $clean = preg_replace('/^.*\bbd Ha.*$/imu', '', $clean) ?? $clean;

        if (! preg_match_all('/([+-]?\d{1,3}(?:\.\d{3})*,\d{2}|\d+,\d{2})\*?/u', $clean, $mm)) {
            return null;
        }

        return $mm[1][array_key_last($mm[1])] ?? null;
    }

    /**
     * Krótki kod natury bez merchanta i kwoty (zostają w information / counterparty).
     */
    private function shortNature(string $nature): string
    {
        $nature = trim(preg_replace('/\s+[\d.\s]+,\d{2}\*?$/u', '', $nature) ?? $nature);

        if (preg_match('/^CARTE\b/iu', $nature)) {
            return 'CARTE';
        }
        if (preg_match('/^VIR INST RE\b/iu', $nature)) {
            return 'VIR INST RE';
        }
        if (preg_match('/^VIR RECU\b/iu', $nature)) {
            return 'VIR RECU';
        }
        if (preg_match('/VIR INSTANTANE EMIS/iu', $nature)) {
            return 'VIR INSTANTANE EMIS';
        }
        if (preg_match('/VIR EUROPEEN EMIS/iu', $nature)) {
            return 'VIR EUROPEEN EMIS';
        }
        if (preg_match('/^PRELEVEMENT/iu', $nature)) {
            return 'PRELEVEMENT';
        }
        if (preg_match('/^CIONS\b/iu', $nature)) {
            return 'CIONS TENUE DE COMPTE';
        }
        if (preg_match('/^AVANTAGE\b/iu', $nature)) {
            return 'AVANTAGE COMMERCIAL';
        }
        if (preg_match('/^COTISATION\b/iu', $nature)) {
            return 'COTISATION MENSUELLE';
        }
        if (preg_match('/^FRAIS\b/iu', $nature)) {
            return mb_substr($nature, 0, 64);
        }

        return mb_substr($nature, 0, 64);
    }

    private function guessDebitCredit(string $nature, string $block): string
    {
        // Tylko nagłówek — w MOTIF/REF bywa „VIR RECU” przy wychodzącym EMIS.
        unset($block);
        $hay = mb_strtoupper($nature);
        if (str_contains($hay, 'VIR RECU')
            || str_contains($hay, 'VIREMENT RECU')
            || str_contains($hay, 'VIR INST RE') // skrót SG: instant received
            || str_contains($hay, 'AVANTAGE')
            || str_contains($hay, 'REMBOURSEMENT')
            || preg_match('/\bRECU\b/u', $hay)) {
            return 'C';
        }

        return 'D';
    }

    private function dmy(string $raw): ?string
    {
        if (! preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $raw, $m)) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]))
                ->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
