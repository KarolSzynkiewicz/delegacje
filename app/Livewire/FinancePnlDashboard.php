<?php

namespace App\Livewire;

use App\Models\Company;
use App\Models\CostEntry;
use App\Services\Finance\PnlReport;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Url;
use Livewire\Component;

class FinancePnlDashboard extends Component
{
    #[Url(as: 'period', except: '')]
    public string $period = '';

    #[Url(as: 'company', except: '')]
    public string $companyFilter = '';

    public function mount(): void
    {
        $this->normalizePeriod();
    }

    public function updatedPeriod(): void
    {
        $this->normalizePeriod();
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
    }

    public function render(PnlReport $reports)
    {
        $this->normalizePeriod();
        $current = CarbonImmutable::createFromFormat('Y-m-d', $this->period.'-01');
        $companyId = $this->companyFilter !== '' ? (int) $this->companyFilter : null;

        $report = $reports->forMonth((int) $current->format('Y'), (int) $current->format('n'), $companyId);
        $previousMonth = $current->subMonthNoOverflow();
        $previous = $reports->forMonth((int) $previousMonth->format('Y'), (int) $previousMonth->format('n'), $companyId);

        return view('livewire.finance-pnl-dashboard', [
            'report' => $report,
            'previous' => $previous,
            'periodLabel' => $this->monthLabel((int) $current->format('n')).' '.$current->format('Y'),
            'isCurrentPeriod' => $this->period === now()->format('Y-m'),
            'companies' => Company::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function shiftMonth(int $by): void
    {
        $this->normalizePeriod();
        $this->period = CarbonImmutable::createFromFormat('Y-m-d', $this->period.'-01')
            ->addMonthsNoOverflow($by)
            ->format('Y-m');
    }

    private function normalizePeriod(): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->period)) {
            $this->period = now()->format('Y-m');
        }
    }

    private function monthLabel(int $month): string
    {
        return CostEntry::monthOptions()[$month] ?? (string) $month;
    }
}
