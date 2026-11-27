<?php

namespace App\Console\Commands;

use App\Models\CostEntry;
use App\Services\CostRegistryService;
use Illuminate\Console\Command;

/**
 * Dopisuje do rejestru kosztów brakujące otoczki dla istniejących pozycji
 * źródłowych. Migracja robi to raz; komenda jest na wypadek importów
 * omijających Eloquent (np. SQL) albo ręcznego czyszczenia tabeli.
 */
class BackfillCostRegistryCommand extends Command
{
    protected $signature = 'cost-registry:backfill {--hydrate : Odśwież kwoty/kategorie z źródeł na istniejących pozycjach}';

    protected $description = 'Dopisz brakujące pozycje rejestru; opcjonalnie hydruj kwoty i taksonomię';

    public function handle(CostRegistryService $registry): int
    {
        $created = $registry->backfill();
        $labels = CostEntry::sourceTypeOptions();

        foreach ($created as $alias => $count) {
            $this->line(sprintf('%-16s +%d', $labels[$alias] ?? $alias, $count));
        }

        if ($this->option('hydrate')) {
            $hydrated = $registry->hydrateMoneyAndTaxonomy();
            $this->line("Hydracja kwot/kategorii: {$hydrated} pozycji.");
        }

        $this->info('Rejestr kosztów: '.CostEntry::query()->count().' pozycji.');

        return self::SUCCESS;
    }
}
