<?php

namespace App\Services;

use App\Enums\PayrollStatus;
use App\Models\AccommodationLease;
use App\Models\Advance;
use App\Models\CostEntry;
use App\Models\FixedCostEntry;
use App\Models\Payroll;
use App\Models\TransportCost;
use App\Models\VehicleRepair;
use App\Support\CostTaxonomy;

/**
 * Backfill mapowań: transport, serwis, najem, koszt stały.
 */
class SystemCostRemap
{
    public function run(): int
    {
        $registry = app(CostRegistryService::class);
        $registry->backfill();

        $updated = 0;

        TransportCost::query()->with(['logisticsEvent.participants', 'vehicle', 'transport', 'employee'])->orderBy('id')->each(function (TransportCost $cost) use ($registry, &$updated) {
            $registry->syncFor($cost);
            $updated++;
        });

        VehicleRepair::query()->with(['vehicle', 'project'])->orderBy('id')->each(function (VehicleRepair $repair) use ($registry, &$updated) {
            $registry->syncFor($repair);
            $updated++;
        });

        FixedCostEntry::query()->orderBy('id')->each(function (FixedCostEntry $entry) use ($registry, &$updated) {
            $registry->syncFor($entry);
            $updated++;
        });

        AccommodationLease::query()->with('accommodation')->orderBy('id')->each(function (AccommodationLease $lease) use ($registry, &$updated) {
            $registry->syncFor($lease);
            $updated++;
        });

        Payroll::query()->where('status', PayrollStatus::PAID)->orderBy('id')->each(function (Payroll $payroll) use ($registry, &$updated) {
            $registry->syncFor($payroll);
            $updated++;
        });

        Advance::query()->orderBy('id')->each(function (Advance $advance) use ($registry, &$updated) {
            $registry->syncFor($advance);
            $updated++;
        });

        $this->remapLooseFixedLeaves();
        $this->remapOrphanTransportRows();
        $registry->hydrateMoneyAndTaxonomy();

        return $updated;
    }

    private function remapOrphanTransportRows(): void
    {
        CostEntry::query()
            ->where('source_type', CostEntry::SOURCE_TRANSPORT)
            ->where(function ($query) {
                $query->whereNull('source_id')
                    ->orWhereDoesntHave('source');
            })
            ->where('classification_manual', false)
            ->each(function (CostEntry $entry) {
                $category = in_array($entry->category, ['transport.fuel', 'transport.ticket'], true)
                    ? $entry->category
                    : CostTaxonomy::UNCATEGORIZED;

                $entry->forceFill([
                    'category' => $category,
                    'mpk_type' => CostEntry::MPK_COMPANY,
                    'mpk_id' => null,
                ])->saveQuietly();

                app(CostConcernSync::class)->seedFromPrimary($entry);
            });
    }

    private function remapLooseFixedLeaves(): void
    {
        CostEntry::query()
            ->where('source_type', CostEntry::SOURCE_FIXED)
            ->where('classification_manual', false)
            ->each(function (CostEntry $entry) {
                $source = $entry->source;
                $category = $source instanceof FixedCostEntry
                    ? CostTaxonomy::fromFixedCategory($source->category)
                    : CostTaxonomy::fromFixedCategory(null);

                $entry->forceFill([
                    'category' => $category,
                    'mpk_type' => CostEntry::MPK_COMPANY,
                    'mpk_id' => null,
                ])->saveQuietly();
            });
    }
}
