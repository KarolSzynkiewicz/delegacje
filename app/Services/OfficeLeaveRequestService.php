<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\OfficeLeaveRequestStatus;
use App\Enums\OfficeLeaveType;
use App\Enums\OfficeWorkLocation;
use App\Models\ApprovalRequest;
use App\Models\OfficeLeaveOccupancy;
use App\Models\OfficeLeaveRequest;
use App\Models\OfficeLeaveRequestDay;
use App\Models\OfficeLeaveRequestEvent;
use App\Models\OfficeProfile;
use App\Models\OfficeWorkDay;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OfficeLeaveRequestService
{
    public function __construct(
        private OfficeLeaveApproverResolver $approvers,
        private OfficeLeaveBalanceService $balance,
    ) {}

    /**
     * @param  array{type: string, starts_on: string, ends_on: string, notes?: ?string}  $payload
     */
    public function submit(User $user, array $payload): OfficeLeaveRequest
    {
        $profile = $user->officeProfile;
        if (! $profile || ! $profile->is_active) {
            throw ValidationException::withMessages([
                'starts_on' => 'Wniosek o urlop wymaga aktywnego profilu biurowego.',
            ]);
        }

        $type = OfficeLeaveType::from($payload['type']);
        $startsOn = Carbon::parse($payload['starts_on'])->startOfDay();
        $endsOn = Carbon::parse($payload['ends_on'])->startOfDay();
        $dates = $this->workingDates($startsOn, $endsOn);
        $notes = isset($payload['notes']) ? trim((string) $payload['notes']) : null;
        $notes = $notes === '' ? null : $notes;

        return DB::transaction(function () use ($user, $profile, $type, $startsOn, $endsOn, $dates, $notes) {
            $this->lockProfile($profile);
            $this->assertNoConflicts($profile, $dates);
            $this->assertBalance($profile, $type, $dates);

            $resolved = $this->approvers->resolve($user);
            $autoApprove = $resolved['auto_approve'];
            $chain = $resolved['chain'];
            $request = OfficeLeaveRequest::query()->create([
                'office_profile_id' => $profile->id,
                'user_id' => $user->id,
                'type' => $type,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
                'days_count' => count($dates),
                'status' => $autoApprove ? OfficeLeaveRequestStatus::Approved : OfficeLeaveRequestStatus::Pending,
                'approval_step' => 0,
                'approver_chain' => $chain,
                'current_approver_id' => $autoApprove ? null : $chain[0][0]['id'],
                'notes' => $notes,
                'decided_at' => $autoApprove ? now() : null,
                'decided_by' => $autoApprove ? $user->id : null,
            ]);

            $this->replaceDays($request, $dates, $type->consumesBalance());
            $this->occupy($profile, $request, $dates);
            $this->recordEvent($request, null, $autoApprove ? OfficeLeaveRequestStatus::Approved : OfficeLeaveRequestStatus::Pending, $user, 'Złożono wniosek');
            foreach ($resolved['notices'] as $notice) {
                $this->recordEvent(
                    $request,
                    $autoApprove ? OfficeLeaveRequestStatus::Approved : OfficeLeaveRequestStatus::Pending,
                    $autoApprove ? OfficeLeaveRequestStatus::Approved : OfficeLeaveRequestStatus::Pending,
                    $user,
                    'Ścieżka: '.$notice
                );
            }

            if ($autoApprove) {
                $this->writeApprovedLeaveToGrid($request);
            } else {
                $this->openApprovalCards($request->fresh(['user']));
            }

            return $request->fresh(['days', 'currentApproval', 'currentApprover', 'events']);
        });
    }

    /**
     * @param  array{type: string, starts_on: string, ends_on: string, notes?: ?string}  $payload
     */
    public function updatePending(OfficeLeaveRequest $request, User $actor, array $payload): OfficeLeaveRequest
    {
        if (! $request->isPending() || ! $request->isOwner($actor)) {
            throw ValidationException::withMessages([
                'starts_on' => 'Edytować można tylko własny, jeszcze nierozpatrzony wniosek.',
            ]);
        }

        $type = OfficeLeaveType::from($payload['type']);
        $startsOn = Carbon::parse($payload['starts_on'])->startOfDay();
        $endsOn = Carbon::parse($payload['ends_on'])->startOfDay();
        $dates = $this->workingDates($startsOn, $endsOn);
        $notes = isset($payload['notes']) ? trim((string) $payload['notes']) : null;
        $notes = $notes === '' ? null : $notes;

        return DB::transaction(function () use ($request, $actor, $type, $startsOn, $endsOn, $dates, $notes) {
            $locked = OfficeLeaveRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw ValidationException::withMessages([
                    'starts_on' => 'Wniosek został już rozpatrzony.',
                ]);
            }

            $profile = $locked->profile()->firstOrFail();
            $this->lockProfile($profile);
            $this->releaseOccupancy($locked);
            $this->assertNoConflicts($profile, $dates);
            $this->assertBalance($profile, $type, $dates, $locked->id);

            $locked->update([
                'type' => $type,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
                'days_count' => count($dates),
                'notes' => $notes,
            ]);

            $this->replaceDays($locked, $dates, $type->consumesBalance());
            $this->occupy($profile, $locked, $dates);
            $this->recordEvent($locked, OfficeLeaveRequestStatus::Pending, OfficeLeaveRequestStatus::Pending, $actor, 'Zmieniono daty wniosku');
            $this->refreshApprovalCard($locked->fresh(['user', 'currentApproval']));

            return $locked->fresh(['days', 'currentApproval', 'currentApprover', 'events']);
        });
    }

    public function decideApproval(ApprovalRequest $approval, ApprovalDecision $decision, User $actor, string $note = ''): void
    {
        $leaveId = $approval->office_leave_request_id;
        if (! $leaveId) {
            return;
        }

        DB::transaction(function () use ($approval, $decision, $actor, $note, $leaveId) {
            $request = OfficeLeaveRequest::query()->whereKey($leaveId)->lockForUpdate()->firstOrFail();
            $approval = ApprovalRequest::query()->whereKey($approval->id)->lockForUpdate()->firstOrFail();

            if ($approval->isDecided()) {
                return;
            }

            if (! $request->isPending() || ! $this->approvalBelongsToCurrentStep($request, $approval)) {
                throw ValidationException::withMessages([
                    'decision' => 'Ten wniosek urlopowy nie czeka już na tę decyzję.',
                ]);
            }

            if (! $approval->isApprover($actor)) {
                abort(403);
            }

            $approval->forceFill([
                'decision' => $decision,
                'decided_at' => now(),
                'decided_by' => $actor->id,
            ])->save();
            $approval->addDecisionComment($decision, $actor, $note);
            $this->closeSiblingApprovals($request, $approval, $decision, $actor);

            if ($decision === ApprovalDecision::Rejected) {
                $this->reject($request, $actor, $note);

                return;
            }

            $steps = $request->approvalSteps();
            $nextStep = (int) $request->approval_step + 1;
            if (isset($steps[$nextStep])) {
                $request->update([
                    'approval_step' => $nextStep,
                    'current_approver_id' => $steps[$nextStep][0],
                ]);
                $this->recordEvent(
                    $request,
                    OfficeLeaveRequestStatus::Pending,
                    OfficeLeaveRequestStatus::Pending,
                    $actor,
                    'Zaakceptowano etap, przekazano dalej'
                );
                $this->openApprovalCards($request->fresh(['user']));

                return;
            }

            $this->approve($request, $actor, $note);
        });
    }

    /**
     * @return list<string>
     */
    public function workingDates(Carbon $startsOn, Carbon $endsOn): array
    {
        if ($endsOn->lt($startsOn)) {
            throw ValidationException::withMessages([
                'ends_on' => 'Data końcowa nie może być wcześniejsza niż początkowa.',
            ]);
        }

        if ($startsOn->diffInDays($endsOn) > 366) {
            throw ValidationException::withMessages([
                'ends_on' => 'Wniosek może obejmować najwyżej rok.',
            ]);
        }

        $dates = [];
        for ($day = $startsOn->copy(); $day->lte($endsOn); $day->addDay()) {
            if (! $day->isWeekend()) {
                $dates[] = $day->toDateString();
            }
        }

        if ($dates === []) {
            throw ValidationException::withMessages([
                'starts_on' => 'W wybranym zakresie nie ma dni roboczych (poniedziałek–piątek).',
            ]);
        }

        return $dates;
    }

    public function isLockedLeaveDay(int $profileId, string $date): bool
    {
        return OfficeLeaveOccupancy::query()
            ->where('office_profile_id', $profileId)
            ->whereDate('work_date', $date)
            ->whereHas('request', fn ($q) => $q->where('status', OfficeLeaveRequestStatus::Approved->value))
            ->exists();
    }

    private function approve(OfficeLeaveRequest $request, User $actor, string $note): void
    {
        $this->writeApprovedLeaveToGrid($request);

        $from = $request->status;
        $request->update([
            'status' => OfficeLeaveRequestStatus::Approved,
            'current_approver_id' => null,
            'decision_note' => trim($note) !== '' ? trim($note) : null,
            'decided_at' => now(),
            'decided_by' => $actor->id,
        ]);
        $this->recordEvent($request, $from, OfficeLeaveRequestStatus::Approved, $actor, 'Zaakceptowano urlop');
    }

    private function writeApprovedLeaveToGrid(OfficeLeaveRequest $request): void
    {
        $profile = $request->profile()->firstOrFail();
        $fte = (float) ($profile->fte ?? 1);
        $hours = round(OfficeHoursService::STANDARD_DAY_HOURS * $fte, 2);

        foreach ($request->days()->pluck('work_date') as $date) {
            $iso = Carbon::parse($date)->toDateString();
            OfficeWorkDay::query()->updateOrCreate(
                [
                    'office_profile_id' => $profile->id,
                    'work_date' => $iso,
                ],
                [
                    'starts_at' => null,
                    'ends_at' => null,
                    'hours' => $hours,
                    'location' => OfficeWorkLocation::Leave->value,
                    'notes' => $request->notes,
                ]
            );
        }
    }

    private function reject(OfficeLeaveRequest $request, User $actor, string $note): void
    {
        $this->releaseOccupancy($request);
        $from = $request->status;
        $request->update([
            'status' => OfficeLeaveRequestStatus::Rejected,
            'current_approver_id' => null,
            'decision_note' => trim($note) !== '' ? trim($note) : null,
            'decided_at' => now(),
            'decided_by' => $actor->id,
        ]);
        $this->recordEvent($request, $from, OfficeLeaveRequestStatus::Rejected, $actor, 'Odrzucono wniosek');
    }

    private function openApprovalCards(OfficeLeaveRequest $request): void
    {
        $request->loadMissing('user');
        $firstId = null;

        foreach ($request->currentStepApproverIds() as $approverId) {
            $approval = ApprovalRequest::query()->create([
                'name' => $request->approvalTitle(),
                'description' => $this->approvalDescription($request),
                'approver_id' => $approverId,
                'created_by' => $request->user_id,
                'office_leave_request_id' => $request->id,
                'category' => 'Urlop',
                'due_at' => $request->starts_on,
            ]);
            $firstId ??= $approval->id;
        }

        $request->update(['current_approval_id' => $firstId]);
    }

    private function refreshApprovalCard(OfficeLeaveRequest $request): void
    {
        $request->approvals()
            ->whereNull('decision')
            ->get()
            ->each(function (ApprovalRequest $approval) use ($request) {
                $approval->update([
                    'name' => $request->approvalTitle(),
                    'description' => $this->approvalDescription($request),
                    'due_at' => $request->starts_on,
                ]);
            });
    }

    private function approvalBelongsToCurrentStep(OfficeLeaveRequest $request, ApprovalRequest $approval): bool
    {
        if ((int) $approval->office_leave_request_id !== (int) $request->id || $approval->isDecided()) {
            return false;
        }

        return in_array((int) $approval->approver_id, $request->currentStepApproverIds(), true);
    }

    private function closeSiblingApprovals(
        OfficeLeaveRequest $request,
        ApprovalRequest $decided,
        ApprovalDecision $decision,
        User $actor,
    ): void {
        $request->approvals()
            ->whereNull('decision')
            ->where('id', '!=', $decided->id)
            ->get()
            ->each(function (ApprovalRequest $sibling) use ($decision, $actor) {
                $sibling->forceFill([
                    'decision' => $decision,
                    'decided_at' => now(),
                    'decided_by' => $actor->id,
                ])->save();
            });
    }

    private function approvalDescription(OfficeLeaveRequest $request): string
    {
        $lines = [
            'Typ: '.$request->type->label(),
            'Termin: '.$request->rangeLabel(),
            'Dni robocze: '.$request->days_count,
        ];
        if (filled($request->notes)) {
            $lines[] = 'Uwagi: '.$request->notes;
        }

        return implode("\n", $lines);
    }

    /**
     * @param  list<string>  $dates
     */
    private function replaceDays(OfficeLeaveRequest $request, array $dates, bool $consumesBalance): void
    {
        OfficeLeaveRequestDay::query()->where('office_leave_request_id', $request->id)->delete();
        $now = now();
        $rows = [];
        foreach ($dates as $date) {
            $rows[] = [
                'office_leave_request_id' => $request->id,
                'work_date' => $date,
                'consumes_balance' => $consumesBalance,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        OfficeLeaveRequestDay::query()->insert($rows);
    }

    /**
     * @param  list<string>  $dates
     */
    private function occupy(OfficeProfile $profile, OfficeLeaveRequest $request, array $dates): void
    {
        try {
            foreach ($dates as $date) {
                OfficeLeaveOccupancy::query()->create([
                    'office_profile_id' => $profile->id,
                    'work_date' => $date,
                    'office_leave_request_id' => $request->id,
                ]);
            }
        } catch (QueryException $e) {
            throw ValidationException::withMessages([
                'starts_on' => 'Te dni są już zajęte innym wnioskiem urlopowym.',
            ]);
        }
    }

    private function releaseOccupancy(OfficeLeaveRequest $request): void
    {
        OfficeLeaveOccupancy::query()->where('office_leave_request_id', $request->id)->delete();
    }

    /**
     * @param  list<string>  $dates
     */
    private function assertNoConflicts(OfficeProfile $profile, array $dates): void
    {
        $taken = OfficeLeaveOccupancy::query()
            ->where('office_profile_id', $profile->id)
            ->whereIn('work_date', $dates)
            ->lockForUpdate()
            ->pluck('work_date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->all();

        $gridLeave = OfficeWorkDay::query()
            ->where('office_profile_id', $profile->id)
            ->where('location', OfficeWorkLocation::Leave->value)
            ->whereIn('work_date', $dates)
            ->pluck('work_date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->all();

        $conflict = array_values(array_unique(array_merge($taken, $gridLeave)));
        if ($conflict !== []) {
            throw ValidationException::withMessages([
                'starts_on' => 'Konflikt dat: '.implode(', ', array_map(
                    fn (string $iso) => Carbon::parse($iso)->format('d.m.Y'),
                    $conflict
                )).'.',
            ]);
        }
    }

    /**
     * @param  list<string>  $dates
     */
    private function assertBalance(OfficeProfile $profile, OfficeLeaveType $type, array $dates, ?int $ignoreRequestId = null): void
    {
        if (! $type->consumesBalance()) {
            return;
        }

        $byYear = [];
        foreach ($dates as $date) {
            $year = (int) substr($date, 0, 4);
            $byYear[$year] = ($byYear[$year] ?? 0) + 1;
        }

        foreach ($byYear as $year => $needed) {
            $summary = $this->balance->forProfile($profile, $year, $ignoreRequestId);
            if ($needed > (int) $summary['remaining']) {
                throw ValidationException::withMessages([
                    'starts_on' => 'Za mało dni urlopu w '.$year.': potrzeba '.$needed.', dostępne '.$summary['remaining'].'.',
                ]);
            }
        }
    }

    private function lockProfile(OfficeProfile $profile): void
    {
        OfficeProfile::query()->whereKey($profile->id)->lockForUpdate()->first();
    }

    private function recordEvent(
        OfficeLeaveRequest $request,
        ?OfficeLeaveRequestStatus $from,
        OfficeLeaveRequestStatus $to,
        ?User $actor,
        string $note,
    ): void {
        OfficeLeaveRequestEvent::query()->create([
            'office_leave_request_id' => $request->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actor?->id,
            'note' => $note,
        ]);
    }
}
