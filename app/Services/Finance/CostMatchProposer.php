<?php

namespace App\Services\Finance;

use App\Models\BankTransaction;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Services\CostMatchingService;
use App\Support\CostInheritanceRules;
use App\Support\CostTaxonomy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Propozycje par „obciążenie z wyciągu ↔ koszt z systemu” na miesiąc (value_date).
 * Każdy koszt i każda operacja trafiają najwyżej do jednej propozycji.
 */
class CostMatchProposer
{
    private const ALTERNATIVES = 2;

    public function __construct(private CostMatchingService $matching) {}

    /**
     * @return array{scanned: int, costs: int, proposals: list<array<string, mixed>>}
     */
    public function forMonth(int $year, int $month, ?int $companyId = null): array
    {
        $start = CarbonImmutable::create($year, $month, 1)->startOfMonth();
        $transactions = BankTransaction::query()
            ->with(['company:id,name', 'splits:id,bank_transaction_id', 'concernable'])
            ->whereBetween('value_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->where('debit_credit', BankTransaction::DEBIT)
            ->where('financially_irrelevant', false)
            ->whereDoesntHave('activeCostLinks', fn (Builder $l) => $l->whereNotNull('cost_entry_id'))
            ->when($companyId, fn (Builder $q) => $q->where('company_id', $companyId))
            ->orderByDesc('amount')
            ->get();

        $taken = CostLink::query()
            ->where('status', '!=', CostLink::STATUS_REJECTED)
            ->whereNotNull('cost_entry_id')
            ->pluck('cost_entry_id')
            ->flip();

        $pairs = collect();
        foreach ($transactions as $tx) {
            foreach ($this->matching->suggestCosts($tx, 5) as $entry) {
                if ($taken->has($entry->id)) {
                    continue;
                }
                $pairs->push(['tx' => $tx, 'entry' => $entry] + $this->matching->scoreCostMatch($tx, $entry));
            }
        }

        $usedTx = [];
        $usedEntry = [];
        $primary = collect();
        foreach ($pairs->sortByDesc('score') as $pair) {
            if (isset($usedTx[$pair['tx']->id]) || isset($usedEntry[$pair['entry']->id])) {
                continue;
            }
            $usedTx[$pair['tx']->id] = true;
            $usedEntry[$pair['entry']->id] = true;
            $primary->push($pair);
        }

        $proposals = $primary->map(function (array $pair) use ($pairs) {
            $alternatives = $pairs
                ->filter(fn (array $p) => $p['tx']->id === $pair['tx']->id && $p['entry']->id !== $pair['entry']->id)
                ->sortByDesc('score')
                ->take(self::ALTERNATIVES)
                ->map(fn (array $p) => $this->candidate($p))
                ->values()
                ->all();

            return [
                'tx' => $this->transaction($pair['tx']),
                'candidates' => array_merge([$this->candidate($pair)], $alternatives),
            ];
        })
            ->sortByDesc(fn (array $p) => $p['candidates'][0]['confidence'])
            ->values()
            ->all();

        return [
            'scanned' => $transactions->count(),
            'costs' => $this->costsInWindow($year, $month, $companyId),
            'proposals' => $proposals,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transaction(BankTransaction $tx): array
    {
        return [
            'id' => $tx->id,
            'company' => $tx->company?->name,
            'date' => $tx->value_date->format('d.m.Y'),
            'amount' => (float) $tx->amount,
            'currency' => $tx->currency,
            'counterparty' => $tx->displayCounterpartyName(),
            'title' => $tx->displayListPrimary(64),
        ];
    }

    /**
     * @param  array{tx: BankTransaction, entry: CostEntry, score: int, confidence: int, reasons: list<array{key: string, label: string}>}  $pair
     * @return array<string, mixed>
     */
    private function candidate(array $pair): array
    {
        $entry = $pair['entry'];
        $tx = $pair['tx'];
        $rule = CostInheritanceRules::ruleFor($entry);

        return [
            'entry_id' => $entry->id,
            'name' => $entry->name ?: 'Koszt #'.$entry->id,
            'amount' => (float) $entry->amount(),
            'currency' => $entry->currency() ?: 'PLN',
            'date' => $entry->sourceDate()?->format('d.m.Y'),
            'source' => $rule['source_label'],
            'confidence' => $pair['confidence'],
            'reasons' => $pair['reasons'],
            'rule' => $rule,
            'inherit' => $this->inheritPreview($tx, $entry),
        ];
    }

    /**
     * Co dostanie operacja po zatwierdzeniu (te same zasady co CostMatchingService::inheritClassification).
     *
     * @return array{category: array{label: string, group: ?string, state: string}, concernable: array{label: ?string, state: string}}
     */
    private function inheritPreview(BankTransaction $tx, CostEntry $entry): array
    {
        $leaf = CostTaxonomy::normalizeLeaf($entry->category);
        $groupKey = $leaf ? CostTaxonomy::groupOf($leaf) : null;
        $locked = $tx->classification_manual;

        $categoryState = match (true) {
            $leaf === null => 'none',
            $locked || filled($tx->category) => $tx->category === $leaf ? 'same' : 'kept',
            default => 'set',
        };
        $concernableLabel = $entry->sourceContext();
        $concernableState = match (true) {
            ! $entry->concernable_type => 'none',
            $locked || filled($tx->concernable_type) => 'kept',
            default => 'set',
        };

        return [
            'category' => [
                'label' => $leaf ? CostTaxonomy::shortLabel($leaf) : 'Bez kategorii na koszcie',
                'group' => $groupKey ? (CostTaxonomy::groups()[$groupKey] ?? $groupKey) : null,
                'state' => $categoryState,
                'kept' => $categoryState === 'kept' ? CostTaxonomy::label($tx->category) : null,
            ],
            'concernable' => [
                'type' => $entry->concernable_type ? (CostEntry::concernableTypeOptions()[$entry->concernable_type] ?? null) : null,
                'label' => $concernableLabel,
                'state' => $concernableState,
            ],
        ];
    }

    private function costsInWindow(int $year, int $month, ?int $companyId): int
    {
        return CostEntry::query()
            ->where('period_year', $year)
            ->whereBetween('period_month', [max(1, $month - 1), min(12, $month + 1)])
            ->where('financially_irrelevant', false)
            ->when($companyId, fn (Builder $q) => $q->where(fn (Builder $c) => $c->where('company_id', $companyId)->orWhereNull('company_id')))
            ->count();
    }

    /**
     * @return Collection<int, array{source_label: string, icon: string, concernable: ?string, rules: list<array{when: string, leaf: string, group: string, label: string, count: int}>}>
     */
    public function engine(int $year, int $month): Collection
    {
        $counts = CostEntry::query()
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->selectRaw("COALESCE(source_type, '') as src, category, COUNT(*) as c")
            ->groupBy('src', 'category')
            ->get()
            ->groupBy('src');

        return collect(CostInheritanceRules::all())->map(function (array $group) use ($counts) {
            $bySource = $counts->get($group['source'], collect());
            $seen = [];

            $rules = collect($group['rules'])->map(function (array $rule) use ($bySource, &$seen) {
                $leaf = $rule['leaf'];
                $count = 0;
                if ($leaf === '') {
                    $count = (int) $bySource->sum('c');
                } elseif (! isset($seen[$leaf])) {
                    $count = (int) $bySource->where('category', $leaf)->sum('c');
                    $seen[$leaf] = true;
                }
                $groupKey = $leaf !== '' ? CostTaxonomy::groupOf($leaf) : null;

                return $rule + [
                    'group' => $groupKey ? (CostTaxonomy::groups()[$groupKey] ?? $groupKey) : 'Dowolna',
                    'label' => $leaf !== '' ? CostTaxonomy::shortLabel($leaf) : 'z pozycji kosztu',
                    'count' => $count,
                ];
            })->all();

            return array_merge($group, ['rules' => $rules, 'total' => (int) $bySource->sum('c')]);
        });
    }
}
