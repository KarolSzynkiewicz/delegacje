<?php

namespace App\Models;

use App\Enums\PayrollStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Payroll - niemutowalny snapshot rozliczeniowy dla pracownika i okresu.
 *
 * Zawiera obliczone kwoty na podstawie TimeLogów i EmployeeRate z momentu generowania.
 * Po utworzeniu nie powinien być modyfikowany (tylko status i adjustments_amount).
 */
class Payroll extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'employee_id',
        'period_start',
        'period_end',
        'hours_amount',
        'adjustments_amount',
        'total_amount',
        'currency',
        'status',
        'notes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'hours_amount' => 'decimal:2',
        'adjustments_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'status' => PayrollStatus::class,
    ];

    /**
     * Get the employee for this payroll.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Get formatted display name for payroll.
     * Format: "Pracownik | od YYYY-MM-DD do YYYY-MM-DD"
     */
    public function getDisplayNameAttribute(): string
    {
        $employeeName = $this->employee ? $this->employee->full_name : 'Nieznany';
        $periodStart = $this->period_start->format('Y-m-d');
        $periodEnd = $this->period_end->format('Y-m-d');

        return "{$employeeName} | od {$periodStart} do {$periodEnd}";
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function monthBounds(string $month): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();

        return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
    }

    public function isFullCalendarMonth(): bool
    {
        if (! $this->period_start || ! $this->period_end) {
            return false;
        }

        return $this->period_start->isSameDay($this->period_start->copy()->startOfMonth())
            && $this->period_end->isSameDay($this->period_start->copy()->endOfMonth())
            && $this->period_start->isSameMonth($this->period_end, true);
    }

    public function periodLabel(): string
    {
        if ($this->isFullCalendarMonth()) {
            return ucfirst($this->period_start->copy()->locale(app()->getLocale())->translatedFormat('F Y'));
        }

        return $this->periodRangeLabel();
    }

    public function periodRangeLabel(): string
    {
        return $this->period_start->format('d.m.Y').' – '.$this->period_end->format('d.m.Y');
    }

    /**
     * Recalculate total_amount based on hours_amount and adjustments_amount.
     * Should be called after updating adjustments_amount.
     */
    public function recalculateTotal(): void
    {
        $this->total_amount = $this->hours_amount + $this->adjustments_amount;
    }

    /**
     * Suma korekt (obciążenia/uznania + zaliczki z odsetkami) pogrupowana po walucie wpisu.
     * Używaj do wyświetlania — pole adjustments_amount nadal jest jedną liczbą (historycznie).
     *
     * @return array<string, float> kod waluty (uppercase) => suma ze znakiem
     */
    public function correctionTotalsByCurrency(): array
    {
        $this->loadMissing(['adjustments', 'advances']);

        $totals = [];

        foreach ($this->adjustments as $adjustment) {
            $currency = strtoupper((string) ($adjustment->currency ?: 'PLN'));
            $totals[$currency] = ($totals[$currency] ?? 0.0) + $adjustment->getEffectiveAmount();
        }

        foreach ($this->advances as $advance) {
            $currency = strtoupper((string) ($advance->currency ?: 'PLN'));
            $deduction = (float) $advance->amount + $advance->getInterestAmount();
            $totals[$currency] = ($totals[$currency] ?? 0.0) - $deduction;
        }

        foreach (array_keys($totals) as $c) {
            $totals[$c] = round((float) $totals[$c], 2);
        }

        return array_filter($totals, fn (float $v) => abs($v) > 0.00001);
    }

    /**
     * Kwota „do wypłaty” pogrupowana po walucie: godziny w walucie payrolla + korekty w walucie wpisu.
     * (Bez przewalutowania — każda waluta osobno.)
     *
     * @return array<string, float> kod waluty (uppercase) => netto ze znakiem
     */
    public function payoutTotalsByCurrency(): array
    {
        $totals = $this->correctionTotalsByCurrency();

        $payCur = strtoupper((string) ($this->currency ?: 'PLN'));
        $hours = round((float) $this->hours_amount, 2);

        if (abs($hours) > 0.00001) {
            $totals[$payCur] = round(($totals[$payCur] ?? 0.0) + $hours, 2);
        }

        foreach (array_keys($totals) as $c) {
            $totals[$c] = round((float) $totals[$c], 2);
        }

        $totals = array_filter($totals, fn (float $v) => abs($v) > 0.00001);

        if ($totals === []) {
            return [$payCur => 0.0];
        }

        ksort($totals);

        return $totals;
    }

    /**
     * Get all adjustments for this payroll.
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(Adjustment::class);
    }

    /**
     * Get all advances for this payroll.
     */
    public function advances(): HasMany
    {
        return $this->hasMany(Advance::class);
    }

    /**
     * Scope a query to only include payrolls with a specific status.
     */
    public function scopeWithStatus($query, PayrollStatus $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope a query to only include payrolls that can be recalculated.
     */
    public function scopeRecalculatable($query)
    {
        return $query->whereIn('status', [PayrollStatus::DRAFT, PayrollStatus::ISSUED]);
    }

    /**
     * Scope a query to only include payrolls that can be deleted.
     */
    public function scopeDeletable($query)
    {
        return $query->where('status', PayrollStatus::DRAFT);
    }

    /**
     * Check if this payroll can be recalculated.
     */
    public function canBeRecalculated(): bool
    {
        return in_array($this->status, [PayrollStatus::DRAFT, PayrollStatus::ISSUED]);
    }

    /**
     * Check if this payroll can be deleted.
     */
    public function canBeDeleted(): bool
    {
        return $this->status === PayrollStatus::DRAFT;
    }

    /**
     * Check if payroll exists for employee and period (exact match).
     */
    public static function existsForPeriod(int $employeeId, Carbon $periodStart, Carbon $periodEnd): bool
    {
        return static::where('employee_id', $employeeId)
            ->where('period_start', $periodStart->toDateString())
            ->where('period_end', $periodEnd->toDateString())
            ->exists();
    }

    /**
     * Check if a payroll overlaps with existing payrolls for an employee.
     * Excludes a specific payroll (for updates).
     */
    public static function hasOverlappingPayrolls(
        int $employeeId,
        Carbon $periodStart,
        Carbon $periodEnd,
        ?int $excludePayrollId = null
    ): bool {
        $query = static::where('employee_id', $employeeId)
            ->where(function ($query) use ($periodStart, $periodEnd) {
                // Check if any existing payroll overlaps with the new period
                $query->whereBetween('period_start', [$periodStart->toDateString(), $periodEnd->toDateString()])
                    ->orWhereBetween('period_end', [$periodStart->toDateString(), $periodEnd->toDateString()])
                    ->orWhere(function ($q) use ($periodStart, $periodEnd) {
                        // Existing payroll completely covers the new period
                        $q->where('period_start', '<=', $periodStart->toDateString())
                            ->where('period_end', '>=', $periodEnd->toDateString());
                    });
            });

        if ($excludePayrollId) {
            $query->where('id', '!=', $excludePayrollId);
        }

        return $query->exists();
    }
}
