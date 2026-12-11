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
    public function __construct(
        private readonly CreditAgricoleDetailParser $caDetails = new CreditAgricoleDetailParser,
    ) {}

    /**
     * @return array{
     *     scanned: int,
     *     updated: int,
     *     dry_run: bool,
     *     by_rule: array<string, int>,
     *     change_ids: list<int>,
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
        ?array $onlyIds = null,
    ): array {
        $stats = [
            'scanned' => 0,
            'updated' => 0,
            'dry_run' => $dryRun,
            'by_rule' => [],
            'change_ids' => [],
            'samples' => [],
        ];

        $onlyIds = $onlyIds === null
            ? null
            : array_values(array_unique(array_map('intval', $onlyIds)));

        $query = $this->query($from, $to, $onlyIds);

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

            $stats['change_ids'][] = (int) $tx->id;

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
            'counterparty_bic',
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
        $bic = trim((string) ($tx->counterparty_bic ?? ''));
        $bankRef = trim((string) ($tx->bank_reference ?? ''));
        $custRef = trim((string) ($tx->customer_reference ?? ''));
        $debitCredit = trim((string) ($tx->debit_credit ?? ''));

        $set = function (string $key, mixed $value, string $rule) use (&$attrs, &$rules, &$title, &$info, &$type, &$cp, &$iban, &$account, &$bic, &$bankRef, &$custRef): void {
            $current = match ($key) {
                'title' => $title,
                'information' => $info,
                'transaction_type' => $type,
                'counterparty_name' => $cp,
                'counterparty_iban' => $iban,
                'counterparty_account' => $account,
                'counterparty_bic' => $bic,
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
                'counterparty_bic' => $bic = (string) ($new ?? ''),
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

        // 2) Blob CA / CA24 w title lub information → ten sam parser co import PDF.
        $caSource = null;
        $caBlob = null;
        foreach (['title' => $title, 'information' => $info] as $src => $blob) {
            if ($blob !== '' && $this->caDetails->looksLikePackedBlob($blob)) {
                $caSource = $src;
                $caBlob = $blob;
                break;
            }
        }
        // raw_86 bywa pełniejszym źródłem niż okrojone information.
        $raw86 = trim((string) ($tx->raw_86 ?? ''));
        if ($caBlob === null && $raw86 !== '' && $this->caDetails->looksLikePackedBlob($raw86)) {
            $caSource = 'raw_86';
            $caBlob = $raw86;
        }
        if ($caBlob !== null) {
            $headline = $type !== '' && ! $this->caDetails->looksLikePackedBlob($type) ? $type : null;
            $parsed = $this->caDetails->parse($caBlob, $headline, $debitCredit !== '' ? $debitCredit : null);
            if ($parsed['matched']) {
                if ($parsed['counterparty_name'] !== null && ($cp === '' || $this->caDetails->looksLikePackedBlob($cp))) {
                    $set('counterparty_name', $parsed['counterparty_name'], 'split_ca_counterparty');
                }
                if ($parsed['counterparty_iban'] !== null && $iban === '') {
                    $set('counterparty_iban', $parsed['counterparty_iban'], 'split_ca_iban');
                }
                if ($parsed['counterparty_account'] !== null && $account === '') {
                    $set('counterparty_account', $parsed['counterparty_account'], 'split_ca_account');
                }
                if ($parsed['counterparty_bic'] !== null && $bic === '') {
                    $set('counterparty_bic', $parsed['counterparty_bic'], 'split_ca_bic');
                }
                if ($parsed['bank_reference'] !== null && $bankRef === '') {
                    $set('bank_reference', $parsed['bank_reference'], 'split_ca_bank_ref');
                }
                if ($parsed['payment_title'] !== null) {
                    if ($custRef === '') {
                        $set('customer_reference', $parsed['customer_reference'], 'split_ca_payment_title');
                    }
                    if ($caSource === 'title' || $title === '' || $this->caDetails->looksLikePackedBlob($title)) {
                        $set('title', mb_substr($parsed['payment_title'], 0, 255), 'split_ca_title');
                    }
                }
                if ($parsed['transaction_type'] !== null && ($type === '' || $this->caDetails->looksLikePackedBlob($type))) {
                    $set('transaction_type', $parsed['transaction_type'], 'split_ca_type');
                }
                if ($parsed['information'] !== null
                    && ($caSource !== 'information' || $this->caDetails->looksLikePackedBlob($info) || $info !== $parsed['information'])
                ) {
                    // Nadpisz opis gdy był blobem / zawierał CA24 metadata.
                    if ($this->caDetails->looksLikePackedBlob($info)
                        || str_contains($info, 'Usługa reprezentatywna')
                        || str_contains($info, 'Nazwa kanału')
                        || $info === ''
                        || $caSource === 'raw_86'
                    ) {
                        $set('information', $parsed['information'], 'split_ca_information');
                    }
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
                if (BankAccount::isValidIban($id)) {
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

                return BankAccount::isValidIban($pl) ? $pl : null;
            }
        }

        return null;
    }

    /**
     * @param  list<int>|null  $onlyIds
     */
    private function query(?CarbonInterface $from, ?CarbonInterface $to, ?array $onlyIds = null): Builder
    {
        return BankTransaction::query()
            ->when($from !== null, fn (Builder $q) => $q->whereDate('value_date', '>=', $from->toDateString()))
            ->when($to !== null, fn (Builder $q) => $q->whereDate('value_date', '<=', $to->toDateString()))
            ->when($onlyIds !== null, fn (Builder $q) => $q->whereIn('id', $onlyIds))
            ->orderBy('id');
    }
}
