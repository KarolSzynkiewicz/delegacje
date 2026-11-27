<?php

namespace App\Console\Commands;

use App\Models\BankAccount;
use App\Models\Company;
use App\Services\Bank\Mt940Importer;
use Illuminate\Console\Command;

class BankImportMt940Command extends Command
{
    protected $signature = 'bank:import-mt940
        {file : Ścieżka do pliku .sta / .mt940}
        {--company= : ID spółki}
        {--account= : ID konta bankowego (opcjonalnie)}';

    protected $description = 'Importuje wyciąg bankowy MT940 do bank_transactions';

    public function handle(Mt940Importer $importer): int
    {
        $companyId = (int) $this->option('company');
        if ($companyId < 1) {
            $this->error('Podaj --company=ID');

            return self::FAILURE;
        }

        $company = Company::query()->find($companyId);
        if (! $company) {
            $this->error("Nie znaleziono spółki #{$companyId}");

            return self::FAILURE;
        }

        $account = null;
        if ($this->option('account')) {
            $account = BankAccount::query()
                ->where('company_id', $company->id)
                ->find((int) $this->option('account'));
            if (! $account) {
                $this->error('Konto nie istnieje albo nie należy do spółki.');

                return self::FAILURE;
            }
        }

        $path = $this->argument('file');
        if (! str_starts_with($path, '/')) {
            $path = base_path($path);
        }

        try {
            $imports = $importer->importFile($path, $company, null, $account);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($imports as $import) {
            if ($import->getAttribute('skipped_duplicate_file')) {
                $this->warn(sprintf(
                    'Import #%d · konto %s · plik już był zaimportowany (%d operacji) — nic nie dodano',
                    $import->id,
                    $import->bankAccount?->account_identification,
                    $import->transaction_count,
                ));

                continue;
            }

            $this->info(sprintf(
                'Import #%d · konto %s · transakcji %d (nowych %d, dubli %d)',
                $import->id,
                $import->bankAccount?->account_identification,
                $import->transaction_count,
                $import->created_count,
                $import->duplicate_count,
            ));
        }

        return self::SUCCESS;
    }
}
