<?php

namespace App\Services;

use App\Models\CostEntry;
use App\Models\ProjectVariableCost;
use App\Support\CostTaxonomy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Koszt zmienny: MPK = projekt. Z kategorii zostają tylko Materiały.
 * Pozostałe typy i ich dotychczasowe liście schodzą do Niesklasyfikowane.
 */
class ProjectVariableCostRemap
{
    /**
     * @return list<string>
     */
    public static function retiredLeaves(): array
    {
        return [
            'project.equipment',
            'project.subcontractor',
            'project.food',
            'project.tools',
            'project.permits',
            'project.other',
        ];
    }

    public function run(): int
    {
        $updated = 0;

        ProjectVariableCost::query()->orderBy('id')->each(function (ProjectVariableCost $cost) use (&$updated) {
            $sourceCategory = $cost->category === 'material' ? 'material' : null;
            if ($cost->category !== $sourceCategory) {
                $cost->forceFill(['category' => $sourceCategory])->saveQuietly();
            }

            $entry = CostEntry::query()
                ->where('source_type', CostEntry::SOURCE_PROJECT)
                ->where('source_id', $cost->id)
                ->first();

            if (! $entry) {
                app(CostRegistryService::class)->syncFor($cost);
                $entry = CostEntry::query()
                    ->where('source_type', CostEntry::SOURCE_PROJECT)
                    ->where('source_id', $cost->id)
                    ->first();
            }

            if (! $entry) {
                return;
            }

            $entry->forceFill([
                'category' => CostTaxonomy::fromProjectCategory($sourceCategory),
                'concernable_type' => $cost->project_id ? 'project' : null,
                'concernable_id' => $cost->project_id,
                'mpk_type' => $cost->project_id ? CostEntry::MPK_PROJECT : null,
                'mpk_id' => $cost->project_id,
            ])->saveQuietly();

            $updated++;
        });

        $this->retireLooseLeaves();
        $this->fillMpkFromProjectConcern();

        return $updated;
    }

    private function fillMpkFromProjectConcern(): void
    {
        CostEntry::query()
            ->where('source_type', CostEntry::SOURCE_PROJECT)
            ->where('concernable_type', 'project')
            ->whereNotNull('concernable_id')
            ->whereNull('mpk_type')
            ->each(function (CostEntry $entry) {
                $entry->forceFill([
                    'mpk_type' => CostEntry::MPK_PROJECT,
                    'mpk_id' => $entry->concernable_id,
                ])->saveQuietly();
            });
    }

    private function retireLooseLeaves(): void
    {
        $retired = self::retiredLeaves();

        foreach (['cost_entries', 'bank_transactions', 'bank_transaction_splits'] as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'category')) {
                continue;
            }

            DB::table($table)
                ->whereIn('category', $retired)
                ->update(['category' => CostTaxonomy::UNCATEGORIZED]);
        }
    }
}
