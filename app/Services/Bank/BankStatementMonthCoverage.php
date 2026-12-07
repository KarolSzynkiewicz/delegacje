<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use App\Models\BankImportAttempt;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Kompletność wyciągów jak Impek na liście operacji: rachunek jest domknięty,
 * gdy ma operacje w miesiącu albo zapisaną próbę importu. Spółka — dopiero gdy
 * wszystkie aktywne rachunki są domknięte.
 */
class BankStatementMonthCoverage
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function accounts(int $year, int $month, ?int $companyId = null): Collection
    {
        $start = CarbonImmutable::create($year, $month, 1)->startOfMonth();
        $end = $start->endOfMonth();
        $from = $start->toDateString();
        $to = $end->toDateString();
        $period = $start->format('Y-m');
        $isPast = $period < now()->format('Y-m');

        $accounts = BankAccount::query()
            ->where('is_active', true)
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->with('company:id,name')
            ->orderBy('company_id')
            ->orderBy('currency')
            ->orderBy('name')
            ->get();

        if ($accounts->isEmpty()) {
            return collect();
        }

        $ids = $accounts->pluck('id');

        $txCounts = BankTransaction::query()
            ->whereBetween('value_date', [$from, $to])
            ->whereIn('bank_account_id', $ids)
            ->selectRaw('bank_account_id, COUNT(*) as tx_count')
            ->groupBy('bank_account_id')
            ->pluck('tx_count', 'bank_account_id');

        $attempts = BankImportAttempt::query()
            ->with('user:id,name')
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->whereIn('bank_account_id', $ids)
            ->orderByDesc('attempted_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('bank_account_id');

        $imports = BankStatementImport::query()
            ->with('importedBy:id,name')
            ->whereIn('bank_account_id', $ids)
            ->whereIn('id', function ($query) use ($from, $to) {
                $query->select('bank_statement_import_id')
                    ->from('bank_transactions')
                    ->whereBetween('value_date', [$from, $to]);
            })
            ->orderByDesc('imported_at')
            ->orderByDesc('id')
            ->get()
            ->unique('bank_account_id')
            ->keyBy('bank_account_id');

        return $accounts->map(function (BankAccount $account) use ($txCounts, $attempts, $imports, $isPast) {
            $count = (int) ($txCounts[$account->id] ?? 0);
            $rows = $attempts->get($account->id, collect());
            $latest = $rows->first();
            $import = $imports->get($account->id);
            $covered = $count > 0 || $latest !== null;

            return [
                'id' => $account->id,
                'company_id' => $account->company_id,
                'company' => $account->company?->name ?? 'Spółka',
                'label' => $account->shortLabel(),
                'bank' => $account->bankLabel() ?: ($account->name ?: 'Rachunek'),
                'last4' => $account->ibanLast4(),
                'iban' => $account->iban ?: $account->account_identification,
                'currency' => $account->currency,
                'tone' => $covered ? 'ok' : ($isPast ? 'gap' : 'partial'),
                'transactions' => $count,
                'last_import_at' => $import?->imported_at?->format('Y-m-d H:i'),
                'last_import_by' => $import?->importedBy?->name,
                'last_import_file' => $import?->original_filename,
                'latest_outcome' => $latest?->outcome,
                'latest_at' => $latest?->attempted_at?->format('Y-m-d H:i'),
                'latest_by' => $latest?->user?->name,
                'latest_label' => $latest?->outcomeLabel(),
            ];
        })->values();
    }

    /**
     * @param  Collection<int, Company|object{id: int}>  $companies
     * @return Collection<int, array{state: string, covered: int, accounts: int, missing: int}>
     */
    public function companyStates(Collection $companies, int $year, int $month): Collection
    {
        $period = sprintf('%04d-%02d', $year, $month);
        $isPast = $period < now()->format('Y-m');
        $byCompany = $this->accounts($year, $month)->groupBy('company_id');

        return $companies->mapWithKeys(function ($company) use ($byCompany, $isPast) {
            $id = (int) $company->id;
            $accounts = $byCompany->get($id, collect())->values();
            $covered = $accounts->where('tone', 'ok')->count();
            $total = $accounts->count();
            $missing = $total - $covered;

            if ($total === 0) {
                $state = 'none';
            } elseif ($missing === 0) {
                $state = 'ok';
            } elseif ($accounts->contains(fn (array $row) => $row['tone'] === 'gap') || ($isPast && $missing === $total)) {
                $state = 'gap';
            } else {
                $state = 'partial';
            }

            return [$id => [
                'state' => $state,
                'covered' => $covered,
                'accounts' => $total,
                'missing' => $missing,
            ]];
        });
    }
}
