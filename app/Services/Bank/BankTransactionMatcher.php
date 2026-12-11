<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use Illuminate\Support\Collection;

/**
 * Dopasowuje operacje z pliku do istniejących po fingerprint albo kluczu biznesowym
 * (data waluty + D/C + kwota) — żeby MT940 i PDF tej samej transakcji nie dublowały się.
 */
class BankTransactionMatcher
{
    public function businessKey(array $tx): string
    {
        $dc = ($tx['debit_credit'] ?? '') === 'C' ? 'C' : 'D';
        $amount = number_format((float) ($tx['amount'] ?? 0), 2, '.', '');

        return ($tx['value_date'] ?? '').'|'.$dc.'|'.$amount;
    }

    public function businessKeyFromModel(BankTransaction $tx): string
    {
        return $this->businessKey([
            'value_date' => $tx->value_date?->format('Y-m-d') ?? (string) $tx->value_date,
            'debit_credit' => $tx->debit_credit,
            'amount' => $tx->amount,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $incoming
     * @return list<array{
     *     tx: array<string, mixed>,
     *     existing: ?BankTransaction,
     *     match_status: 'new'|'same'|'enrich',
     *     enrich_proposal: array<string, string>
     * }>
     */
    public function match(BankAccount $account, array $incoming): array
    {
        if ($incoming === []) {
            return [];
        }

        $dates = array_values(array_filter(array_map(
            static fn (array $tx) => (string) ($tx['value_date'] ?? ''),
            $incoming
        )));
        $existing = $dates === []
            ? collect()
            : BankTransaction::query()
                ->where('bank_account_id', $account->id)
                ->whereBetween('value_date', [min($dates), max($dates)])
                ->get();

        /** @var Collection<string, Collection<int, BankTransaction>> $byFingerprint */
        $byFingerprint = $existing->groupBy('fingerprint');
        /** @var Collection<string, Collection<int, BankTransaction>> $byBusiness */
        $byBusiness = $existing->groupBy(fn (BankTransaction $tx) => $this->businessKeyFromModel($tx));

        $used = [];
        $out = [];

        foreach ($incoming as $tx) {
            $matched = null;

            $fp = (string) ($tx['fingerprint'] ?? '');
            if ($fp !== '') {
                foreach ($byFingerprint->get($fp, collect()) as $candidate) {
                    if (! isset($used[$candidate->id])) {
                        $matched = $candidate;
                        break;
                    }
                }
            }

            if ($matched === null) {
                $key = $this->businessKey($tx);
                $pool = $byBusiness->get($key, collect())->values();
                // Preferuj biedniejszy opis — plik ma szansę go wzbogacić.
                $pool = $pool->sortBy(fn (BankTransaction $c) => $this->richnessScore($c))->values();
                foreach ($pool as $candidate) {
                    if (! isset($used[$candidate->id])) {
                        $matched = $candidate;
                        break;
                    }
                }
            }

            if ($matched === null) {
                $out[] = [
                    'tx' => $tx,
                    'existing' => null,
                    'match_status' => 'new',
                    'enrich_proposal' => [],
                ];

                continue;
            }

            $used[$matched->id] = true;
            $proposal = $this->enrichProposal($tx, $matched);
            $status = $proposal !== [] ? 'enrich' : 'same';

            $out[] = [
                'tx' => $tx,
                'existing' => $matched,
                'match_status' => $status,
                'enrich_proposal' => $proposal,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $incoming
     * @return array<string, string> pole => nowa wartość
     */
    public function enrichProposal(array $incoming, BankTransaction $existing): array
    {
        $proposal = [];

        $incCp = trim((string) ($incoming['counterparty_name'] ?? ''));
        $exCp = trim((string) ($existing->counterparty_name ?? ''));
        if ($incCp !== '' && ($exCp === '' || $this->isGenericLabel($exCp) || mb_strlen($incCp) >= mb_strlen($exCp) + 3)) {
            if ($incCp !== $exCp) {
                $proposal['counterparty_name'] = $incCp;
            }
        }

        $incInfo = trim((string) ($incoming['information'] ?? ''));
        $exInfo = trim((string) ($existing->information ?? ''));
        if ($incInfo !== '' && (
            $exInfo === ''
            || $this->isGenericLabel($exInfo)
            || mb_strlen($incInfo) >= mb_strlen($exInfo) + 8
        )) {
            if ($incInfo !== $exInfo) {
                $proposal['information'] = $incInfo;
            }
        }

        foreach (['counterparty_iban', 'counterparty_account', 'counterparty_bic', 'customer_reference', 'bank_reference'] as $field) {
            $inc = trim((string) ($incoming[$field] ?? ''));
            $ex = trim((string) ($existing->{$field} ?? ''));
            if ($inc !== '' && $ex === '') {
                $proposal[$field] = $inc;
            }
        }

        $incType = trim((string) ($incoming['transaction_type'] ?? ''));
        $exType = trim((string) ($existing->transaction_type ?? ''));
        if ($incType !== '' && ($exType === '' || (mb_strlen($incType) > mb_strlen($exType) && ! $this->isGenericLabel($incType)))) {
            if ($incType !== $exType) {
                $proposal['transaction_type'] = mb_substr($incType, 0, 64);
            }
        }

        $inc86 = trim((string) ($incoming['raw_86'] ?? ''));
        $ex86 = trim((string) ($existing->raw_86 ?? ''));
        if ($inc86 !== '' && mb_strlen($inc86) > mb_strlen($ex86) + 5) {
            $proposal['raw_86'] = mb_substr($inc86, 0, 65000);
        }

        return $proposal;
    }

    /**
     * @param  array<string, string>  $proposal
     */
    public function applyEnrichment(BankTransaction $existing, array $proposal): bool
    {
        if ($proposal === []) {
            return false;
        }

        foreach ($proposal as $field => $value) {
            $existing->{$field} = $value;
        }
        $existing->save();

        return true;
    }

    private function richnessScore(BankTransaction $tx): int
    {
        $score = 0;
        $cp = trim((string) $tx->counterparty_name);
        $info = trim((string) $tx->information);
        if ($cp !== '' && ! $this->isGenericLabel($cp)) {
            $score += min(40, mb_strlen($cp));
        }
        if ($info !== '' && ! $this->isGenericLabel($info)) {
            $score += min(80, mb_strlen($info));
        }
        if (filled($tx->counterparty_iban)) {
            $score += 10;
        }

        return $score;
    }

    private function isGenericLabel(string $value): bool
    {
        $v = mb_strtolower(trim($value));
        if ($v === '' || $v === '—' || $v === '-') {
            return true;
        }

        $generics = [
            'zakup przy użyciu karty',
            'operacja kartą',
            'płatność kartą',
            'przelew',
            'card payment',
            'carte',
            'transakcja',
        ];

        foreach ($generics as $g) {
            if ($v === $g || str_starts_with($v, $g.' ') || str_starts_with($v, $g."\n")) {
                return true;
            }
        }

        return false;
    }
}
