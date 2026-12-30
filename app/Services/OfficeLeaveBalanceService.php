<?php

namespace App\Services;

use App\Enums\OfficeLeaveRequestStatus;
use App\Enums\OfficeWorkLocation;
use App\Models\OfficeLeaveAdjustment;
use App\Models\OfficeLeaveRequestDay;
use App\Models\OfficeProfile;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class OfficeLeaveBalanceService
{
    /**
     * Saldo urlopu za rok: wymiar + korekty − wykorzystane − oczekujące.
     *
     * @return array{
     *     year: int,
     *     entitlement: int,
     *     adjustments: int,
     *     available: int,
     *     used: int,
     *     pending: int,
     *     remaining: int,
     *     overused: bool,
     *     days: list<string>,
     *     ranges: list<array{start: string, end: string, days: int, label: string}>,
     *     adjustment_rows: list<array{id: int, days: int, signed: string, reason: string, effective_on: ?string, created_at: ?string, creator: ?string}>
     * }
     */
    public function forProfile(OfficeProfile $profile, ?int $year = null, ?int $ignoreRequestId = null): array
    {
        $year = $year ?? (int) now()->year;
        $entitlement = max(0, (int) ($profile->annual_leave_days ?? 26));

        $adjustmentRows = $profile->leaveAdjustments()
            ->with('creator:id,name')
            ->where('year', $year)
            ->orderByDesc('id')
            ->get();

        $adjustments = (int) $adjustmentRows->sum('days');
        $available = $entitlement + $adjustments;

        $days = $profile->workDays()
            ->where('location', OfficeWorkLocation::Leave->value)
            ->whereYear('work_date', $year)
            ->orderBy('work_date')
            ->pluck('work_date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->unique()
            ->values();

        $used = $days->count();
        $pending = $this->pendingDays($profile, $year, $ignoreRequestId);
        $remaining = $available - $used - $pending;

        return [
            'year' => $year,
            'entitlement' => $entitlement,
            'adjustments' => $adjustments,
            'available' => $available,
            'used' => $used,
            'pending' => $pending,
            'remaining' => $remaining,
            'overused' => $remaining < 0,
            'days' => $days->all(),
            'ranges' => $this->groupIntoRanges($days),
            'adjustment_rows' => $adjustmentRows->map(fn (OfficeLeaveAdjustment $row) => [
                'id' => $row->id,
                'days' => (int) $row->days,
                'signed' => $row->signedLabel(),
                'reason' => $row->reason,
                'effective_on' => $row->effective_on?->toDateString(),
                'created_at' => $row->created_at?->format('Y-m-d H:i'),
                'creator' => $row->creator?->name,
            ])->all(),
        ];
    }

    private function pendingDays(OfficeProfile $profile, int $year, ?int $ignoreRequestId = null): int
    {
        return (int) OfficeLeaveRequestDay::query()
            ->where('consumes_balance', true)
            ->whereYear('work_date', $year)
            ->whereHas('request', function ($query) use ($profile, $ignoreRequestId) {
                $query->where('office_profile_id', $profile->id)
                    ->where('status', OfficeLeaveRequestStatus::Pending->value);
                if ($ignoreRequestId) {
                    $query->where('id', '!=', $ignoreRequestId);
                }
            })
            ->count();
    }

    /**
     * @param  Collection<int, string>  $days  Y-m-d
     * @return list<array{start: string, end: string, days: int, label: string}>
     */
    protected function groupIntoRanges(Collection $days): array
    {
        if ($days->isEmpty()) {
            return [];
        }

        $ranges = [];
        $start = Carbon::parse($days->first())->startOfDay();
        $prev = $start->copy();

        foreach ($days->slice(1) as $iso) {
            $current = Carbon::parse($iso)->startOfDay();
            if ((int) round($current->diffInDays($prev)) === 1) {
                $prev = $current;

                continue;
            }

            $ranges[] = $this->rangePayload($start, $prev);
            $start = $current;
            $prev = $current;
        }

        $ranges[] = $this->rangePayload($start, $prev);

        return $ranges;
    }

    /**
     * @return array{start: string, end: string, days: int, label: string}
     */
    protected function rangePayload(Carbon $start, Carbon $end): array
    {
        $days = (int) $start->diffInDays($end) + 1;
        $label = $start->equalTo($end)
            ? $start->format('d.m.Y')
            : $start->format('d.m.Y').' – '.$end->format('d.m.Y');

        return [
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'days' => $days,
            'label' => $label,
        ];
    }
}
