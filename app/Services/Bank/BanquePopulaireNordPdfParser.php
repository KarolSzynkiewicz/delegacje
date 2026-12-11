<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Parser tekstu z PDF „relevé de compte” Banque Populaire Nord.
 */
class BanquePopulaireNordPdfParser
{
    /**
     * @return list<array<string, mixed>>
     */
    public function parse(string $text): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '' || (stripos($text, 'BANQUE POPULAIRE') === false && stripos($text, 'relevé de compte') === false)) {
            throw new InvalidArgumentException('Nie rozpoznano PDF Banque Populaire.');
        }

        $accountId = '';
        if (preg_match('/IBAN\s*:\s*(FR[\d\s]+)/i', $text, $im)) {
            $accountId = BankAccount::normalizeAccountId($im[1]);
        } elseif (preg_match('/COMPTE COURANT N[°º]?\s*(\d+)/iu', $text, $cm)) {
            $accountId = $cm[1];
        }
        if ($accountId === '') {
            throw new InvalidArgumentException('Brak IBAN / numeru konta w PDF BPN.');
        }

        $year = (int) date('Y');
        if (preg_match('/au\s+(\d{2})\/(\d{2})\/(\d{4})/u', $text, $ym)) {
            $year = (int) $ym[3];
        }

        $opening = null;
        $openingDate = null;
        if (preg_match('/SOLDE CREDITEUR AU (\d{2})\/(\d{2})\/(\d{4})\s+([\d\s]+,\d{2})/u', $text, $om)) {
            $openingDate = "{$om[3]}-{$om[2]}-{$om[1]}";
            $opening = BankAmount::absolute($om[4]);
            $year = (int) $om[3];
        }

        // Tylko główna lista operacji — bez podsumowań i bez „DETAIL DE VOS …” na końcu.
        $body = $text;
        if (preg_match(
            '/TOTAL DES MOUVEMENTS|DETAIL DE VOS MOUVEMENTS SEPA|DETAIL DE VOS PRELEVEMENTS|DETAIL DE VOS VIREMENTS|CREDITDATE DETAIL|DEBITDATE DETAIL/iu',
            $body,
            $cut,
            PREG_OFFSET_CAPTURE
        )) {
            $body = substr($body, 0, $cut[0][1]);
        }

        $transactions = [];
        // 01/10 Libellé REF dd/mm dd/mm - 0,79 €
        if (! preg_match_all(
            '/(?P<bd>\d{2}\/\d{2})\s+(?P<label>.+?)\s+(?P<ref>\S+)\s+(?P<od>\d{2}\/\d{2})\s+(?P<vd>\d{2}\/\d{2})\s+(?P<amt>[+-]?\s*[\d\s]+,\d{2})\s*€/u',
            $body,
            $matches,
            PREG_SET_ORDER
        )) {
            throw new InvalidArgumentException('Nie znaleziono operacji w PDF Banque Populaire.');
        }

        foreach ($matches as $i => $m) {
            $entryDate = $this->dmy($m['bd'], $year);
            $valueDate = $this->dmy($m['vd'], $year);
            if ($entryDate === null || $valueDate === null) {
                continue;
            }

            $signed = BankAmount::signed($m['amt']);
            $debitCredit = $signed < 0 ? 'D' : 'C';
            $amount = number_format(abs($signed), 2, '.', '');
            $label = trim($m['label']);

            $fingerprint = hash('sha256', implode('|', [
                'bpn-pdf',
                $accountId,
                $valueDate,
                $entryDate,
                $debitCredit,
                $amount,
                $m['ref'],
                $label,
                (string) $i,
            ]));

            $transactions[] = [
                'value_date' => $valueDate,
                'entry_date' => $entryDate,
                'debit_credit' => $debitCredit,
                'amount' => $amount,
                'currency' => 'EUR',
                'funds_code' => null,
                'transaction_type' => null,
                'customer_reference' => mb_substr($m['ref'], 0, 64),
                'bank_reference' => null,
                'supplementary_details' => null,
                'information' => $label,
                'counterparty_name' => $this->guessCounterparty($label),
                'counterparty_iban' => null,
                'counterparty_account' => null,
                'counterparty_bic' => null,
                'fingerprint' => $fingerprint,
                'raw_61' => mb_substr($m[0], 0, 512),
                'raw_86' => $label,
            ];
        }

        if ($transactions === []) {
            throw new InvalidArgumentException('PDF BPN nie zawiera rozpoznawalnych operacji.');
        }

        $dates = array_column($transactions, 'value_date');
        sort($dates);

        return [[
            'transaction_reference' => 'BPN-PDF',
            'account_identification' => $accountId,
            'statement_number' => null,
            'statement_sequence' => 1,
            'opening_balance_date' => $openingDate ?? ($dates[0] ?? null),
            'opening_balance_dc' => $opening !== null ? 'C' : null,
            'opening_balance' => $opening,
            'closing_balance_date' => $dates !== [] ? $dates[array_key_last($dates)] : null,
            'closing_balance_dc' => null,
            'closing_balance' => null,
            'currency' => 'EUR',
            'transactions' => $transactions,
        ]];
    }

    private function guessCounterparty(string $label): ?string
    {
        $label = trim($label);
        if ($label === '' || preg_match('/^(?:FRAIS|CIONS|COTISATION|INT\b)/iu', $label)) {
            return null;
        }
        if (preg_match('/^PRLV(?:EMENT)?\s+(?:SEPA\s+)?(.+)$/iu', $label, $m)) {
            return mb_substr(trim($m[1]), 0, 255);
        }
        if (preg_match('/^VIR\s+RECU\s+(.+)$/iu', $label, $m)) {
            return mb_substr(trim($m[1]), 0, 255);
        }
        if (preg_match('/^CB\s+(.+)$/iu', $label, $m)) {
            return mb_substr(trim($m[1]), 0, 255);
        }

        // Nie kopiuj całego libellé do kontrahenta (to było źródło duplikatów).
        return null;
    }

    private function dmy(string $dm, int $year): ?string
    {
        if (! preg_match('/^(\d{2})\/(\d{2})$/', $dm, $m)) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', sprintf('%04d-%02d-%02d', $year, (int) $m[2], (int) $m[1]))
                ->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
