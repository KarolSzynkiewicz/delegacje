<?php

namespace App\Services;

use App\Models\BankTransaction;
use App\Models\BankTransactionConcern;
use App\Models\BankTransactionSplit;
use App\Models\CostEntry;

/**
 * M:N tagi „Dotyczy” na przelewie i podpozycji.
 * Pierwszy tag zostaje też w legacy concernable_*.
 */
class BankConcernSync
{
    /**
     * @param  list<array{0: string, 1: int}|array{type: string, id: int}>  $concerns
     */
    public function sync(BankTransaction|BankTransactionSplit $owner, array $concerns): void
    {
        $normalized = $this->normalize($concerns);
        $this->query($owner)->delete();

        foreach ($normalized as [$type, $id]) {
            BankTransactionConcern::query()->create($this->row($owner, $type, $id));
        }

        $primary = $normalized[0] ?? [null, null];
        if ($owner->concernable_type !== $primary[0] || (int) $owner->concernable_id !== (int) $primary[1]) {
            $owner->forceFill([
                'concernable_type' => $primary[0],
                'concernable_id' => $primary[1],
            ])->saveQuietly();
        }

        $owner->unsetRelation('concerns');
        $owner->unsetRelation('concernable');
    }

    public function toggle(BankTransaction|BankTransactionSplit $owner, string $type, int $id): void
    {
        $pairs = $this->pairs($owner);
        $key = $type.':'.$id;
        $kept = [];
        $removed = false;

        foreach ($pairs as $pair) {
            if ($key === $pair[0].':'.$pair[1]) {
                $removed = true;

                continue;
            }
            $kept[] = $pair;
        }

        if (! $removed) {
            $kept[] = [$type, $id];
        }

        $this->sync($owner, $kept);
    }

    public function copyFromCost(BankTransaction|BankTransactionSplit $owner, CostEntry $entry): void
    {
        $pairs = $this->pairsFromCost($entry);
        if ($pairs === []) {
            return;
        }

        $this->sync($owner, $pairs);
    }

    public function copyFromOwner(BankTransaction|BankTransactionSplit $from, BankTransaction|BankTransactionSplit $to): void
    {
        $this->sync($to, $this->pairs($from));
    }

    public function seedFromPrimary(BankTransaction|BankTransactionSplit $owner): void
    {
        if (! $owner->concernable_type || ! $owner->concernable_id) {
            return;
        }

        $exists = $this->query($owner)
            ->where('concernable_type', $owner->concernable_type)
            ->where('concernable_id', $owner->concernable_id)
            ->exists();

        if ($exists) {
            return;
        }

        BankTransactionConcern::query()->create(
            $this->row($owner, (string) $owner->concernable_type, (int) $owner->concernable_id)
        );
        $owner->unsetRelation('concerns');
    }

    public function clear(BankTransaction|BankTransactionSplit $owner): void
    {
        $this->sync($owner, []);
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    public function pairs(BankTransaction|BankTransactionSplit $owner): array
    {
        $rows = $owner->relationLoaded('concerns')
            ? $owner->concerns
            : $this->query($owner)->get();

        $pairs = [];
        foreach ($rows as $row) {
            if ($row->concernable_type && $row->concernable_id) {
                $pairs[] = [(string) $row->concernable_type, (int) $row->concernable_id];
            }
        }

        if ($pairs === [] && $owner->concernable_type && $owner->concernable_id) {
            $pairs[] = [(string) $owner->concernable_type, (int) $owner->concernable_id];
        }

        return $this->normalize($pairs);
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    public function pairsFromCost(CostEntry $entry): array
    {
        $pairs = [];
        $concerns = $entry->relationLoaded('concerns')
            ? $entry->concerns
            : $entry->concerns()->get();

        foreach ($concerns as $concern) {
            if ($concern->concernable_type && $concern->concernable_id) {
                $pairs[] = [(string) $concern->concernable_type, (int) $concern->concernable_id];
            }
        }

        if ($pairs === [] && $entry->concernable_type && $entry->concernable_id) {
            $pairs[] = [(string) $entry->concernable_type, (int) $entry->concernable_id];
        }

        return $this->normalize($pairs);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    private function query(BankTransaction|BankTransactionSplit $owner)
    {
        return $owner->concerns();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(BankTransaction|BankTransactionSplit $owner, string $type, int $id): array
    {
        if ($owner instanceof BankTransactionSplit) {
            return [
                'bank_transaction_id' => $owner->bank_transaction_id,
                'bank_transaction_split_id' => $owner->id,
                'scope_split_id' => $owner->id,
                'concernable_type' => $type,
                'concernable_id' => $id,
            ];
        }

        return [
            'bank_transaction_id' => $owner->id,
            'bank_transaction_split_id' => null,
            'scope_split_id' => 0,
            'concernable_type' => $type,
            'concernable_id' => $id,
        ];
    }

    /**
     * @param  list<array{0?: ?string, 1?: ?int, type?: ?string, id?: ?int}>  $concerns
     * @return list<array{0: string, 1: int}>
     */
    private function normalize(array $concerns): array
    {
        $out = [];
        $seen = [];

        foreach ($concerns as $pair) {
            $type = $pair[0] ?? $pair['type'] ?? null;
            $id = isset($pair[1]) ? (int) $pair[1] : (int) ($pair['id'] ?? 0);
            if (! $type || $id <= 0) {
                continue;
            }
            $key = $type.':'.$id;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = [(string) $type, $id];
        }

        return $out;
    }
}
