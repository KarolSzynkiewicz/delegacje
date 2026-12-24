<?php

namespace App\Services\Finance;

use App\Models\BankTransaction;
use App\Models\BankTransactionSplit;
use App\Models\CostLink;
use App\Support\CostTaxonomy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * P&L wg klasyfikacji operacji bankowych: kwoty wg kategorii / grupy / MPK / kontrahenta /
 * „Dotyczy” / typu operacji / spółki, jakość danych (ręcznie / odziedziczone / brak),
 * pokrycie dokumentacją (FV / KSeF), statystyki pojedynczych operacji i trend 6-miesięczny.
 *
 * Inny poziom niż MonthCloseReport — tam liczymy "gotowość" (% uzupełnienia pól),
 * tu liczymy realne kwoty z linii P&L (operacja albo jej podpozycje).
 */
class PnlReport
{
    private const TOP_CATEGORIES = 6;

    private const TOP_MPK = 6;

    private const TOP_COUNTERPARTIES = 8;

    private const TOP_CONCERNS = 8;

    private const TOP_OPERATION_TYPES = 6;

    private const TOP_COMPANIES = 8;

    private const TOP_TRANSACTIONS = 8;

    private const TREND_MONTHS = 6;

    /**
     * @return array<string, mixed>
     */
    public function forMonth(int $year, int $month, ?int $companyId = null): array
    {
        $start = CarbonImmutable::create($year, $month, 1)->startOfMonth();
        $end = $start->endOfMonth();
        $from = $start->toDateString();
        $to = $end->toDateString();

        $baseQuery = fn () => BankTransaction::query()
            ->whereBetween('value_date', [$from, $to])
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId));

        $debits = $baseQuery()
            ->where('debit_credit', BankTransaction::DEBIT)
            ->with([
                'company:id,name',
                'concerns.concernable',
                'splits.mpkProject:id,name',
                'splits.concerns.concernable',
                'splits.activeCostLinks' => fn ($q) => $q->where('status', CostLink::STATUS_CONFIRMED)
                    ->with('costEntry:id,name,category,mpk_type,mpk_id'),
                'mpkProject:id,name',
                'activeCostLinks' => fn ($q) => $q->where('status', CostLink::STATUS_CONFIRMED)
                    ->with('costEntry:id,name,category,mpk_type,mpk_id'),
            ])
            ->get();

        $relevant = $debits->where('financially_irrelevant', false)->values();
        $irrelevantCount = $debits->count() - $relevant->count();
        $irrelevantAmount = round((float) $debits->where('financially_irrelevant', true)->sum('amount'), 2);

        // Wiele walut w jednej sumie to błąd — liczymy tylko dla dominującej,
        // resztę pokazujemy osobno (bez przeliczania kursu).
        $byCurrency = $relevant->groupBy('currency')->map(fn (Collection $g) => (float) $g->sum('amount'))->filter();
        $currency = $byCurrency->sortDesc()->keys()->first() ?? 'PLN';
        $otherCurrencies = $byCurrency->except($currency)->filter(fn (float $sum) => abs($sum) > 0.009);

        $inCurrency = $relevant->where('currency', $currency)->values();

        /**
         * @var Collection<int, array{
         *     amount: float, category: ?string, group: string, mpk_label: ?string, source: ?string,
         *     counterparty: ?string, type_label: string, company_name: ?string,
         *     concern_items: list<array{label: string, url: ?string}>, has_invoice: bool, ksef_linked: bool
         * }> $lines
         */
        $lines = $inCurrency->flatMap(function (BankTransaction $tx) {
            return $tx->classificationLines()->map(function ($line) use ($tx) {
                $category = $line->category ? CostTaxonomy::normalizeLeaf($line->category) : null;

                return [
                    'amount' => (float) $line->amount,
                    'category' => $category,
                    'group' => CostTaxonomy::groupOf($category) ?: 'other',
                    'mpk_label' => $line->resolvedMpkLabel(),
                    'source' => $line->categorySourceLabel(),
                    'counterparty' => $tx->displayCounterpartyName() ?: ($tx->counterparty_name ?: null),
                    'type_label' => $tx->listTypeLabel(),
                    'company_id' => $tx->company_id,
                    'company_name' => $tx->company?->name,
                    'concern_items' => $line->concernItems(),
                    'has_invoice' => $line->hasInvoice(),
                    'ksef_linked' => $line->activeCostLinks->whereNotNull('ksef_invoice_id')->isNotEmpty(),
                    // Null = brak ręcznego przesunięcia okresu — licz się do miesiąca operacji (value_date).
                    'period_explicit' => $line->periodKey(),
                ];
            });
        })->values();

        $totalAmount = round((float) $lines->sum('amount'), 2);
        $operationCount = $inCurrency->count();

        $unclassified = $lines->filter(fn (array $l) => ! $l['category']);
        $manual = $lines->filter(fn (array $l) => $l['category'] && is_string($l['source']) && str_contains($l['source'], 'ręcznie'));
        $inherited = $lines->filter(fn (array $l) => $l['category'] && is_string($l['source']) && str_contains($l['source'], 'odziedziczona'));

        $withInvoice = $lines->filter(fn (array $l) => $l['has_invoice']);
        $withKsef = $lines->filter(fn (array $l) => $l['ksef_linked']);
        $undocumented = $lines->filter(fn (array $l) => ! $l['has_invoice'] && ! $l['ksef_linked']);

        $categories = $this->rank(
            $lines->groupBy(fn (array $l) => $l['category'] ?? CostTaxonomy::UNCATEGORIZED),
            $totalAmount,
            fn (string $leaf) => $leaf === CostTaxonomy::UNCATEGORIZED ? 'Bez kategorii' : CostTaxonomy::label($leaf),
            self::TOP_CATEGORIES,
        );

        $groups = $this->rank(
            $lines->groupBy(fn (array $l) => $l['group']),
            $totalAmount,
            fn (string $key) => CostTaxonomy::groups()[$key] ?? ucfirst($key),
            count(CostTaxonomy::groups()),
        );

        $mpk = $this->rank(
            $lines->groupBy(fn (array $l) => $l['mpk_label'] ?: 'Bez MPK'),
            $totalAmount,
            fn (string $label) => $label,
            self::TOP_MPK,
        );

        $counterparties = $this->rank(
            $lines->groupBy(fn (array $l) => $l['counterparty'] ?: 'Nieznany kontrahent'),
            $totalAmount,
            fn (string $label) => $label,
            self::TOP_COUNTERPARTIES,
        );

        $operationTypes = $this->rank(
            $lines->groupBy(fn (array $l) => $l['type_label']),
            $totalAmount,
            fn (string $label) => $label,
            self::TOP_OPERATION_TYPES,
        );

        $companyRows = $lines->map(fn (array $l) => [
            'amount' => $l['amount'],
            'label' => $l['company_name'] ?: 'Bez spółki',
            'url' => $l['company_id']
                ? route('bank-transactions.index', ['period' => $start->format('Y-m'), 'company' => $l['company_id']])
                : null,
        ]);
        $companies = $this->rankWithUrls($companyRows, $totalAmount, self::TOP_COMPANIES);

        // „Dotyczy” — linia bez tagów trafia do „Bez przypisania”; z kilkoma tagami
        // (projekt + pojazd naraz) liczy się do każdego — to widok „na co poszły pieniądze”,
        // nie ścisły podział sumujący się do 100%.
        $concernRows = $lines->flatMap(function (array $l) {
            if ($l['concern_items'] === []) {
                return [['amount' => $l['amount'], 'label' => 'Bez przypisania', 'url' => null]];
            }

            return collect($l['concern_items'])->map(fn (array $item) => [
                'amount' => $l['amount'],
                'label' => $item['label'],
                'url' => $item['url'],
            ]);
        });
        $concerns = $this->rankWithUrls($concernRows, $totalAmount, self::TOP_CONCERNS);

        $income = round((float) $baseQuery()
            ->where('debit_credit', BankTransaction::CREDIT)
            ->where('currency', $currency)
            ->sum('amount'), 2);

        $amounts = $inCurrency->pluck('amount')->map(fn ($a) => (float) $a)->sort()->values();
        $maxTx = $inCurrency->sortByDesc('amount')->first();

        return [
            'year' => $year,
            'month' => $month,
            'period' => $start->format('Y-m'),
            'currency' => $currency,
            'other_currencies' => $otherCurrencies->map(fn (float $sum, string $ccy) => [
                'currency' => $ccy,
                'amount' => round($sum, 2),
            ])->values()->all(),
            'operations' => $operationCount,
            'total_cost' => $totalAmount,
            'income' => $income,
            'net' => round($income - $totalAmount, 2),
            'irrelevant' => ['count' => $irrelevantCount, 'amount' => $irrelevantAmount],
            'quality' => [
                'manual' => $this->shareOf((float) $manual->sum('amount'), $totalAmount, $manual->count()),
                'inherited' => $this->shareOf((float) $inherited->sum('amount'), $totalAmount, $inherited->count()),
                'unclassified' => $this->shareOf((float) $unclassified->sum('amount'), $totalAmount, $unclassified->count()),
            ],
            'documentation' => [
                'with_invoice' => $this->shareOf((float) $withInvoice->sum('amount'), $totalAmount, $withInvoice->count()),
                'with_ksef' => $this->shareOf((float) $withKsef->sum('amount'), $totalAmount, $withKsef->count()),
                'undocumented' => $this->shareOf((float) $undocumented->sum('amount'), $totalAmount, $undocumented->count()),
            ],
            'categories' => $categories,
            'groups' => $groups,
            'mpk' => $mpk,
            'counterparties' => $counterparties,
            'concerns' => $concerns,
            'operation_types' => $operationTypes,
            'companies' => $companies,
            'top_transactions' => $this->topTransactions($inCurrency),
            'stats' => [
                'avg' => $operationCount > 0 ? round($totalAmount / $operationCount, 2) : 0.0,
                'median' => $this->median($amounts),
                'max' => $maxTx ? [
                    'id' => $maxTx->id,
                    'amount' => (float) $maxTx->amount,
                    'date' => $maxTx->value_date?->format('Y-m-d'),
                    'counterparty' => $maxTx->displayCounterpartyName() ?: ($maxTx->counterparty_name ?: 'Nieznany kontrahent'),
                ] : null,
                'active_days' => $inCurrency->pluck('value_date')->filter()->map(fn ($d) => $d->toDateString())->unique()->count(),
                'days_in_month' => $end->day,
            ],
            'trend' => $this->trend($start, $companyId, $currency),
            'reconciliation' => $this->reconciliation($start, $end, $companyId, $currency, $lines),
        ];
    }

    /**
     * Gotówka (value_date w miesiącu) vs rozliczenie (period_year/period_month) —
     * ile zostaje, ile ręcznie przesunięto do innego miesiąca, ile "doszło" z innych
     * miesięcy bo ktoś przypisał im ten okres. Domyślnie (bez ręcznej zmiany) okres = value_date,
     * więc tu liczą się tylko linie z jawnie ustawionym period_year/period_month.
     *
     * @param  Collection<int, array{amount: float, period_explicit: ?string}>  $lines  linie z value_date w tym miesiącu
     * @return array{
     *     period: string,
     *     cash_total: float,
     *     settlement_total: float,
     *     kept: array{amount: float, count: int},
     *     moved_out: array{amount: float, count: int, by_target: list<array{period: string, amount: float, count: int}>},
     *     moved_in: array{amount: float, count: int, by_source: list<array{period: string, amount: float, count: int}>}
     * }
     */
    private function reconciliation(
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?int $companyId,
        string $currency,
        Collection $lines,
    ): array {
        $periodKey = $start->format('Y-m');

        $movedOutRows = $lines->filter(fn (array $l) => $l['period_explicit'] !== null && $l['period_explicit'] !== $periodKey);
        $keptAmount = round($lines->sum('amount') - (float) $movedOutRows->sum('amount'), 2);
        $keptCount = $lines->count() - $movedOutRows->count();

        $movedOutByTarget = $movedOutRows->groupBy('period_explicit')
            ->map(fn (Collection $g, string $target) => [
                'period' => $target,
                'amount' => round((float) $g->sum('amount'), 2),
                'count' => $g->count(),
            ])->sortBy('period')->values()->all();

        // Linie spoza tego miesiąca (dowolny value_date), którym ktoś jawnie przypisał ten okres.
        $fromSplits = BankTransactionSplit::query()
            ->where('period_year', (int) $start->format('Y'))
            ->where('period_month', (int) $start->format('n'))
            ->whereHas('bankTransaction', function ($q) use ($companyId, $currency, $start, $end) {
                $q->where('debit_credit', BankTransaction::DEBIT)
                    ->where('financially_irrelevant', false)
                    ->where('currency', $currency)
                    ->whereNotBetween('value_date', [$start->toDateString(), $end->toDateString()])
                    ->when($companyId, fn ($qq) => $qq->where('company_id', $companyId));
            })
            ->with('bankTransaction:id,value_date')
            ->get()
            ->map(fn (BankTransactionSplit $s) => [
                'amount' => (float) $s->amount,
                'origin' => $s->bankTransaction->value_date->format('Y-m'),
            ]);

        $fromTx = BankTransaction::query()
            ->where('period_year', (int) $start->format('Y'))
            ->where('period_month', (int) $start->format('n'))
            ->where('debit_credit', BankTransaction::DEBIT)
            ->where('financially_irrelevant', false)
            ->where('currency', $currency)
            ->whereNotBetween('value_date', [$start->toDateString(), $end->toDateString()])
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->withCount('splits')
            ->get()
            ->reject(fn (BankTransaction $tx) => $tx->splits_count >= 2) // podzielone trzymają P&L na splitach
            ->map(fn (BankTransaction $tx) => [
                'amount' => (float) $tx->amount,
                'origin' => $tx->value_date->format('Y-m'),
            ]);

        $movedInRows = $fromSplits->concat($fromTx);
        $movedInByOrigin = $movedInRows->groupBy('origin')
            ->map(fn (Collection $g, string $origin) => [
                'period' => $origin,
                'amount' => round((float) $g->sum('amount'), 2),
                'count' => $g->count(),
            ])->sortBy('period')->values()->all();
        $movedInAmount = round((float) $movedInRows->sum('amount'), 2);

        return [
            'period' => $periodKey,
            'cash_total' => round((float) $lines->sum('amount'), 2),
            'settlement_total' => round($keptAmount + $movedInAmount, 2),
            'kept' => ['amount' => $keptAmount, 'count' => $keptCount],
            'moved_out' => [
                'amount' => round((float) $movedOutRows->sum('amount'), 2),
                'count' => $movedOutRows->count(),
                'by_target' => $movedOutByTarget,
            ],
            'moved_in' => [
                'amount' => $movedInAmount,
                'count' => $movedInRows->count(),
                'by_source' => $movedInByOrigin,
            ],
        ];
    }

    /**
     * Ranking grup z sumą kwot i %, top N + zbiorcze "Pozostałe".
     *
     * @param  Collection<string, Collection<int, array{amount: float}>>  $grouped
     * @return list<array{key: string, label: string, amount: float, count: int, percent: float}>
     */
    private function rank(Collection $grouped, float $total, \Closure $label, int $top): array
    {
        $rows = $grouped->map(function (Collection $group, string $key) use ($label, $total) {
            $sum = round((float) $group->sum('amount'), 2);

            return [
                'key' => $key,
                'label' => $label($key),
                'amount' => $sum,
                'count' => $group->count(),
                'percent' => $total > 0 ? round($sum / $total * 100, 1) : 0.0,
            ];
        })->sortByDesc('amount')->values();

        if ($rows->count() <= $top) {
            return $rows->all();
        }

        $head = $rows->take($top);
        $rest = $rows->slice($top);
        $restSum = round((float) $rest->sum('amount'), 2);

        return $head->push([
            'key' => '__other__',
            'label' => 'Pozostałe',
            'amount' => $restSum,
            'count' => (int) $rest->sum('count'),
            'percent' => $total > 0 ? round($restSum / $total * 100, 1) : 0.0,
        ])->all();
    }

    /**
     * Jak rank(), ale grupuje po etykiecie i zachowuje pierwszy napotkany URL — do list,
     * gdzie kluczem grupowania jest czytelna nazwa (np. „Dotyczy”), nie kod.
     *
     * @param  Collection<int, array{amount: float, label: string, url: ?string}>  $rows
     * @return list<array{key: string, label: string, amount: float, count: int, percent: float, url: ?string}>
     */
    private function rankWithUrls(Collection $rows, float $total, int $top): array
    {
        $grouped = $rows->groupBy('label')->map(function (Collection $group, string $label) use ($total) {
            $sum = round((float) $group->sum('amount'), 2);

            return [
                'key' => $label,
                'label' => $label,
                'amount' => $sum,
                'count' => $group->count(),
                'percent' => $total > 0 ? round($sum / $total * 100, 1) : 0.0,
                'url' => $group->pluck('url')->filter()->first(),
            ];
        })->sortByDesc('amount')->values();

        if ($grouped->count() <= $top) {
            return $grouped->all();
        }

        $head = $grouped->take($top);
        $rest = $grouped->slice($top);
        $restSum = round((float) $rest->sum('amount'), 2);

        return $head->push([
            'key' => '__other__',
            'label' => 'Pozostałe',
            'amount' => $restSum,
            'count' => (int) $rest->sum('count'),
            'percent' => $total > 0 ? round($restSum / $total * 100, 1) : 0.0,
            'url' => null,
        ])->all();
    }

    /**
     * @return array{amount: float, count: int, percent: float}
     */
    private function shareOf(float $amount, float $total, int $count): array
    {
        return [
            'amount' => round($amount, 2),
            'count' => $count,
            'percent' => $total > 0 ? round($amount / $total * 100, 1) : 0.0,
        ];
    }

    /**
     * @param  Collection<int, float>  $sorted  rosnąco
     */
    private function median(Collection $sorted): float
    {
        $count = $sorted->count();
        if ($count === 0) {
            return 0.0;
        }
        if ($count % 2 === 1) {
            return round($sorted->get(intdiv($count, 2)), 2);
        }

        return round(($sorted->get($count / 2 - 1) + $sorted->get($count / 2)) / 2, 2);
    }

    /**
     * Największe pojedyncze operacje w miesiącu — do szybkiego przeglądu wyjątków.
     *
     * @param  Collection<int, BankTransaction>  $inCurrency
     * @return list<array{id: int, date: ?string, counterparty: string, title: string, category: string, amount: float, is_split: bool}>
     */
    private function topTransactions(Collection $inCurrency): array
    {
        return $inCurrency->sortByDesc('amount')->take(self::TOP_TRANSACTIONS)->map(function (BankTransaction $tx) {
            $leaves = $tx->classificationLines()
                ->map(fn ($line) => $line->category ? CostTaxonomy::normalizeLeaf($line->category) : null)
                ->filter()
                ->unique();

            $category = match (true) {
                $leaves->count() === 1 => CostTaxonomy::label($leaves->first()),
                $leaves->count() > 1 => 'Kilka kategorii',
                default => 'Bez kategorii',
            };

            return [
                'id' => $tx->id,
                'date' => $tx->value_date?->format('Y-m-d'),
                'counterparty' => $tx->displayCounterpartyName() ?: ($tx->counterparty_name ?: 'Nieznany kontrahent'),
                'title' => $tx->displayListPrimary(48),
                'category' => $category,
                'amount' => (float) $tx->amount,
                'is_split' => $tx->isSplit(),
            ];
        })->values()->all();
    }

    /**
     * Koszty / wpływy / saldo za ostatnie miesiące — tania agregacja SQL,
     * bez rozwijania podpozycji (suma splitów zawsze = kwota operacji).
     *
     * @return list<array{period: string, label: string, cost: float, income: float, net: float, current: bool}>
     */
    private function trend(CarbonImmutable $current, ?int $companyId, string $currency): array
    {
        $months = collect(range(self::TREND_MONTHS - 1, 0))
            ->map(fn (int $back) => $current->subMonthsNoOverflow($back));

        $range = [
            $months->first()->startOfMonth()->toDateString(),
            $months->last()->endOfMonth()->toDateString(),
        ];

        $sumsBySide = function (string $side) use ($companyId, $currency, $range) {
            return BankTransaction::query()
                ->selectRaw("DATE_FORMAT(value_date, '%Y-%m') as ym, SUM(amount) as total")
                ->where('debit_credit', $side)
                ->where('financially_irrelevant', false)
                ->where('currency', $currency)
                ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
                ->whereBetween('value_date', $range)
                ->groupBy('ym')
                ->pluck('total', 'ym');
        };

        $costs = $sumsBySide(BankTransaction::DEBIT);
        $incomes = $sumsBySide(BankTransaction::CREDIT);

        return $months->map(function (CarbonImmutable $m) use ($costs, $incomes, $current) {
            $cost = round((float) ($costs[$m->format('Y-m')] ?? 0), 2);
            $income = round((float) ($incomes[$m->format('Y-m')] ?? 0), 2);

            return [
                'period' => $m->format('Y-m'),
                'label' => $this->shortLabel((int) $m->format('n')),
                'cost' => $cost,
                'income' => $income,
                'net' => round($income - $cost, 2),
                'current' => $m->format('Y-m') === $current->format('Y-m'),
            ];
        })->values()->all();
    }

    private function shortLabel(int $month): string
    {
        return [
            1 => 'sty', 2 => 'lut', 3 => 'mar', 4 => 'kwi', 5 => 'maj', 6 => 'cze',
            7 => 'lip', 8 => 'sie', 9 => 'wrz', 10 => 'paź', 11 => 'lis', 12 => 'gru',
        ][$month];
    }
}
