<?php

namespace Tests\Feature;

use App\Enums\OfficeLeaveApprovalMode;
use App\Enums\OfficeLeaveRequestStatus;
use App\Enums\OfficeWorkLocation;
use App\Enums\WorkItemType;
use App\Models\ApprovalRequest;
use App\Models\Department;
use App\Models\OfficeLeavePolicy;
use App\Models\OfficeLeaveRequest;
use App\Models\OfficeProfile;
use App\Models\OfficeWorkDay;
use App\Models\Organization;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\OfficeLeaveBalanceService;
use App\Services\OfficeLeaveRequestService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OfficeLeaveRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    private User $manager;

    private User $ceo;

    private OfficeProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);

        $adminRole = \Spatie\Permission\Models\Role::where('name', 'administrator')->first();

        $this->employee = User::factory()->create(['name' => 'Ewa Urlop']);
        $this->manager = User::factory()->create(['name' => 'Marek Kierownik']);
        $this->ceo = User::factory()->create(['name' => 'Celina CEO']);
        foreach ([$this->employee, $this->manager, $this->ceo] as $user) {
            if ($adminRole) {
                $user->assignRole($adminRole);
            }
        }

        $this->profile = OfficeProfile::factory()->create([
            'user_id' => $this->employee->id,
            'annual_leave_days' => 20,
            'is_active' => true,
        ]);

        $department = Department::query()->create([
            'name' => 'Biuro',
            'slug' => 'biuro-urlop',
            'head_user_id' => $this->manager->id,
            'sort_order' => 1,
        ]);
        $department->members()->attach($this->employee->id);

        Organization::current()->update(['ceo_user_id' => $this->ceo->id]);
        OfficeLeavePolicy::current()->update([
            'approval_mode' => OfficeLeaveApprovalMode::Manager,
            'department_id' => null,
            'approval_steps' => [
                ['roles' => [['type' => 'manager', 'department_id' => null]]],
            ],
        ]);
    }

    public function test_profile_shows_leave_request_action(): void
    {
        $this->actingAs($this->employee)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Wnioskuj o urlop');
    }

    public function test_submit_creates_pending_request_and_approval_card_in_tasks(): void
    {
        [$start, $end] = $this->weekdayRange(3);

        $this->actingAs($this->employee)
            ->post(route('mine.leave.store'), [
                'type' => 'annual',
                'starts_on' => $start,
                'ends_on' => $end,
                'notes' => 'Wyjazd',
            ])
            ->assertRedirect();

        $leave = OfficeLeaveRequest::query()->first();
        $this->assertNotNull($leave);
        $this->assertSame(OfficeLeaveRequestStatus::Pending, $leave->status);
        $this->assertSame(3, $leave->days_count);

        $approval = ApprovalRequest::query()->find($leave->current_approval_id);
        $this->assertNotNull($approval);
        $this->assertSame($this->manager->id, (int) $approval->approver_id);
        $this->assertSame($leave->id, (int) $approval->office_leave_request_id);
        $this->assertNull($approval->decision);

        $item = WorkItem::query()
            ->where('source_type', $approval->getMorphClass())
            ->where('source_id', $approval->id)
            ->first();
        $this->assertNotNull($item);
        $this->assertSame(WorkItemType::Approval, $item->type);
        $this->assertSame($this->manager->id, (int) $item->assignee_id);

        $this->assertDatabaseMissing('office_work_days', [
            'office_profile_id' => $this->profile->id,
            'work_date' => $start,
            'location' => OfficeWorkLocation::Leave->value,
        ]);

        $balance = app(OfficeLeaveBalanceService::class)->forProfile($this->profile->fresh());
        $this->assertSame(3, $balance['pending']);
        $this->assertSame(17, $balance['remaining']);
        $this->assertSame(0, $balance['used']);

        $this->actingAs($this->manager)
            ->get(route('approval-requests.show', $approval))
            ->assertOk()
            ->assertSee('Wniosek urlopowy')
            ->assertSee('Ścieżka zatwierdzenia')
            ->assertSee('Wypoczynkowy')
            ->assertSee('Bezpośredni przełożony')
            ->assertSee('Zatwierdź')
            ->assertSee('Odrzuć');
    }

    public function test_approval_writes_leave_to_grid_and_rejection_releases_balance(): void
    {
        [$start, $end] = $this->weekdayRange(2);
        $leave = app(OfficeLeaveRequestService::class)->submit($this->employee, [
            'type' => 'annual',
            'starts_on' => $start,
            'ends_on' => $end,
        ]);

        $this->actingAs($this->manager)
            ->post(route('approval-requests.decide', $leave->currentApproval), [
                'decision' => 'approved',
                'comment' => 'OK',
            ])
            ->assertRedirect();

        $leave->refresh();
        $this->assertSame(OfficeLeaveRequestStatus::Approved, $leave->status);
        $this->assertSame(2, OfficeWorkDay::query()
            ->where('office_profile_id', $this->profile->id)
            ->where('location', OfficeWorkLocation::Leave->value)
            ->count());

        $balance = app(OfficeLeaveBalanceService::class)->forProfile($this->profile->fresh());
        $this->assertSame(2, $balance['used']);
        $this->assertSame(0, $balance['pending']);
        $this->assertSame(18, $balance['remaining']);

        [$start2, $end2] = $this->weekdayRange(1, 10);
        $second = app(OfficeLeaveRequestService::class)->submit($this->employee->fresh(), [
            'type' => 'annual',
            'starts_on' => $start2,
            'ends_on' => $end2,
        ]);

        $this->actingAs($this->manager)
            ->post(route('approval-requests.decide', $second->currentApproval), [
                'decision' => 'rejected',
            ])
            ->assertRedirect();

        $second->refresh();
        $this->assertSame(OfficeLeaveRequestStatus::Rejected, $second->status);
        $balance = app(OfficeLeaveBalanceService::class)->forProfile($this->profile->fresh());
        $this->assertSame(2, $balance['used']);
        $this->assertSame(0, $balance['pending']);
        $this->assertSame(18, $balance['remaining']);
    }

    public function test_overlapping_request_is_rejected_and_pending_dates_can_be_moved_atomically(): void
    {
        [$start, $end] = $this->weekdayRange(2);
        $leave = app(OfficeLeaveRequestService::class)->submit($this->employee, [
            'type' => 'annual',
            'starts_on' => $start,
            'ends_on' => $end,
        ]);

        try {
            app(OfficeLeaveRequestService::class)->submit($this->employee->fresh(), [
                'type' => 'annual',
                'starts_on' => $start,
                'ends_on' => $end,
            ]);
            $this->fail('Oczekiwano konfliktu dat.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        [$newStart, $newEnd] = $this->weekdayRange(2, 12);
        app(OfficeLeaveRequestService::class)->updatePending($leave, $this->employee, [
            'type' => 'annual',
            'starts_on' => $newStart,
            'ends_on' => $newEnd,
        ]);

        $leave->refresh();
        $this->assertSame($newStart, $leave->starts_on->toDateString());
        $this->assertDatabaseMissing('office_leave_occupancies', [
            'office_profile_id' => $this->profile->id,
            'work_date' => $start,
        ]);
        $this->assertDatabaseHas('office_leave_occupancies', [
            'office_profile_id' => $this->profile->id,
            'work_date' => $newStart,
        ]);
    }

    public function test_sequential_policy_creates_second_approval_card_for_ceo(): void
    {
        OfficeLeavePolicy::current()->update([
            'approval_mode' => OfficeLeaveApprovalMode::Sequential,
            'approval_steps' => [
                ['roles' => [['type' => 'manager', 'department_id' => null]]],
                ['roles' => [['type' => 'ceo', 'department_id' => null]]],
            ],
        ]);

        [$start, $end] = $this->weekdayRange(1);
        $leave = app(OfficeLeaveRequestService::class)->submit($this->employee, [
            'type' => 'annual',
            'starts_on' => $start,
            'ends_on' => $end,
        ]);

        $first = $leave->currentApproval;
        $this->assertSame($this->manager->id, (int) $first->approver_id);

        $this->actingAs($this->manager)
            ->post(route('approval-requests.decide', $first), ['decision' => 'approved'])
            ->assertRedirect();

        $leave->refresh();
        $this->assertSame(OfficeLeaveRequestStatus::Pending, $leave->status);
        $second = $leave->currentApproval;
        $this->assertNotNull($second);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame($this->ceo->id, (int) $second->approver_id);

        $item = WorkItem::query()
            ->where('source_type', $second->getMorphClass())
            ->where('source_id', $second->id)
            ->first();
        $this->assertNotNull($item);
        $this->assertSame(WorkItemType::Approval, $item->type);

        $this->actingAs($this->ceo)
            ->post(route('approval-requests.decide', $second), ['decision' => 'approved'])
            ->assertRedirect();

        $this->assertSame(OfficeLeaveRequestStatus::Approved, $leave->fresh()->status);
    }

    public function test_and_chain_requires_manager_then_ceo(): void
    {
        OfficeLeavePolicy::current()->update([
            'approval_steps' => [
                ['roles' => [['type' => 'manager', 'department_id' => null]]],
                ['roles' => [['type' => 'ceo', 'department_id' => null]]],
            ],
        ]);

        [$start, $end] = $this->weekdayRange(1);
        $leave = app(OfficeLeaveRequestService::class)->submit($this->employee, [
            'type' => 'annual',
            'starts_on' => $start,
            'ends_on' => $end,
        ]);

        $this->assertSame([[$this->manager->id], [$this->ceo->id]], $leave->approvalSteps());

        $this->actingAs($this->manager)
            ->post(route('approval-requests.decide', $leave->currentApproval), ['decision' => 'approved'])
            ->assertRedirect();

        $leave->refresh();
        $this->assertSame(OfficeLeaveRequestStatus::Pending, $leave->status);
        $this->assertSame($this->ceo->id, (int) $leave->current_approver_id);
    }

    public function test_or_step_lets_either_person_approve_and_closes_the_other_card(): void
    {
        OfficeLeavePolicy::current()->update([
            'approval_steps' => [
                ['roles' => [
                    ['type' => 'manager', 'department_id' => null],
                    ['type' => 'ceo', 'department_id' => null],
                ]],
            ],
        ]);

        [$start, $end] = $this->weekdayRange(1);
        $leave = app(OfficeLeaveRequestService::class)->submit($this->employee, [
            'type' => 'annual',
            'starts_on' => $start,
            'ends_on' => $end,
        ]);

        $this->assertSame([[$this->manager->id, $this->ceo->id]], $leave->approvalSteps());
        $this->assertSame(2, ApprovalRequest::query()->where('office_leave_request_id', $leave->id)->count());

        $ceoCard = ApprovalRequest::query()
            ->where('office_leave_request_id', $leave->id)
            ->where('approver_id', $this->ceo->id)
            ->first();
        $this->assertNotNull($ceoCard);

        $this->actingAs($this->ceo)
            ->post(route('approval-requests.decide', $ceoCard), ['decision' => 'approved'])
            ->assertRedirect();

        $leave->refresh();
        $this->assertSame(OfficeLeaveRequestStatus::Approved, $leave->status);
        $this->assertSame(0, ApprovalRequest::query()
            ->where('office_leave_request_id', $leave->id)
            ->whereNull('decision')
            ->count());
    }

    public function test_same_person_is_not_asked_twice_when_manager_is_also_ceo(): void
    {
        Organization::current()->update(['ceo_user_id' => $this->manager->id]);
        OfficeLeavePolicy::current()->update([
            'approval_steps' => [
                ['roles' => [['type' => 'manager', 'department_id' => null]]],
                ['roles' => [['type' => 'ceo', 'department_id' => null]]],
            ],
        ]);

        [$start, $end] = $this->weekdayRange(1);
        $leave = app(OfficeLeaveRequestService::class)->submit($this->employee, [
            'type' => 'annual',
            'starts_on' => $start,
            'ends_on' => $end,
        ]);

        $this->assertSame([[$this->manager->id]], $leave->approvalSteps());
        $this->assertSame(1, ApprovalRequest::query()->where('office_leave_request_id', $leave->id)->count());

        $this->actingAs($this->manager)
            ->post(route('approval-requests.decide', $leave->currentApproval), ['decision' => 'approved'])
            ->assertRedirect();

        $this->assertSame(OfficeLeaveRequestStatus::Approved, $leave->fresh()->status);
    }

    public function test_department_head_who_is_also_the_manager_approves_once(): void
    {
        $department = Department::query()->where('slug', 'biuro-urlop')->firstOrFail();
        OfficeLeavePolicy::current()->update([
            'approval_steps' => [
                ['roles' => [['type' => 'manager', 'department_id' => null]]],
                ['roles' => [['type' => 'department_head', 'department_id' => $department->id]]],
            ],
        ]);

        [$start, $end] = $this->weekdayRange(1);
        $leave = app(OfficeLeaveRequestService::class)->submit($this->employee, [
            'type' => 'annual',
            'starts_on' => $start,
            'ends_on' => $end,
        ]);

        $this->assertSame([[$this->manager->id]], $leave->approvalSteps());
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function weekdayRange(int $days, int $skipWeekdays = 0): array
    {
        $cursor = Carbon::create((int) now()->year, 6, 1)->startOfDay();
        while ($cursor->isWeekend()) {
            $cursor->addDay();
        }
        while ($skipWeekdays > 0) {
            $cursor->addDay();
            if (! $cursor->isWeekend()) {
                $skipWeekdays--;
            }
        }
        while ($cursor->isWeekend()) {
            $cursor->addDay();
        }

        $start = $cursor->copy();
        $end = $cursor->copy();
        $counted = 1;
        while ($counted < $days) {
            $end->addDay();
            if (! $end->isWeekend()) {
                $counted++;
            }
        }

        return [$start->toDateString(), $end->toDateString()];
    }
}
