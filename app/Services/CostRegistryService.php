<?php

namespace App\Services;

use App\Models\CostEntry;
use App\Models\FixedCostEntry;
use App\Models\ProjectVariableCost;
use App\Models\TransportCost;
use App\Models\VehicleRepair;
use App\Support\CostTaxonomy;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Utrzymuje rejestr kosztów ({@see CostEntry}) w zgodzie z tabelami źródłowymi.
 *
 * Faza unifikacji: cost_entries trzyma już kwotę / walutę / datę / kategorię /
 * „dotyczy”. Stare tabele źródłowe nadal istnieją — przy zapisie źródła
 * synchronizujemy pola pieniężne i taksonomię (dual-write). Nazwa rejestru,
 * okres i spółka pozostają własnością osoby prowadzącej rejestr.
 *
 * - Zakończona naprawa tworzy kopię w fixed_cost_entries — do rejestru wchodzi
 *   NAPRAWA, kopia fixed jest pomijana (bez dubli).
 * - Naprawa bez ceny nie jest kosztem.
 */
class CostRegistryService
{
    /**
     * Dopisz brakującą pozycję albo odśwież kwotę/kategorię po zapisie źródła.
     */
    public function syncFor(Model $source): ?CostEntry
    {
        if ($source instanceof VehicleRepair) {
            return $this->syncRepair($source);
        }

        if ($source instanceof FixedCostEntry) {
            return $this->syncFixedCost($source);
        }

        if ($source instanceof ProjectVariableCost || $source instanceof TransportCost) {
            return $this->ensureEntry($source);
        }

        return null;
    }

    public function deleteFor(Model $source): void
    {
        CostEntry::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->get()
            ->each(function (CostEntry $entry) {
                $entry->deleteInvoiceFile();
                $entry->delete();
            });
    }

    /**
     * Dopisz otoczki dla wszystkich istniejących kosztów, które jeszcze ich nie mają.
     *
     * @return array<string, int> alias → liczba utworzonych
     */
    public function backfill(): array
    {
        $created = [];

        foreach (CostEntry::sourceModels() as $alias => $class) {
            $created[$alias] = 0;

            $query = $class::query();
            if ($class === VehicleRepair::class) {
                $query->with('vehicle');
            }

            $query->chunkById(200, function ($rows) use (&$created, $alias) {
                foreach ($rows as $row) {
                    $before = CostEntry::query()
                        ->where('source_type', $row->getMorphClass())
                        ->where('source_id', $row->getKey())
                        ->exists();

                    if ($this->syncFor($row) && ! $before) {
                        $created[$alias]++;
                    }
                }
            });
        }

        return $created;
    }

    /**
     * Uzupełnij amount/currency/date/category/concernable na istniejących pozycjach
     * (migracja unifikacyjna + ponowne uruchomienie z CLI).
     *
     * @return int liczba zaktualizowanych wierszy
     */
    public function hydrateMoneyAndTaxonomy(): int
    {
        $updated = 0;

        CostEntry::query()->with('source')->chunkById(200, function ($entries) use (&$updated) {
            foreach ($entries as $entry) {
                $source = $entry->source;
                if (! $source) {
                    if ($entry->category === null) {
                        $entry->forceFill(['category' => CostTaxonomy::UNCATEGORIZED])->saveQuietly();
                        $updated++;
                    }

                    continue;
                }

                $payload = $this->moneyAndTaxonomyPayload($source, respectManual: (bool) $entry->classification_manual);
                $dirty = false;
                foreach ($payload as $key => $value) {
                    if ($entry->{$key} != $value) {
                        $dirty = true;
                        break;
                    }
                }
                if ($dirty) {
                    $entry->forceFill($payload)->saveQuietly();
                    $updated++;
                }
            }
        });

        return $updated;
    }

    private function syncRepair(VehicleRepair $repair): ?CostEntry
    {
        if ($repair->fixed_cost_entry_id) {
            CostEntry::query()
                ->where('source_type', CostEntry::SOURCE_FIXED)
                ->where('source_id', $repair->fixed_cost_entry_id)
                ->delete();
        }

        if ($repair->price === null) {
            return $this->existing($repair);
        }

        return $this->ensureEntry($repair);
    }

    private function syncFixedCost(FixedCostEntry $entry): ?CostEntry
    {
        if (VehicleRepair::query()->where('fixed_cost_entry_id', $entry->id)->exists()) {
            $this->deleteFor($entry);

            return null;
        }

        return $this->ensureEntry($entry);
    }

    private function existing(Model $source): ?CostEntry
    {
        return CostEntry::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->first();
    }

    private function ensureEntry(Model $source): CostEntry
    {
        $entry = $this->existing($source);
        $money = $this->moneyAndTaxonomyPayload($source, respectManual: (bool) $entry?->classification_manual);

        if ($entry) {
            $entry->forceFill($money)->save();

            return $entry->fresh();
        }

        $date = $this->defaultDate($source) ?? Carbon::today();

        return CostEntry::create([
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'company_id' => null,
            'name' => $this->defaultName($source),
            'period_year' => (int) $date->format('Y'),
            'period_month' => (int) $date->format('n'),
            'financially_irrelevant' => false,
            'comment' => null,
            'classification_manual' => false,
            ...$money,
        ]);
    }

    /**
     * @return array{
     *     amount: ?float,
     *     currency: ?string,
     *     incurred_date: ?string,
     *     category?: string,
     *     concernable_type?: ?string,
     *     concernable_id?: ?int
     * }
     */
    private function moneyAndTaxonomyPayload(Model $source, bool $respectManual = false): array
    {
        $date = $this->defaultDate($source);

        $payload = [
            'amount' => $this->sourceAmount($source),
            'currency' => $this->sourceCurrency($source),
            'incurred_date' => $date?->toDateString(),
        ];

        if (! $respectManual) {
            [$concernType, $concernId] = CostTaxonomy::concernableFromSource($source);
            $payload['category'] = CostTaxonomy::fromSource($source);
            $payload['concernable_type'] = $concernType;
            $payload['concernable_id'] = $concernId;
        }

        return $payload;
    }

    private function sourceAmount(Model $source): ?float
    {
        $value = $source instanceof VehicleRepair ? $source->price : ($source->amount ?? null);

        return $value === null ? null : (float) $value;
    }

    private function sourceCurrency(Model $source): ?string
    {
        $currency = $source->currency ?? null;

        return $currency ? strtoupper((string) $currency) : null;
    }

    public function defaultName(Model $source): string
    {
        $name = match (true) {
            $source instanceof FixedCostEntry => $source->name,
            $source instanceof ProjectVariableCost => $source->name,
            $source instanceof TransportCost => $source->description
                ?: (TransportCost::costTypeLabels()[$source->cost_type] ?? $source->cost_type),
            $source instanceof VehicleRepair => 'Serwis '.($source->vehicle?->registration_number ?? '#'.$source->id),
            default => class_basename($source).' #'.$source->getKey(),
        };

        $name = trim((string) $name);

        return $name !== '' ? mb_substr($name, 0, 255) : class_basename($source).' #'.$source->getKey();
    }

    /**
     * Miesiąc rozliczeniowy na start: data księgowania / poniesienia / kosztu / końca naprawy.
     */
    public function defaultDate(Model $source): ?CarbonInterface
    {
        $date = match (true) {
            $source instanceof FixedCostEntry => $source->accounting_date ?? $source->period_start,
            $source instanceof ProjectVariableCost => $source->incurred_date ?? $source->created_at,
            $source instanceof TransportCost => $source->cost_date,
            $source instanceof VehicleRepair => $source->end_date ?? $source->start_date,
            default => null,
        };

        return $date ? Carbon::parse($date) : null;
    }
}
