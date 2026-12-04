<?php

namespace App\Livewire;

use App\Models\CostEntry;
use App\Services\Finance\MonthCloseReport;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Url;
use Livewire\Component;

class FinanceDashboard extends Component
{
    private const TREND_MONTHS = 6;

    #[Url(as: 'period', except: '')]
    public string $period = '';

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

    public function render(MonthCloseReport $reports)
    {
        $this->normalizePeriod();
        $current = CarbonImmutable::createFromFormat('Y-m-d', $this->period.'-01');
        $report = $reports->forMonth((int) $current->format('Y'), (int) $current->format('n'));

        $trend = collect(range(self::TREND_MONTHS - 1, 1))
            ->map(function (int $back) use ($current, $reports) {
                $month = $current->subMonthsNoOverflow($back);

                return $reports->forMonth((int) $month->format('Y'), (int) $month->format('n'), false);
            })
            ->push($report)
            ->map(fn (array $row) => [
                'period' => $row['period'],
                'label' => $this->shortLabel((int) $row['month']),
                'readiness' => $row['readiness'],
                'current' => $row['period'] === $this->period,
            ])
            ->values()
            ->all();

        $previous = $reports->forMonth(
            (int) $current->subMonthNoOverflow()->format('Y'),
            (int) $current->subMonthNoOverflow()->format('n'),
            false
        );

        return view('livewire.finance-dashboard', [
            'report' => $report,
            'previous' => $previous,
            'trend' => $trend,
            'periodLabel' => $this->monthLabel((int) $current->format('n')).' '.$current->format('Y'),
            'previousLabel' => $this->monthLabel((int) $current->subMonthNoOverflow()->format('n')),
            'isCurrentPeriod' => $this->period === now()->format('Y-m'),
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

    private function shortLabel(int $month): string
    {
        return [
            1 => 'sty', 2 => 'lut', 3 => 'mar', 4 => 'kwi', 5 => 'maj', 6 => 'cze',
            7 => 'lip', 8 => 'sie', 9 => 'wrz', 10 => 'paź', 11 => 'lis', 12 => 'gru',
        ][$month];
    }
}
