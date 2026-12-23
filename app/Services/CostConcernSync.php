<?php

namespace App\Services;

use App\Models\CostEntry;
use App\Models\CostEntryConcern;
use App\Support\CostTaxonomy;
use Illuminate\Database\Eloquent\Model;

/**
 * Utrzymuje M:N „Dotyczy” na pozycji rejestru.
 * Pierwszy element listy zostaje też w legacy concernable_*.
 */
class CostConcernSync
{
    /**
     * @param  list<array{0: string, 1: int}>  $concerns
     */
    public function sync(CostEntry $entry, array $concerns): void
    {
        $normalized = $this->normalize($concerns);

        $entry->concerns()->delete();

        foreach ($normalized as [$type, $id]) {
            CostEntryConcern::query()->create([
                'cost_entry_id' => $entry->id,
                'concernable_type' => $type,
                'concernable_id' => $id,
            ]);
        }

        $primary = $normalized[0] ?? [null, null];
        if ($entry->concernable_type !== $primary[0] || (int) $entry->concernable_id !== (int) $primary[1]) {
            $entry->forceFill([
                'concernable_type' => $primary[0],
                'concernable_id' => $primary[1],
            ])->saveQuietly();
        }
    }

    public function syncFromSource(CostEntry $entry, ?Model $source): void
    {
        if ($entry->classification_manual) {
            $this->seedFromPrimary($entry);

            return;
        }

        if ($source) {
            $this->sync($entry, CostTaxonomy::concernsFromSource($source));

            return;
        }

        $this->seedFromPrimary($entry);
    }

    public function toggle(CostEntry $entry, string $type, int $id): void
    {
        $pairs = $this->pairs($entry);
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

        $this->sync($entry, $kept);
    }

    public function clear(CostEntry $entry): void
    {
        $this->sync($entry, []);
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    public function pairs(CostEntry $entry): array
    {
        $rows = $entry->relationLoaded('concerns')
            ? $entry->concerns
            : $entry->concerns()->get();

        $pairs = [];
        foreach ($rows as $row) {
            if ($row->concernable_type && $row->concernable_id) {
                $pairs[] = [(string) $row->concernable_type, (int) $row->concernable_id];
            }
        }

        if ($pairs === [] && $entry->concernable_type && $entry->concernable_id) {
            $pairs[] = [(string) $entry->concernable_type, (int) $entry->concernable_id];
        }

        return $this->normalize($pairs);
    }

    public function seedFromPrimary(CostEntry $entry): void
    {
        if (! $entry->concernable_type || ! $entry->concernable_id) {
            return;
        }

        $exists = $entry->concerns()
            ->where('concernable_type', $entry->concernable_type)
            ->where('concernable_id', $entry->concernable_id)
            ->exists();

        if ($exists) {
            return;
        }

        CostEntryConcern::query()->create([
            'cost_entry_id' => $entry->id,
            'concernable_type' => $entry->concernable_type,
            'concernable_id' => $entry->concernable_id,
        ]);
    }

    /**
     * @param  list<array{0: ?string, 1: ?int}>  $concerns
     * @return list<array{0: string, 1: int}>
     */
    private function normalize(array $concerns): array
    {
        $out = [];
        $seen = [];

        foreach ($concerns as $pair) {
            $type = $pair[0] ?? null;
            $id = isset($pair[1]) ? (int) $pair[1] : 0;
            if (! $type || $id <= 0) {
                continue;
            }
            $key = $type.':'.$id;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = [$type, $id];
        }

        return $out;
    }
}
