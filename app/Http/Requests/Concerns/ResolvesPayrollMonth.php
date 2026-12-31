<?php

namespace App\Http\Requests\Concerns;

use App\Models\Payroll;

trait ResolvesPayrollMonth
{
    protected function prepareForValidation(): void
    {
        $month = $this->input('month');

        if (! is_string($month) || ! preg_match('/^\d{4}-\d{2}$/', $month)) {
            return;
        }

        [$periodStart, $periodEnd] = Payroll::monthBounds($month);

        $this->merge([
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
        ]);
    }
}
