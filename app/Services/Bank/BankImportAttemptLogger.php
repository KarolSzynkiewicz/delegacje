<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use App\Models\BankImportAttempt;
use App\Models\BankStatementImport;
use App\Models\User;
use Carbon\CarbonInterface;
use InvalidArgumentException;

class BankImportAttemptLogger
{
    public function record(
        BankAccount $account,
        int $year,
        int $month,
        string $outcome,
        ?User $user = null,
        ?BankStatementImport $import = null,
        ?CarbonInterface $at = null,
    ): BankImportAttempt {
        if (! in_array($outcome, [
            BankImportAttempt::IMPORTED,
            BankImportAttempt::NO_NEW,
            BankImportAttempt::EMPTY,
        ], true)) {
            throw new InvalidArgumentException('Nieznany wynik próby importu.');
        }

        return BankImportAttempt::query()->create([
            'company_id' => $account->company_id,
            'bank_account_id' => $account->id,
            'period_year' => $year,
            'period_month' => $month,
            'outcome' => $outcome,
            'bank_statement_import_id' => $import?->id,
            'user_id' => $user?->id,
            'attempted_at' => $at ?? now(),
        ]);
    }
}
