<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\KsefSyncRun;
use App\Services\Ksef\KsefInvoiceSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class KsefSyncCommand extends Command
{
    protected $signature = 'ksef:sync
        {company : ID spółki}
        {from : Początek okresu (RRRR-MM-DD)}
        {to : Koniec okresu (RRRR-MM-DD)}
        {--date-type=Issue : Issue (data wystawienia) albo PermanentStorage (data zapisu w KSeF)}';

    protected $description = 'Pobierz z KSeF faktury kosztowe spółki za okres (bez dubli)';

    public function handle(KsefInvoiceSyncService $sync): int
    {
        $company = Company::findOrFail((int) $this->argument('company'));
        $dateType = (string) $this->option('date-type');

        if (! array_key_exists($dateType, KsefSyncRun::dateTypeOptions())) {
            $this->error('Nieznany typ daty: '.$dateType);

            return self::INVALID;
        }

        $run = $sync->syncPeriod(
            $company,
            CarbonImmutable::parse((string) $this->argument('from')),
            CarbonImmutable::parse((string) $this->argument('to')),
            null,
            $dateType,
        );

        $this->line("{$company->name}: znaleziono {$run->found_count}, nowych {$run->created_count}, już w bazie {$run->existing_count}");

        if ($run->status === KsefSyncRun::STATUS_FAILED) {
            $this->error($run->error);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
