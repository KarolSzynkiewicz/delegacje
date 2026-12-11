<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Idempotentna normalizacja pól wyciągów (title / kontrahent / typ).
 * Używana z akcji systemowej jako backfill starych importów.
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
     * Snapshot pól do diffu: zmienione + kontekst (opis/typ/…), żeby było widać
     * że np. kontrahent znika, bo treść zostaje w opisie.
     *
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
            'transaction_type',
        ];

        $fields = [];
        foreach ($keys as $key) {
            $old = $this->stringifyPreviewValue($tx->getAttribute($key));
            $changed = array_key_exists($key, $attributes);
            $new = $changed
                ? $this->stringifyPreviewValue($attributes[$key])
                : $old;

            // Puste, niezmienione kontekstowe — pomijamy, żeby nie zaśmiecać.
            if (! $changed && ($old === null || $old === '')) {
                continue;
            }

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

        $infoOne = trim(preg_replace('/\s+/u', ' ', $info) ?? $info);

        // 1) Tytuł ręczny = opis z wyciągu (podgląd seedował opis w title).
        if ($title !== '' && $infoOne !== '') {
            if ($title === $infoOne
                || $title === mb_substr($infoOne, 0, 255)
                || (mb_strlen($title) >= 180 && str_starts_with($infoOne, $title))
            ) {
                $attrs['title'] = null;
                $rules[] = 'clear_title_mirrors_info';
                $title = '';
            }
        }

        // 2) Kontrahent to IBAN/NRB → przenieś do counterparty_iban.
        $cpCompact = strtoupper(preg_replace('/\s+/', '', $cp) ?? '');
        if ($cp !== '' && preg_match('/^(?:PL)?\d{26}$/', $cpCompact)) {
            if ($iban === '') {
                $attrs['counterparty_iban'] = str_starts_with($cpCompact, 'PL')
                    ? $cpCompact
                    : 'PL'.$cpCompact;
                $iban = $attrs['counterparty_iban'];
            }
            $attrs['counterparty_name'] = null;
            $rules[] = 'move_iban_from_counterparty';
            $cp = '';
        } elseif ($cp !== '' && preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $cpCompact) && $iban === '') {
            $attrs['counterparty_iban'] = BankAccount::normalizeAccountId($cpCompact);
            $attrs['counterparty_name'] = null;
            $rules[] = 'move_iban_from_counterparty';
            $cp = '';
            $iban = $attrs['counterparty_iban'];
        }

        // 3) BPN-style: kontrahent = cały opis.
        if ($cp !== '' && $infoOne !== '' && mb_strtoupper($cp) === mb_strtoupper($infoOne)) {
            $attrs['counterparty_name'] = null;
            $rules[] = 'clear_counterparty_equals_info';
            $cp = '';
        }

        // 4) Opłata / prowizja jako „kontrahent”.
        if ($cp !== '' && preg_match(
            '/^(OP[ŁL]ATA|FRAIS|CIONS|COTISATION|INT DEBITEURS|WEWN[ĘE]TRZNE OBCI[ĄA][ŻZ]ENIE)/iu',
            $cp
        )) {
            $attrs['counterparty_name'] = null;
            $rules[] = 'clear_fee_as_counterparty';
            $cp = '';
        }

        // 5) SG CARTE: merchant w typie + kwota → krótki typ + kontrahent.
        if (preg_match('/^CARTE\s+(\S+)\s+(\d{2}\/\d{2})\s+(.+)$/iu', $type, $m)) {
            $merchant = trim(preg_replace('/\s+[\d.\s]+,\d{2}\*?$/u', '', $m[3]) ?? $m[3]);
            if ($type !== 'CARTE') {
                $attrs['transaction_type'] = 'CARTE';
                $rules[] = 'shorten_carte_type';
                $type = 'CARTE';
            }
            if ($cp === '' && $merchant !== '') {
                $attrs['counterparty_name'] = mb_substr($merchant, 0, 255);
                $rules[] = 'counterparty_from_carte_type';
                $cp = $attrs['counterparty_name'];
            }
        } elseif (preg_match('/^(.+?)\s+[\d.\s]+,\d{2}\*?$/u', $type, $m)) {
            // 6) Inne typy z kwotą na końcu linii natury.
            $clean = trim($m[1]);
            if ($clean !== '' && $clean !== $type && mb_strlen($clean) >= 3) {
                $attrs['transaction_type'] = mb_substr($clean, 0, 64);
                $rules[] = 'strip_amount_from_type';
                $type = $attrs['transaction_type'];
            }
        }

        // 7) DE:/POUR: w information przy pustym kontrahencie.
        if ($cp === '' && preg_match('/(?:^|\n)\s*(?:POUR|DE):\s*(.+)$/imu', $info, $xm)) {
            $name = trim($xm[1]);
            if ($name !== '' && ! preg_match('/^\d/', $name)) {
                $attrs['counterparty_name'] = mb_substr($name, 0, 255);
                $rules[] = 'counterparty_from_de_pour';
            }
        }

        return [
            'attributes' => $attrs,
            'rules' => array_values(array_unique($rules)),
        ];
    }

    private function query(?CarbonInterface $from, ?CarbonInterface $to): Builder
    {
        return BankTransaction::query()
            ->when($from !== null, fn (Builder $q) => $q->whereDate('value_date', '>=', $from->toDateString()))
            ->when($to !== null, fn (Builder $q) => $q->whereDate('value_date', '<=', $to->toDateString()))
            ->orderBy('id');
    }
}
