<?php

namespace App\Services;

use App\Enums\PayrollStatus;
use App\Models\AccommodationLease;
use App\Models\Advance;
use App\Models\CostEntry;
use App\Models\FixedCostEntry;
use App\Models\Payroll;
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
 * - Payroll wchodzi dopiero ze statusem „wypłacony”; zaliczka — od razu po zapisie
 *   (to realny przelew do pracownika do zmapowania z wyciągiem).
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

        if ($source instanceof Payroll) {
            return $this->syncPayroll($source);
        }

        if ($source instanceof Advance) {
            return $this->ensureEntry($source);
        }

        if ($source instanceof AccommodationLease) {
            return $this->syncLease($source);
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
            if (in_array($class, [Payroll::class, Advance::class], true)) {
                $query->with('employee');
            }
            if ($class === Payroll::class) {
                $query->where('status', PayrollStatus::PAID);
            }
            if ($class === AccommodationLease::class) {
                $query->with('accommodation')->whereNotNull('monthly_rent');
            }
            if ($class === TransportCost::class) {
                $query->with(['logisticsEvent.participants', 'vehicle', 'transport', 'employee']);
            }
            if ($class === VehicleRepair::class) {
                $query->with(['vehicle', 'project']);
            }

            $query->chunkById(200, function ($rows) use (&$created, $alias) {
                $created[$alias] += $this->syncMissing($rows);
            });
        }

        return $created;
    }

    /**
     * Dopisz brakujące pozycje rejestru z wypłaconych payrolli i zaliczek
     * z wybranego zakresu dat.
     *
     * Payroll wchodzi, gdy jest wypłacony i jego okres nachodzi na zakres.
     * Zaliczka wchodzi, gdy data wypłaty mieści się w zakresie — nie ma statusu,
     * bo sam zapis oznacza przelew.
     *
     * @return array{payroll: int, advance: int} liczba nowo utworzonych pozycji
     */
    public function backfillPaidLabor(CarbonInterface $from, CarbonInterface $to): array
    {
        $fromDate = Carbon::parse($from)->toDateString();
        $toDate = Carbon::parse($to)->toDateString();

        $created = [
            CostEntry::SOURCE_PAYROLL => 0,
            CostEntry::SOURCE_ADVANCE => 0,
        ];

        Payroll::query()
            ->with('employee')
            ->where('status', PayrollStatus::PAID)
            ->where(function ($query) use ($fromDate, $toDate) {
                $query->whereBetween('period_start', [$fromDate, $toDate])
                    ->orWhereBetween('period_end', [$fromDate, $toDate])
                    ->orWhere(function ($query) use ($fromDate, $toDate) {
                        $query->where('period_start', '<=', $fromDate)
                            ->where('period_end', '>=', $toDate);
                    });
            })
            ->chunkById(200, function ($rows) use (&$created) {
                $created[CostEntry::SOURCE_PAYROLL] += $this->syncMissing($rows);
            });

        Advance::query()
            ->with('employee')
            ->whereBetween('date', [$fromDate, $toDate])
            ->chunkById(200, function ($rows) use (&$created) {
                $created[CostEntry::SOURCE_ADVANCE] += $this->syncMissing($rows);
            });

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
                    app(CostConcernSync::class)->seedFromPrimary($entry);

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
                app(CostConcernSync::class)->syncFromSource($entry->fresh(), $source);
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

    private function syncLease(AccommodationLease $lease): ?CostEntry
    {
        if ($lease->monthly_rent === null) {
            $this->deleteFor($lease);

            return null;
        }

        return $this->ensureEntry($lease);
    }

    private function syncPayroll(Payroll $payroll): ?CostEntry
    {
        if ($payroll->status !== PayrollStatus::PAID) {
            $this->deleteFor($payroll);

            return null;
        }

        return $this->ensureEntry($payroll);
    }

    /**
     * @param  iterable<int, Model>  $rows
     */
    private function syncMissing(iterable $rows): int
    {
        $created = 0;

        foreach ($rows as $row) {
            $before = CostEntry::query()
                ->where('source_type', $row->getMorphClass())
                ->where('source_id', $row->getKey())
                ->exists();

            if ($this->syncFor($row) && ! $before) {
                $created++;
            }
        }

        return $created;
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
            app(CostConcernSync::class)->syncFromSource($entry->fresh(), $source);

            return $entry->fresh(['concerns']);
        }

        $date = $this->defaultDate($source) ?? Carbon::today();

        $entry = CostEntry::create([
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

        app(CostConcernSync::class)->syncFromSource($entry, $source);

        return $entry->fresh(['concerns']);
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

        [$mpkType, $mpkId] = CostTaxonomy::mpkFromSource($source);
        $payload['mpk_type'] = $mpkType;
        $payload['mpk_id'] = $mpkId;

        return $payload;
    }

    private function sourceAmount(Model $source): ?float
    {
        if ($source instanceof VehicleRepair) {
            return $source->price === null ? null : (float) $source->price;
        }

        if ($source instanceof Payroll) {
            return $source->total_amount === null ? null : (float) $source->total_amount;
        }

        if ($source instanceof AccommodationLease) {
            return $source->monthly_rent === null ? null : (float) $source->monthly_rent;
        }

        $value = $source->amount ?? null;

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
            $source instanceof Payroll => $this->payrollName($source),
            $source instanceof Advance => $this->advanceName($source),
            $source instanceof AccommodationLease => $this->leaseName($source),
            default => class_basename($source).' #'.$source->getKey(),
        };

        $name = trim((string) $name);

        return $name !== '' ? mb_substr($name, 0, 255) : class_basename($source).' #'.$source->getKey();
    }

    private function payrollName(Payroll $payroll): string
    {
        $payroll->loadMissing('employee');
        $who = $payroll->employee?->full_name ?: ('Pracownik #'.$payroll->employee_id);
        $from = $payroll->period_start?->format('Y-m-d') ?? '?';
        $to = $payroll->period_end?->format('Y-m-d') ?? '?';

        return "Payroll: {$who} ({$from} – {$to})";
    }

    private function advanceName(Advance $advance): string
    {
        $advance->loadMissing('employee');
        $who = $advance->employee?->full_name ?: ('Pracownik #'.$advance->employee_id);
        $when = $advance->date?->format('Y-m-d') ?? '?';

        return "Zaliczka: {$who} ({$when})";
    }

    private function leaseName(AccommodationLease $lease): string
    {
        $lease->loadMissing('accommodation');
        $place = $lease->accommodation?->name ?: ('Mieszkanie #'.$lease->accommodation_id);

        return "Najem: {$place} ({$lease->period_label})";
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
            $source instanceof Payroll => $source->period_end ?? $source->period_start,
            $source instanceof Advance => $source->date,
            $source instanceof AccommodationLease => $source->start_date ?? Carbon::today(),
            default => null,
        };

        return $date ? Carbon::parse($date) : null;
    }
}
