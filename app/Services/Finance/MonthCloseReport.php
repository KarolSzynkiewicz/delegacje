<?php

namespace App\Services\Finance;

use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\KsefInvoice;
use App\Models\KsefSyncRun;
use App\Services\Bank\BankStatementMonthCoverage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Domknięcie miesiąca w liczbach: wyciągi i KSeF per spółka oraz mapowanie
 * operacji kosztowych (obciążenia bez „nieistotnych”) z miesiąca value_date.
 */
class MonthCloseReport
{
    public function __construct(
        private readonly BankStatementMonthCoverage $statementCoverage,
    ) {}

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
            ->get(['id', 'name', 'requires_ksef', 'country']);
        $companyIds = $companies->pluck('id');

        $statements = $this->statementCoverage->companyStates($companies, $year, $month);
        $ksef = $this->ksefStates($companies, $year, $month, $from, $to);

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

        $ksefRequired = $ksef->where('state', '!=', 'skip');
        $metrics = [
            'statements' => $this->metric($statements->where('state', 'ok')->count(), $companyCount),
            'ksef' => $this->metric($ksefRequired->where('state', 'ok')->count(), $ksefRequired->count()),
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
     * Spółka ma KSeF, gdy ma faktury z datą wystawienia w miesiącu albo udany
     * import obejmujący ten miesiąc (także pusty). Spółki z requires_ksef=false
     * dostają stan skip i nie wchodzą do metryki.
     *
     * @param  Collection<int, Company>  $companies
     * @return Collection<int, array{state: string, invoices: int}>
     */
    private function ksefStates(Collection $companies, int $year, int $month, string $from, string $to): Collection
    {
        if ($companies->isEmpty()) {
            return collect();
        }

        $companyIds = $companies->pluck('id');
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

        return $companies->mapWithKeys(function (Company $company) use ($invoices, $synced) {
            if (! $company->requiresKsef()) {
                return [$company->id => ['state' => 'skip', 'invoices' => 0]];
            }

            $count = (int) ($invoices[$company->id] ?? 0);

            return [$company->id => [
                'state' => ($count > 0 || $synced->has($company->id)) ? 'ok' : 'gap',
                'invoices' => $count,
            ]];
        });
    }
}
