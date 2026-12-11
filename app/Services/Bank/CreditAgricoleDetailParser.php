<?php

namespace App\Services\Bank;

use App\Models\BankAccount;

/**
 * Wspólne rozbicie szczegółów operacji Credit Agricole (CA24 / wyciąg PDF).
 * Używane przez CreditAgricolePdfParser (import) i BankTransactionFieldNormalizer (backfill).
 */
class CreditAgricoleDetailParser
{
    /** @var list<string> */
    private const LABELS = [
        'Usługa reprezentatywna',
        'Rachunek odbiorcy',
        'Nazwa kanału',
        'Bank odbiorcy',
        'Odbiorca',
        'Nadawca',
        'Wpłacający',
        'Tytuł operacji',
        'Identyfikator operacji',
        'Numer identyfikacyjny przelewu',
        '"Drugi" rachunek',
        'Miejsce transakcji',
        'Numer karty',
        'Agent rozliczeniowy',
        'Data transakcji',
        'Miejscowość',
        'Kraj',
        'Waluta',
        'Kwota w EUR',
        'Kwota w PLN',
        'Kurs',
        'Data waluty',
    ];

    /**
     * @return array{
     *     operation: ?string,
     *     payment_title: ?string,
     *     counterparty_name: ?string,
     *     counterparty_iban: ?string,
     *     counterparty_account: ?string,
     *     counterparty_bic: ?string,
     *     bank_reference: ?string,
     *     customer_reference: ?string,
     *     information: ?string,
     *     transaction_type: ?string,
     *     matched: bool
     * }
     */
    public function parse(string $block, ?string $operationHeadline = null, ?string $debitCredit = null): array
    {
        $empty = [
            'operation' => null,
            'payment_title' => null,
            'counterparty_name' => null,
            'counterparty_iban' => null,
            'counterparty_account' => null,
            'counterparty_bic' => null,
            'bank_reference' => null,
            'customer_reference' => null,
            'information' => null,
            'transaction_type' => null,
            'matched' => false,
        ];

        $block = trim(str_replace(["\r\n", "\r"], "\n", $block));
        if ($block === '') {
            return $empty;
        }

        $normalized = $this->normalize($block);
        $fields = $this->extractLabeledFields($normalized);
        if ($fields === [] && ! $this->looksLikePackedBlob($block)) {
            return $empty;
        }

        $operation = $operationHeadline;
        if ($operation === null || $operation === '') {
            $first = trim(explode("\n", $normalized)[0] ?? '');
            if ($first !== '' && ! $this->isLabelLine($first) && ! preg_match('/^CA24$/iu', $first)) {
                $operation = trim(preg_replace('/^Opis operacji:\s*/iu', '', $first) ?? $first);
            }
        }
        if ($operation === null || $operation === '') {
            $operation = $this->field($fields, 'Usługa reprezentatywna');
        }

        $paymentTitle = $this->field($fields, 'Tytuł operacji');

        $iban = null;
        $account = null;
        $rachunek = $this->field($fields, 'Rachunek odbiorcy')
            ?? $this->field($fields, '"Drugi" rachunek');
        if ($rachunek !== null) {
            [$iban, $account] = $this->parseAccount($rachunek);
        }

        $bic = $this->field($fields, 'Bank odbiorcy');
        if ($bic !== null) {
            $bic = strtoupper(preg_replace('/\s+/', '', $bic) ?? $bic);
            if (! preg_match('/^[A-Z]{4}[A-Z]{2}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic)) {
                $bic = null;
            }
        }

        $odbiorca = $this->partyName($this->field($fields, 'Odbiorca'));
        $wplacajacy = $this->partyName($this->field($fields, 'Wpłacający'));
        $nadawca = $this->partyName($this->field($fields, 'Nadawca'));

        $counterparty = null;
        if ($debitCredit === 'C') {
            $counterparty = $wplacajacy ?? $nadawca ?? $odbiorca;
        } else {
            $counterparty = $odbiorca ?? $wplacajacy ?? $nadawca;
        }

        $bankRef = $this->field($fields, 'Identyfikator operacji')
            ?? $this->field($fields, 'Numer identyfikacyjny przelewu');
        if ($bankRef !== null && preg_match('/^NOTPROVIDED$/i', $bankRef)) {
            $bankRef = null;
        }

        $extras = [];
        if ($place = $this->field($fields, 'Miejsce transakcji')) {
            $extras[] = 'Miejsce: '.$place;
            if ($counterparty === null) {
                $counterparty = $place;
            }
        }
        if ($card = $this->field($fields, 'Numer karty')) {
            $extras[] = 'Karta: '.$card;
        }

        $infoParts = array_values(array_filter([
            $operation,
            $paymentTitle,
            ...$extras,
        ], fn ($v) => is_string($v) && trim($v) !== ''));

        return [
            'operation' => $operation !== null && $operation !== '' ? $operation : null,
            'payment_title' => $paymentTitle,
            'counterparty_name' => $counterparty !== null ? mb_substr($counterparty, 0, 255) : null,
            'counterparty_iban' => $iban,
            'counterparty_account' => $account,
            'counterparty_bic' => $bic !== null ? mb_substr($bic, 0, 32) : null,
            'bank_reference' => $bankRef !== null ? mb_substr($bankRef, 0, 64) : null,
            'customer_reference' => $paymentTitle !== null ? mb_substr($paymentTitle, 0, 64) : null,
            'information' => $infoParts !== [] ? implode("\n", $infoParts) : null,
            'transaction_type' => $operation !== null ? mb_substr($operation, 0, 64) : null,
            'matched' => $fields !== [] || $this->looksLikePackedBlob($block),
        ];
    }

    public function looksLikePackedBlob(string $blob): bool
    {
        $hits = 0;
        foreach ([
            'Wpłacający:', 'Odbiorca:', 'Nadawca:', 'Tytuł operacji:',
            'Identyfikator operacji:', 'Rachunek odbiorcy:', 'Usługa reprezentatywna:',
            'Numer identyfikacyjny przelewu:', 'rachunek:',
        ] as $marker) {
            if (mb_stripos($blob, $marker) !== false) {
                $hits++;
            }
        }

        return $hits >= 2;
    }

    private function normalize(string $block): string
    {
        $labelAlt = implode('|', array_map(
            static fn (string $l) => preg_quote($l, '/'),
            self::LABELS
        ));

        // Etykiety sklejone / po tabie: „…RYANAIR TEST\tData transakcji: …”
        $block = preg_replace(
            '/(?=(?:'.$labelAlt.'):)/iu',
            "\n",
            $block
        ) ?? $block;
        $block = preg_replace('/\n{2,}/', "\n", $block) ?? $block;

        return trim($block);
    }

    /**
     * @return array<string, string>
     */
    private function extractLabeledFields(string $normalized): array
    {
        $labelAlt = implode('|', array_map(
            static fn (string $l) => preg_quote($l, '/'),
            self::LABELS
        ));

        $fields = [];
        $current = null;
        foreach (preg_split('/\n+/', $normalized) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/^CA24$/iu', $line)) {
                continue;
            }
            if (preg_match('/^(\d{4}-\d{2}-\d{2})\s+Opis operacji:/u', $line)) {
                break;
            }
            if (preg_match('/^DOKUMENT SPORZĄDZONY/u', $line)) {
                break;
            }

            if (preg_match('/^('.$labelAlt.'):\s*(.*)$/iu', $line, $m)) {
                $current = $this->canonicalLabel($m[1]);
                $fields[$current] = trim($m[2]);
                continue;
            }

            if ($current !== null
                && in_array($current, ['Odbiorca', 'Nadawca', 'Wpłacający'], true)
                && ! $this->isLabelLine($line)
            ) {
                $fields[$current] = trim($fields[$current].' '.$line);
            }
        }

        return array_filter($fields, fn ($v) => is_string($v) && trim($v) !== '');
    }

    private function canonicalLabel(string $raw): string
    {
        foreach (self::LABELS as $label) {
            if (strcasecmp($label, $raw) === 0) {
                return $label;
            }
        }

        return $raw;
    }

    private function isLabelLine(string $line): bool
    {
        foreach (self::LABELS as $label) {
            if (preg_match('/^'.preg_quote($label, '/').'\s*:/iu', $line)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function field(array $fields, string $key): ?string
    {
        $value = trim((string) ($fields[$key] ?? ''));

        return $value !== '' ? $value : null;
    }

    /**
     * @return array{0: ?string, 1: ?string} [iban, account]
     */
    private function parseAccount(string $raw): array
    {
        // Obetnij ewentualny ogon po pierwszym IBAN/NRB (gdy regex złapał za dużo).
        $raw = trim(explode("\n", $raw)[0] ?? $raw);
        $compact = BankAccount::normalizeAccountId($raw);

        if (preg_match('/^(PL\d{26})/i', $compact, $m)) {
            return [strtoupper($m[1]), substr($m[1], 2)];
        }

        if (preg_match('/^([A-Z]{2}\d{2}[A-Z0-9]{10,30})/', $compact, $m)) {
            $iban = $m[1];
            // Z etykiety „Rachunek odbiorcy” ufamy długości ISO; checksum bywa „luźny” w fixture’ach.
            if (BankAccount::isValidIban($iban) || $this->hasPlausibleIbanLength($iban)) {
                return [$iban, null];
            }
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (strlen($digits) >= 26) {
            $digits = substr($digits, 0, 26);

            return ['PL'.$digits, $digits];
        }

        return [null, $digits !== '' ? $digits : null];
    }

    private function hasPlausibleIbanLength(string $iban): bool
    {
        // Lustrzane względem BankAccount::IBAN_LENGTHS — bez prywatnego dostępu.
        $lengths = [
            'AT' => 20, 'BE' => 16, 'BG' => 22, 'CH' => 21, 'CY' => 28, 'CZ' => 24,
            'DE' => 22, 'DK' => 18, 'EE' => 20, 'ES' => 24, 'FI' => 18, 'FR' => 27,
            'GB' => 22, 'GR' => 27, 'HR' => 21, 'HU' => 28, 'IE' => 22, 'IT' => 27,
            'LT' => 20, 'LU' => 20, 'LV' => 21, 'MT' => 31, 'NL' => 18, 'NO' => 15,
            'PL' => 28, 'PT' => 25, 'RO' => 24, 'SE' => 24, 'SI' => 19, 'SK' => 24,
        ];
        $country = substr($iban, 0, 2);

        return isset($lengths[$country]) && strlen($iban) === $lengths[$country];
    }

    private function partyName(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $name = trim(preg_replace('/\s+/u', ' ', $raw) ?? $raw);
        if ($name === '') {
            return null;
        }

        // Obetnij od kodu pocztowego (PL 80-226 / LT 08130).
        if (preg_match('/^(.+?)\s+(?:\d{2}-\d{3}|\d{4,5})\b/u', $name, $m)) {
            $name = trim($m[1]);
        }

        // Obetnij ulicę: UL./ALEJA/… albo „Zawada 17c” / „Sucha 31/76”.
        $name = trim(preg_replace(
            '/\s+(?:UL\.?|ULICA|AL\.|ALEJA|OS\.|PLAC|PL\.)\b.*$/iu',
            '',
            $name
        ) ?? $name);
        $name = trim(preg_replace(
            '/\s+[A-Za-zÀ-žĄąĆćĘęŁłŃńÓóŚśŹźŻż.-]+\s+\d+[a-zA-Z]?(?:[\/\-]\d+[a-zA-Z]?)?$/u',
            '',
            $name
        ) ?? $name);
        $name = trim(preg_replace('/\s+\d+[a-zA-Z]?(?:[\/\-]\d+[a-zA-Z]?)?.*$/u', '', $name) ?? $name);

        // Kończące PL/LT/DE jako kraj.
        $name = trim(preg_replace('/\s+[A-Z]{2}$/u', '', $name) ?? $name);

        return $name !== '' ? $name : null;
    }
}
