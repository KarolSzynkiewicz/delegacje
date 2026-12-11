<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Idempotentna normalizacja pól wyciągów — głównie enrich/split (CA blob, CARTE, IBAN),
 * ostrożne czyszczenie tylko dla oczywistych śmieci (tytuł=opis, opłata jako kontrahent).
 */
class BankTransactionFieldNormalizer
{
    /**
     * @return array{
     *     scanned: int,
     *     updated: int,
     *     dry_run: bool,
     *     by_rule: array<string, int>,
     *     samples: list<array{
     *         id: int,
     *         value_date: string,
     *         amount: string,
     *         currency: string,
     *         debit_credit: string,
     *         rules: list<string>,
     *         before: array<string, mixed>,
     *         after: array<string, mixed>,
     *         fields: list<array{key: string, old: ?string, new: ?string, changed: bool}>
     *     }>
     * }
     */
    public function run(
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        bool $dryRun = false,
        int $sampleLimit = 8,
    ): array {
        $stats = [
            'scanned' => 0,
            'updated' => 0,
            'dry_run' => $dryRun,
            'by_rule' => [],
            'samples' => [],
        ];

        $query = $this->query($from, $to);

        foreach ($query->cursor() as $tx) {
            /** @var BankTransaction $tx */
            $stats['scanned']++;
            $proposal = $this->changesFor($tx);
            if ($proposal['attributes'] === []) {
                continue;
            }

            foreach ($proposal['rules'] as $rule) {
                $stats['by_rule'][$rule] = ($stats['by_rule'][$rule] ?? 0) + 1;
            }

            if (count($stats['samples']) < $sampleLimit) {
                $before = [];
                $after = [];
                foreach ($proposal['attributes'] as $key => $value) {
                    $before[$key] = $tx->getAttribute($key);
                    $after[$key] = $value;
                }
                $stats['samples'][] = [
                    'id' => (int) $tx->id,
                    'value_date' => optional($tx->value_date)->toDateString()
                        ?? (string) $tx->getRawOriginal('value_date'),
                    'amount' => (string) $tx->amount,
                    'currency' => (string) ($tx->currency ?? ''),
                    'debit_credit' => (string) ($tx->debit_credit ?? ''),
                    'rules' => $proposal['rules'],
                    'before' => $before,
                    'after' => $after,
                    'fields' => $this->previewFields($tx, $proposal['attributes']),
                ];
            }

            if (! $dryRun) {
                $tx->fill($proposal['attributes']);
                $tx->save();
            }
            $stats['updated']++;
        }

        ksort($stats['by_rule']);

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<array{key: string, old: ?string, new: ?string, changed: bool}>
     */
    private function previewFields(BankTransaction $tx, array $attributes): array
    {
        $keys = [
            'title',
            'information',
            'counterparty_name',
            'counterparty_iban',
            'counterparty_account',
            'transaction_type',
            'customer_reference',
            'bank_reference',
        ];

        $fields = [];
        foreach ($keys as $key) {
            $old = $this->stringifyPreviewValue($tx->getAttribute($key));
            $changed = array_key_exists($key, $attributes);
            $new = $changed
                ? $this->stringifyPreviewValue($attributes[$key])
                : $old;

            if (! $changed && ($old === null || $old === '')) {
                continue;
            }

            // Przy enrichu pokaż też puste→wartość; przy samym kontekście pomijaj puste.
            $fields[] = [
                'key' => $key,
                'old' => $old,
                'new' => $new,
                'changed' => $changed,
            ];
        }

        return $fields;
    }

    private function stringifyPreviewValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * @return array{attributes: array<string, mixed>, rules: list<string>}
     */
    public function changesFor(BankTransaction $tx): array
    {
        $attrs = [];
        $rules = [];

        $title = trim((string) ($tx->title ?? ''));
        $info = trim((string) ($tx->information ?? ''));
        $type = trim((string) ($tx->transaction_type ?? ''));
        $cp = trim((string) ($tx->counterparty_name ?? ''));
        $iban = trim((string) ($tx->counterparty_iban ?? ''));
        $account = trim((string) ($tx->counterparty_account ?? ''));
        $bankRef = trim((string) ($tx->bank_reference ?? ''));
        $custRef = trim((string) ($tx->customer_reference ?? ''));

        $set = function (string $key, mixed $value, string $rule) use (&$attrs, &$rules, &$title, &$info, &$type, &$cp, &$iban, &$account, &$bankRef, &$custRef): void {
            $current = match ($key) {
                'title' => $title,
                'information' => $info,
                'transaction_type' => $type,
                'counterparty_name' => $cp,
                'counterparty_iban' => $iban,
                'counterparty_account' => $account,
                'bank_reference' => $bankRef,
                'customer_reference' => $custRef,
                default => null,
            };

            $new = is_string($value) ? trim($value) : $value;
            if ($new === '') {
                $new = null;
            }
            $curNorm = is_string($current) ? trim($current) : $current;
            if ($curNorm === '') {
                $curNorm = null;
            }
            if ($curNorm === $new) {
                return;
            }

            $attrs[$key] = $new;
            $rules[] = $rule;

            match ($key) {
                'title' => $title = (string) ($new ?? ''),
                'information' => $info = (string) ($new ?? ''),
                'transaction_type' => $type = (string) ($new ?? ''),
                'counterparty_name' => $cp = (string) ($new ?? ''),
                'counterparty_iban' => $iban = (string) ($new ?? ''),
                'counterparty_account' => $account = (string) ($new ?? ''),
                'bank_reference' => $bankRef = (string) ($new ?? ''),
                'customer_reference' => $custRef = (string) ($new ?? ''),
                default => null,
            };
        };

        // 1) Tytuł ręczny = opis (stary seed preview).
        $infoOne = $this->oneLine($info);
        if ($title !== '' && $infoOne !== '') {
            if ($title === $infoOne
                || $title === mb_substr($infoOne, 0, 255)
                || (mb_strlen($title) >= 180 && str_starts_with($infoOne, $title))
            ) {
                $set('title', null, 'clear_title_mirrors_info');
            }
        }

        // 2) Sklejony blob CA w title lub information → rozbij na pola.
        $caSource = null;
        $caBlob = null;
        foreach (['title' => $title, 'information' => $info] as $src => $blob) {
            if ($blob !== '' && $this->looksLikeCaPackedBlob($blob)) {
                $caSource = $src;
                $caBlob = $blob;
                break;
            }
        }
        if ($caBlob !== null) {
            $parsed = $this->parseCaPackedBlob($caBlob);
            if ($parsed !== null) {
                if ($parsed['counterparty_name'] !== null && $cp === '') {
                    $set('counterparty_name', $parsed['counterparty_name'], 'split_ca_counterparty');
                }
                if ($parsed['counterparty_iban'] !== null && $iban === '') {
                    $set('counterparty_iban', $parsed['counterparty_iban'], 'split_ca_iban');
                }
                if ($parsed['counterparty_account'] !== null && $account === '') {
                    $set('counterparty_account', $parsed['counterparty_account'], 'split_ca_account');
                }
                if ($parsed['bank_reference'] !== null && $bankRef === '') {
                    $set('bank_reference', $parsed['bank_reference'], 'split_ca_bank_ref');
                }
                if ($parsed['payment_title'] !== null) {
                    if ($custRef === '') {
                        $set('customer_reference', mb_substr($parsed['payment_title'], 0, 64), 'split_ca_payment_title');
                    }
                    // Ręczny title: jeśli był blobem albo pusty — wstaw krótki tytuł płatności.
                    if ($caSource === 'title' || $title === '' || $this->looksLikeCaPackedBlob($title)) {
                        $set('title', mb_substr($parsed['payment_title'], 0, 255), 'split_ca_title');
                    }
                }
                if ($parsed['operation'] !== null && ($type === '' || $this->looksLikeCaPackedBlob($type))) {
                    $set('transaction_type', mb_substr($parsed['operation'], 0, 64), 'split_ca_type');
                }
                if ($parsed['information'] !== null) {
                    $set('information', $parsed['information'], 'split_ca_information');
                }
            }
        }

        // 3) CARTE w typie albo w opisie → typ + kontrahent + opis bez kwoty.
        $carteHay = null;
        foreach ([$type, ...preg_split('/\n+/', $info) ?: [], $title] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '' && preg_match('/^CARTE\s+\S+\s+\d{2}\/\d{2}\s+.+/iu', $candidate)) {
                $carteHay = $candidate;
                break;
            }
        }

        if ($carteHay !== null && preg_match('/^CARTE\s+(\S+)\s+(\d{2}\/\d{2})\s+(.+)$/iu', $carteHay, $m)) {
            $merchant = trim(preg_replace('/\s+[\d.\s]+,\d{2}\*?$/u', '', $m[3]) ?? $m[3]);
            $card = $m[1];
            $cardDate = $m[2];

            if ($type !== 'CARTE') {
                $set('transaction_type', 'CARTE', 'shorten_carte_type');
            }
            if ($cp === '' && $merchant !== '') {
                $set('counterparty_name', mb_substr($merchant, 0, 255), 'counterparty_from_carte');
            }

            $cleanCarteLine = trim("CARTE {$card} {$cardDate} {$merchant}");
            $newInfo = $this->replaceCarteLine($info !== '' ? $info : $carteHay, $cleanCarteLine);
            if ($newInfo !== null && $newInfo !== $info) {
                $set('information', $newInfo, 'strip_amount_from_carte_info');
            }
            if ($title !== '' && preg_match('/^CARTE\s+\S+\s+\d{2}\/\d{2}\s+/iu', $title)) {
                // Title nie powinien trzymać linii CARTE — czyść albo skróć do merchanta.
                if ($merchant !== '') {
                    $set('title', mb_substr($merchant, 0, 255), 'title_from_carte_merchant');
                } else {
                    $set('title', null, 'clear_carte_title');
                }
            }
        } elseif (preg_match('/^(.+?)\s+[\d.\s]+,\d{2}\*?$/u', $type, $m)) {
            $clean = trim($m[1]);
            if ($clean !== '' && $clean !== $type && mb_strlen($clean) >= 3) {
                $set('transaction_type', mb_substr($clean, 0, 64), 'strip_amount_from_type');
            }
        }

        // 4) Kontrahent = sam IBAN/NRB → przenieś.
        $cpCompact = strtoupper(preg_replace('/\s+/', '', $cp) ?? '');
        if ($cp !== '' && preg_match('/^(?:PL)?\d{26}$/', $cpCompact)) {
            if ($iban === '') {
                $set(
                    'counterparty_iban',
                    str_starts_with($cpCompact, 'PL') ? $cpCompact : 'PL'.$cpCompact,
                    'move_iban_from_counterparty'
                );
            }
            $set('counterparty_name', null, 'move_iban_from_counterparty');
        } elseif ($cp !== '' && preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $cpCompact) && $iban === '') {
            $set('counterparty_iban', BankAccount::normalizeAccountId($cpCompact), 'move_iban_from_counterparty');
            $set('counterparty_name', null, 'move_iban_from_counterparty');
        }

        // 5) IBAN / NRB w opisie przy pustym polu IBAN.
        if ($iban === '') {
            $found = $this->findIbanInText($info."\n".$title);
            if ($found !== null) {
                $set('counterparty_iban', $found, 'iban_from_information');
            }
        }

        // 6) DE:/POUR: → kontrahent.
        if ($cp === '' && preg_match('/(?:^|\n)\s*(?:POUR|DE):\s*(.+)$/imu', $info, $xm)) {
            $name = trim($xm[1]);
            if ($name !== '' && ! preg_match('/^\d/', $name) && ! $this->looksLikeFeeLabel($name)) {
                $set('counterparty_name', mb_substr($name, 0, 255), 'counterparty_from_de_pour');
            }
        }

        // 7) Opłata jako kontrahent — czyść (nie merchantów typu LEROY).
        if ($cp !== '' && $this->looksLikeFeeLabel($cp)) {
            $set('counterparty_name', null, 'clear_fee_as_counterparty');
        }

        return [
            'attributes' => $attrs,
            'rules' => array_values(array_unique($rules)),
        ];
    }

    private function oneLine(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    private function looksLikeFeeLabel(string $value): bool
    {
        return (bool) preg_match(
            '/^(OP[ŁL]ATA|FRAIS|CIONS|COTISATION|INT DEBITEURS|WEWN[ĘE]TRZNE OBCI[ĄA][ŻZ]ENIE|COTIS\b)/iu',
            trim($value)
        );
    }

    private function looksLikeCaPackedBlob(string $blob): bool
    {
        $hits = 0;
        foreach (['Wpłacający:', 'Odbiorca:', 'Tytuł operacji:', 'Identyfikator operacji:', 'rachunek:'] as $marker) {
            if (mb_stripos($blob, $marker) !== false) {
                $hits++;
            }
        }

        return $hits >= 2;
    }

    /**
     * @return array{
     *     operation: ?string,
     *     payment_title: ?string,
     *     counterparty_name: ?string,
     *     counterparty_iban: ?string,
     *     counterparty_account: ?string,
     *     bank_reference: ?string,
     *     information: ?string
     * }|null
     */
    private function parseCaPackedBlob(string $blob): ?array
    {
        $normalized = preg_replace(
            '/(?<=\S)(?=(?:Wpłacający|Odbiorca|Tytuł operacji|Identyfikator operacji|"Drugi"\s*rachunek|Rachunek odbiorcy|Miejsce transakcji|Numer karty):)/iu',
            "\n",
            $blob
        ) ?? $blob;
        $normalized = preg_replace('/\r\n?/', "\n", $normalized) ?? $normalized;

        $operation = null;
        $first = trim(explode("\n", $normalized)[0] ?? '');
        if ($first !== ''
            && ! preg_match('/^(Wpłacający|Odbiorca|Tytuł operacji|Identyfikator|"Drugi"|Rachunek|Miejsce|Numer)/iu', $first)
        ) {
            $operation = preg_replace('/^Opis operacji:\s*/iu', '', $first) ?? $first;
            $operation = trim($operation);
        }

        $counterparty = null;
        if (preg_match('/Wpłacający:\s*(.+)/iu', $normalized, $m)) {
            $counterparty = trim($m[1]);
        } elseif (preg_match('/Odbiorca:\s*(.+)/iu', $normalized, $m)) {
            $counterparty = trim($m[1]);
        }
        if ($counterparty !== null) {
            $counterparty = trim(preg_replace('/\s+/u', ' ', $counterparty) ?? $counterparty);
        }

        $paymentTitle = null;
        if (preg_match('/Tytuł operacji:\s*(.+)/iu', $normalized, $m)) {
            $paymentTitle = trim(preg_replace('/\s+/u', ' ', $m[1]) ?? $m[1]);
        }

        $bankReference = null;
        if (preg_match('/Identyfikator operacji:\s*(\S+)/iu', $normalized, $m)) {
            $bankReference = trim($m[1]);
        }

        $account = null;
        $iban = null;
        if (preg_match('/(?:\"Drugi\"\s*rachunek|Rachunek odbiorcy):\s*([0-9\s]{10,40})/iu', $normalized, $m)) {
            $digits = preg_replace('/\D+/', '', $m[1]) ?? '';
            if (strlen($digits) === 26) {
                $account = $digits;
                $iban = 'PL'.$digits;
            } elseif ($digits !== '') {
                $account = $digits;
            }
        }

        if ($counterparty === null && $paymentTitle === null && $bankReference === null && $account === null) {
            return null;
        }

        $infoParts = array_values(array_filter([
            $operation,
            $paymentTitle,
        ], fn ($v) => is_string($v) && $v !== ''));

        return [
            'operation' => $operation !== '' ? $operation : null,
            'payment_title' => $paymentTitle !== '' ? $paymentTitle : null,
            'counterparty_name' => $counterparty !== '' ? mb_substr((string) $counterparty, 0, 255) : null,
            'counterparty_iban' => $iban,
            'counterparty_account' => $account,
            'bank_reference' => $bankReference !== '' ? mb_substr((string) $bankReference, 0, 64) : null,
            'information' => $infoParts !== [] ? implode("\n", $infoParts) : $paymentTitle,
        ];
    }

    private function replaceCarteLine(string $info, string $cleanCarteLine): ?string
    {
        $lines = preg_split('/\n+/', $info) ?: [$info];
        $changed = false;
        foreach ($lines as $i => $line) {
            if (preg_match('/^CARTE\s+\S+\s+\d{2}\/\d{2}\s+/iu', trim($line))) {
                $lines[$i] = $cleanCarteLine;
                $changed = true;
                break;
            }
        }
        if (! $changed && preg_match('/^CARTE\s+\S+\s+\d{2}\/\d{2}\s+/iu', $this->oneLine($info))) {
            return $cleanCarteLine;
        }

        return $changed ? trim(implode("\n", $lines)) : null;
    }

    /**
     * Długości IBAN wg ISO 13616 (kraje, których używamy / bywamy w wyciągach).
     *
     * @var array<string, int>
     */
    private const IBAN_LENGTHS = [
        'AT' => 20, 'BE' => 16, 'BG' => 22, 'CH' => 21, 'CY' => 28, 'CZ' => 24,
        'DE' => 22, 'DK' => 18, 'EE' => 20, 'ES' => 24, 'FI' => 18, 'FR' => 27,
        'GB' => 22, 'GR' => 27, 'HR' => 21, 'HU' => 28, 'IE' => 22, 'IT' => 27,
        'LT' => 20, 'LU' => 20, 'LV' => 21, 'MT' => 31, 'NL' => 18, 'NO' => 15,
        'PL' => 28, 'PT' => 25, 'RO' => 24, 'SE' => 24, 'SI' => 19, 'SK' => 24,
    ];

    private function findIbanInText(string $text): ?string
    {
        // RUM/ICS/mandate to nie IBAN — wytnij przed skanem (FAŁSZYWE: MA97… z RUM, XX…SEPA, FR75ZZZ…).
        $clean = preg_replace(
            '/\b(?:RUM|ICS|ICS\/|ENDTOEND|E2E|MANDAT(?:E)?|REF)\s*[:\s]\s*[^\s,;]+/iu',
            ' ',
            $text
        ) ?? $text;

        // Tylko spacje w IBAN (nie \n) — inaczej regex pożera następną linię.
        if (preg_match_all('/\b([A-Z]{2}\d{2}(?:[ ]?[A-Z0-9]){10,30})\b/u', strtoupper($clean), $matches)) {
            foreach ($matches[1] as $raw) {
                $id = BankAccount::normalizeAccountId($raw);
                if ($this->isValidIban($id)) {
                    return $id;
                }
            }
        }

        // Goły NRB 26 cyfr → PL… tylko przy etykiecie rachunku (nie z losowego ciągu refów).
        if (preg_match(
            '/(?:rachunek|nrb|iban|"drugi"\s*rachunek)\s*:?\s*([0-9\s]{26,40})/iu',
            $clean,
            $m
        )) {
            $digits = preg_replace('/\D+/', '', $m[1]) ?? '';
            if (strlen($digits) === 26) {
                $pl = 'PL'.$digits;

                return $this->isValidIban($pl) ? $pl : null;
            }
        }

        return null;
    }

    private function isValidIban(string $iban): bool
    {
        $iban = BankAccount::normalizeAccountId($iban);
        if (! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]+$/', $iban)) {
            return false;
        }

        $country = substr($iban, 0, 2);
        $expected = self::IBAN_LENGTHS[$country] ?? null;
        if ($expected === null || strlen($iban) !== $expected) {
            return false;
        }

        // MOD-97 (ISO 13616): przenieś 4 pierwsze znaki na koniec, litery → 10..35.
        $rearranged = substr($iban, 4).substr($iban, 0, 4);
        $expanded = '';
        for ($i = 0, $n = strlen($rearranged); $i < $n; $i++) {
            $ch = $rearranged[$i];
            $expanded .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
        }

        $mod = 0;
        for ($i = 0, $n = strlen($expanded); $i < $n; $i++) {
            $mod = ($mod * 10 + (int) $expanded[$i]) % 97;
        }

        return $mod === 1;
    }

    private function query(?CarbonInterface $from, ?CarbonInterface $to): Builder
    {
        return BankTransaction::query()
            ->when($from !== null, fn (Builder $q) => $q->whereDate('value_date', '>=', $from->toDateString()))
            ->when($to !== null, fn (Builder $q) => $q->whereDate('value_date', '<=', $to->toDateString()))
            ->orderBy('id');
    }
}
