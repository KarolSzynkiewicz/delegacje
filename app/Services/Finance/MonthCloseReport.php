<?php

namespace App\Services\Finance;

use App\Models\BankAccount;
use App\Models\BankImportAttempt;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\KsefInvoice;
use App\Models\KsefSyncRun;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Domknięcie miesiąca w liczbach: wyciągi i KSeF per spółka oraz mapowanie
 * operacji kosztowych (obciążenia bez „nieistotnych”) z miesiąca value_date.
 */
class MonthCloseReport
{
    /**
     * @return array<string, mixed>
     */
    public function forMonth(int $year, int $month, bool $withCompanies = true): array
    {
        $start = CarbonImmutable::create($year, $month, 1)->startOfMonth();
        $end = $start->endOfMonth();
        $from = $start->toDateString();
        $to = $end->toDateString();

        $companies = Company::query()
            ->activeDuring($from, $to)
            ->orderBy('name')
            ->get(['id', 'name']);
        $companyIds = $companies->pluck('id');

        $statements = $this->statementStates($companyIds, $year, $month, $from, $to);
        $ksef = $this->ksefStates($companyIds, $year, $month, $from, $to);

        $total = $this->countByCompany($this->costOperations($from, $to));
        $withDocument = $this->countByCompany($this->costOperations($from, $to)->where(function (Builder $q) {
            $q->where(fn (Builder $own) => $own->whereNotNull('invoice_path')->where('invoice_path', '!=', ''))
                ->orWhereHas('splits', fn (Builder $s) => $s->whereNotNull('invoice_path')->where('invoice_path', '!=', ''))
                ->orWhereHas('activeCostLinks', fn (Builder $l) => $l->whereNotNull('ksef_invoice_id'));
        }));
        $withCategory = $this->countByCompany($this->costOperations($from, $to)->where(function (Builder $q) {
            $q->where(function (Builder $unsplit) {
                $unsplit->whereDoesntHave('splits')
                    ->whereNotNull('category')
                    ->where('category', '!=', '');
            })->orWhere(function (Builder $split) {
                $split->whereHas('splits')
                    ->whereDoesntHave('splits', fn (Builder $s) => $s->whereNull('category')->orWhere('category', ''));
            });
        }));
        $withSystemCost = $this->countByCompany($this->costOperations($from, $to)
            ->whereHas('activeCostLinks', fn (Builder $l) => $l->whereNotNull('cost_entry_id')));

        $skipped = BankTransaction::query()
            ->whereBetween('value_date', [$from, $to])
            ->where('debit_credit', BankTransaction::DEBIT)
            ->where('financially_irrelevant', true)
            ->count();

        $companyCount = $companies->count();
        $operations = (int) $total->sum();

        $metrics = [
            'statements' => $this->metric($statements->where('state', 'ok')->count(), $companyCount),
            'ksef' => $this->metric($ksef->where('state', 'ok')->count(), $companyCount),
            'documents' => $this->metric((int) $withDocument->sum(), $operations),
            'categories' => $this->metric((int) $withCategory->sum(), $operations),
            'system' => $this->metric((int) $withSystemCost->sum(), $operations),
        ];

        $measured = collect($metrics)->filter(fn (array $m) => $m['total'] > 0);
        $readiness = $measured->isEmpty() ? null : (int) round($measured->avg('percent'));

        $report = [
            'year' => $year,
            'month' => $month,
            'period' => $start->format('Y-m'),
            'companies_total' => $companyCount,
            'operations' => $operations,
            'skipped' => $skipped,
            'readiness' => $readiness,
            'metrics' => $metrics,
            'statements_partial' => $statements->where('state', 'partial')->count(),
        ];

        if (! $withCompanies) {
            return $report;
        }

        $report['companies'] = $companies->map(function (Company $company) use ($statements, $ksef, $total, $withDocument, $withCategory, $withSystemCost) {
            $ops = (int) ($total[$company->id] ?? 0);

            return [
                'id' => $company->id,
                'name' => $company->name,
                'statement' => $statements[$company->id],
                'ksef' => $ksef[$company->id],
                'operations' => $ops,
                'documents' => $this->metric((int) ($withDocument[$company->id] ?? 0), $ops),
                'categories' => $this->metric((int) ($withCategory[$company->id] ?? 0), $ops),
                'system' => $this->metric((int) ($withSystemCost[$company->id] ?? 0), $ops),
            ];
        })->values()->all();

        return $report;
    }

    /**
     * @return array{done: int, total: int, percent: int}
     */
    private function metric(int $done, int $total): array
    {
        return [
            'done' => $done,
            'total' => $total,
            'percent' => $total > 0 ? (int) floor($done * 100 / $total) : 0,
        ];
    }

    private function costOperations(string $from, string $to): Builder
    {
        return BankTransaction::query()
            ->whereBetween('value_date', [$from, $to])
            ->where('debit_credit', BankTransaction::DEBIT)
            ->where('financially_irrelevant', false);
    }

    /**
     * @return Collection<int, int>
     */
    private function countByCompany(Builder $query): Collection
    {
        return $query->reorder()
            ->selectRaw('company_id, COUNT(*) as aggregate')
            ->groupBy('company_id')
            ->pluck('aggregate', 'company_id')
            ->map(fn ($count) => (int) $count);
    }

    /**
     * Spółka ma wyciąg, gdy każdy jej aktywny rachunek ma operacje w miesiącu
     * albo zapisaną próbę importu za ten miesiąc.
     *
     * @param  Collection<int, int>  $companyIds
     * @return Collection<int, array{state: string, covered: int, accounts: int}>
     */
    private function statementStates(Collection $companyIds, int $year, int $month, string $from, string $to): Collection
    {
        $accounts = $companyIds->isEmpty()
            ? collect()
            : BankAccount::query()
                ->where('is_active', true)
                ->whereIn('company_id', $companyIds)
                ->get(['id', 'company_id']);
        $accountIds = $accounts->pluck('id');

        $withOperations = $accountIds->isEmpty()
            ? collect()
            : BankTransaction::query()
                ->whereBetween('value_date', [$from, $to])
                ->whereIn('bank_account_id', $accountIds)
                ->distinct()
                ->pluck('bank_account_id');
        $withAttempt = $accountIds->isEmpty()
            ? collect()
            : BankImportAttempt::query()
                ->where('period_year', $year)
                ->where('period_month', $month)
                ->whereIn('bank_account_id', $accountIds)
                ->distinct()
                ->pluck('bank_account_id');
        $covered = $withOperations->merge($withAttempt)->unique()->flip();
        $byCompany = $accounts->groupBy('company_id');

        return $companyIds->mapWithKeys(function (int $id) use ($byCompany, $covered) {
            $rows = $byCompany->get($id, collect());
            $done = $rows->filter(fn (BankAccount $a) => $covered->has($a->id))->count();
            $state = match (true) {
                $rows->isEmpty() => 'none',
                $done === $rows->count() => 'ok',
                $done > 0 => 'partial',
                default => 'gap',
            };

            return [$id => ['state' => $state, 'covered' => $done, 'accounts' => $rows->count()]];
        });
    }

    /**
     * Spółka ma KSeF, gdy ma faktury z datą wystawienia w miesiącu albo udany
     * import obejmujący ten miesiąc (także pusty).
     *
     * @param  Collection<int, int>  $companyIds
     * @return Collection<int, array{state: string, invoices: int}>
     */
    private function ksefStates(Collection $companyIds, int $year, int $month, string $from, string $to): Collection
    {
        if ($companyIds->isEmpty()) {
            return collect();
        }

        $invoices = KsefInvoice::query()
            ->whereIn('company_id', $companyIds)
            ->whereYear('issue_date', $year)
            ->whereMonth('issue_date', $month)
            ->selectRaw('company_id, COUNT(*) as aggregate')
            ->groupBy('company_id')
            ->pluck('aggregate', 'company_id');
        $synced = KsefSyncRun::query()
            ->whereIn('company_id', $companyIds)
            ->where('status', KsefSyncRun::STATUS_SUCCESS)
            ->whereDate('date_from', '<=', $to)
            ->whereDate('date_to', '>=', $from)
            ->distinct()
            ->pluck('company_id')
            ->flip();

        return $companyIds->mapWithKeys(function (int $id) use ($invoices, $synced) {
            $count = (int) ($invoices[$id] ?? 0);

            return [$id => [
                'state' => ($count > 0 || $synced->has($id)) ? 'ok' : 'gap',
                'invoices' => $count,
            ]];
        });
    }
}
