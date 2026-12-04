<?php

namespace App\Livewire;

use App\Models\BankTransaction;
use App\Models\CostEntry;
use App\Services\CostMatchingService;
use App\Services\Finance\CostMatchProposer;
use App\Support\CostTaxonomy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

class CostMatchStudio extends Component
{
    public const CONFIDENT = 85;

    #[Url(as: 'period', except: '')]
    public string $period = '';

    public bool $scanned = false;

    public int $scannedCount = 0;

    /** @var list<array<string, mixed>> */
    public array $proposals = [];

    /** @var array<int, int> tx id => indeks wybranej kandydatury */
    public array $picks = [];

    /** @var array<int, string> tx id => accepted | rejected */
    public array $decisions = [];

    /** @var array<int, array{category: string, concernable: ?string}> */
    public array $results = [];

    /** @var array<int, string> */
    public array $failures = [];

    public function mount(): void
    {
        $this->normalizePeriod();
    }

    public function updatedPeriod(): void
    {
        $this->normalizePeriod();
        $this->resetScan();
    }

    public function previousMonth(): void
    {
        $this->shiftMonth(-1);
    }

    public function nextMonth(): void
    {
        $this->shiftMonth(1);
    }

    public function goToCurrentMonth(): void
    {
        $this->period = now()->format('Y-m');
        $this->resetScan();
    }

    public function scan(CostMatchProposer $proposer): void
    {
        $this->normalizePeriod();
        [$year, $month] = $this->yearMonth();
        $result = $proposer->forMonth($year, $month);

        $this->proposals = $result['proposals'];
        $this->scannedCount = $result['scanned'];
        $this->picks = collect($this->proposals)->mapWithKeys(fn (array $p) => [$p['tx']['id'] => 0])->all();
        $this->decisions = [];
        $this->results = [];
        $this->failures = [];
        $this->scanned = true;
    }

    public function accept(int $txId, CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        $this->acceptOne($txId, $matching);
    }

    public function acceptConfident(CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        foreach ($this->proposals as $proposal) {
            $id = $proposal['tx']['id'];
            if (isset($this->decisions[$id])) {
                continue;
            }
            $candidate = $proposal['candidates'][$this->picks[$id] ?? 0] ?? null;
            if ($candidate && $candidate['confidence'] >= self::CONFIDENT) {
                $this->acceptOne($id, $matching);
            }
        }
    }

    /**
     * Odrzucenie pokazuje kolejną kandydaturę Edi, a po ostatniej zamyka parę.
     */
    public function reject(int $txId): void
    {
        $proposal = $this->proposal($txId);
        if (! $proposal || isset($this->decisions[$txId])) {
            return;
        }
        $next = ($this->picks[$txId] ?? 0) + 1;
        if ($next < count($proposal['candidates'])) {
            $this->picks[$txId] = $next;

            return;
        }
        $this->decisions[$txId] = 'rejected';
    }

    public function restore(int $txId): void
    {
        if (($this->decisions[$txId] ?? null) !== 'rejected') {
            return;
        }
        unset($this->decisions[$txId]);
        $this->picks[$txId] = 0;
    }

    public function render(CostMatchProposer $proposer)
    {
        $this->normalizePeriod();
        [$year, $month] = $this->yearMonth();
        $start = CarbonImmutable::create($year, $month, 1);
        $from = $start->toDateString();
        $to = $start->endOfMonth()->toDateString();

        $open = BankTransaction::query()
            ->whereBetween('value_date', [$from, $to])
            ->where('debit_credit', BankTransaction::DEBIT)
            ->where('financially_irrelevant', false)
            ->whereDoesntHave('activeCostLinks', fn (Builder $l) => $l->whereNotNull('cost_entry_id'));
        $costs = CostEntry::query()
            ->where('period_year', $year)
            ->whereBetween('period_month', [max(1, $month - 1), min(12, $month + 1)])
            ->where('financially_irrelevant', false)
            ->whereDoesntHave('activeCostLinks');

        $pending = collect($this->proposals)->reject(fn (array $p) => isset($this->decisions[$p['tx']['id']]));
        $confident = $pending->filter(fn (array $p) => ($p['candidates'][$this->picks[$p['tx']['id']] ?? 0]['confidence'] ?? 0) >= self::CONFIDENT)->count();

        $user = auth()->user();

        return view('livewire.cost-match-studio', [
            'periodLabel' => (CostEntry::monthOptions()[$month] ?? $month).' '.$year,
            'isCurrentPeriod' => $this->period === now()->format('Y-m'),
            'openCount' => (clone $open)->count(),
            'costCount' => (clone $costs)->count(),
            'ghostBank' => (clone $open)->orderByRaw('counterparty_name IS NULL')->orderByDesc('amount')->limit(60)->get()
                ->map(fn (BankTransaction $tx) => ['label' => $tx->displayListPrimary(28), 'amount' => (float) $tx->amount, 'currency' => $tx->currency])
                ->unique('label')->take(6)->values(),
            'ghostCosts' => (clone $costs)->orderByDesc('amount')->limit(30)->get(['id', 'name', 'amount', 'currency'])
                ->map(fn (CostEntry $e) => ['label' => $e->name ?: 'Koszt #'.$e->id, 'amount' => (float) $e->amount, 'currency' => $e->currency ?: 'PLN'])
                ->unique('label')->take(6)->values(),
            'pendingCount' => $pending->count(),
            'acceptedCount' => collect($this->decisions)->filter(fn ($d) => $d === 'accepted')->count(),
            'rejectedCount' => collect($this->decisions)->filter(fn ($d) => $d === 'rejected')->count(),
            'confidentCount' => $confident,
            'engine' => $proposer->engine($year, $month),
            'canUpdate' => $user !== null && ($user->hasPermission('cost-links.update') || $user->hasPermission('cost-registry.update')),
        ]);
    }

    private function acceptOne(int $txId, CostMatchingService $matching): void
    {
        $proposal = $this->proposal($txId);
        if (! $proposal || isset($this->decisions[$txId])) {
            return;
        }
        $candidate = $proposal['candidates'][$this->picks[$txId] ?? 0] ?? null;
        $tx = BankTransaction::query()->find($txId);
        $entry = $candidate ? CostEntry::query()->find($candidate['entry_id']) : null;
        if (! $tx || ! $entry) {
            $this->failures[$txId] = 'Operacja albo koszt już nie istnieje.';

            return;
        }
        if ($entry->activeCostLinks()->exists()) {
            $this->failures[$txId] = 'Ten koszt jest już powiązany z inną operacją.';

            return;
        }

        try {
            $matching->link($tx, null, $entry, null, auth()->user(), 'edi', null, true);
        } catch (ValidationException $e) {
            $this->failures[$txId] = collect($e->errors())->flatten()->first() ?? 'Nie udało się powiązać.';

            return;
        }

        $tx->refresh()->load('concernable');
        unset($this->failures[$txId]);
        $this->decisions[$txId] = 'accepted';
        $this->results[$txId] = [
            'category' => $tx->category ? CostTaxonomy::label($tx->category) : 'Bez kategorii',
            'concernable' => $tx->concernableLabel(),
        ];
        $this->dropTakenEntry($txId, (int) $entry->id);
    }

    /**
     * Zatwierdzony koszt znika z pozostałych propozycji; para bez kandydatów zostaje odrzucona.
     */
    private function dropTakenEntry(int $acceptedTxId, int $entryId): void
    {
        foreach ($this->proposals as $i => $proposal) {
            $id = $proposal['tx']['id'];
            if ($id === $acceptedTxId || isset($this->decisions[$id])) {
                continue;
            }
            $current = $proposal['candidates'][$this->picks[$id] ?? 0]['entry_id'] ?? null;
            $left = array_values(array_filter($proposal['candidates'], fn (array $c) => $c['entry_id'] !== $entryId));
            if (count($left) === count($proposal['candidates'])) {
                continue;
            }
            $this->proposals[$i]['candidates'] = $left;
            if ($left === []) {
                $this->proposals[$i]['candidates'] = $proposal['candidates'];
                $this->decisions[$id] = 'rejected';

                continue;
            }
            $index = array_search($current, array_column($left, 'entry_id'), true);
            $this->picks[$id] = $index === false ? 0 : $index;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function proposal(int $txId): ?array
    {
        return collect($this->proposals)->first(fn (array $p) => $p['tx']['id'] === $txId);
    }

    private function resetScan(): void
    {
        $this->reset(['scanned', 'scannedCount', 'proposals', 'picks', 'decisions', 'results', 'failures']);
    }

    private function shiftMonth(int $by): void
    {
        $this->normalizePeriod();
        $this->period = CarbonImmutable::createFromFormat('Y-m-d', $this->period.'-01')->addMonthsNoOverflow($by)->format('Y-m');
        $this->resetScan();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function yearMonth(): array
    {
        return array_map('intval', explode('-', $this->period));
    }

    private function normalizePeriod(): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->period)) {
            $this->period = now()->format('Y-m');
        }
    }

    private function assertCanUpdate(): void
    {
        $user = auth()->user();
        abort_unless($user !== null && ($user->hasPermission('cost-links.update') || $user->hasPermission('cost-registry.update')), 403);
    }
}
