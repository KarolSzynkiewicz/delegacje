<?php

namespace Tests\Feature;

use App\Enums\OfficeLeaveRequestStatus;
use App\Enums\OfficeWorkLocation;
use App\Livewire\OfficeLeavePolicySettings;
use App\Models\Department;
use App\Models\OfficeLeavePolicy;
use App\Models\OfficeLeaveRequest;
use App\Models\OfficeProfile;
use App\Models\OfficeWorkDay;
use App\Models\Organization;
use App\Models\User;
use App\Services\OfficeLeaveApproverResolver;
use App\Services\OfficeLeaveRequestService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class OfficeLeaveApprovalEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    private User $manager;

    private User $ceo;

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

        Organization::current()->update(['ceo_user_id' => $this->ceo->id]);
        OfficeLeavePolicy::current()->update([
            'approval_steps' => [
                ['roles' => [['type' => 'manager', 'department_id' => null]]],
            ],
        ]);
    }

    public function test_missing_department_and_empty_vertical_escalate_to_ceo_with_notice(): void
    {
        $this->profileFor($this->employee);

        $resolved = app(OfficeLeaveApproverResolver::class)->resolve($this->employee);
        $this->assertSame([[$this->ceo->id]], $this->ids($resolved['chain']));
        $this->assertSame('ceo', $resolved['chain'][0][0]['role']);
        $this->assertTrue(collect($resolved['notices'])->contains(
            fn (string $notice) => str_contains($notice, 'nie ma przypisanego działu')
        ));

        $empty = Department::query()->create([
            'name' => 'Pusty pion',
            'slug' => 'pusty-pion',
            'head_user_id' => null,
            'sort_order' => 1,
        ]);
        $empty->members()->attach($this->employee->id);

        $resolved = app(OfficeLeaveApproverResolver::class)->resolve($this->employee->fresh());
        $this->assertSame([[$this->ceo->id]], $this->ids($resolved['chain']));
        $this->assertSame('ceo', $resolved['chain'][0][0]['role']);
        $this->assertTrue(collect($resolved['notices'])->contains(
            fn (string $notice) => str_contains($notice, 'nie ma kierownika')
        ));
    }

    public function test_manager_own_request_goes_to_parent_with_notice_and_second_department_is_used(): void
    {
        $parent = Department::query()->create([
            'name' => 'Pion',
            'slug' => 'pion-urlop',
            'head_user_id' => $this->ceo->id,
            'sort_order' => 1,
        ]);
        $child = Department::query()->create([
            'name' => 'Zespol',
            'slug' => 'zespol-urlop',
            'parent_id' => $parent->id,
            'head_user_id' => $this->manager->id,
            'sort_order' => 2,
        ]);
        $child->members()->attach($this->manager->id);
        $this->profileFor($this->manager);

        $resolved = app(OfficeLeaveApproverResolver::class)->resolve($this->manager);
        $this->assertSame([[$this->ceo->id]], $this->ids($resolved['chain']));
        $this->assertTrue(collect($resolved['notices'])->contains(
            fn (string $notice) => str_contains($notice, 'kierownika działu nadrzędnego')
        ));

        $empty = Department::query()->create([
            'name' => 'Pierwszy pusty',
            'slug' => 'pierwszy-pusty',
            'head_user_id' => null,
            'sort_order' => 1,
        ]);
        $staffed = Department::query()->create([
            'name' => 'Drugi z kierownikiem',
            'slug' => 'drugi-kierownik',
            'head_user_id' => $this->manager->id,
            'sort_order' => 2,
        ]);
        $empty->members()->attach($this->employee->id);
        $staffed->members()->attach($this->employee->id);

        $resolved = app(OfficeLeaveApproverResolver::class)->resolve($this->employee->fresh());
        $this->assertSame([[$this->manager->id]], $this->ids($resolved['chain']));
        $this->assertTrue(collect($resolved['notices'])->contains(
            fn (string $notice) => str_contains($notice, 'Drugi z kierownikiem')
        ));
    }

    public function test_ceo_request_auto_approves_and_selected_head_escalates(): void
    {
        $this->profileFor($this->ceo);
        [$start, $end] = $this->weekdayRange(1);
        $leave = app(OfficeLeaveRequestService::class)->submit($this->ceo, [
            'type' => 'annual',
            'starts_on' => $start,
            'ends_on' => $end,
        ]);

        $this->assertSame(OfficeLeaveRequestStatus::Approved, $leave->status);
        $this->assertSame(0, $leave->approvals()->count());
        $this->assertSame(1, OfficeWorkDay::query()
            ->where('office_profile_id', $leave->office_profile_id)
            ->where('location', OfficeWorkLocation::Leave->value)
            ->count());

        $department = Department::query()->create([
            'name' => 'Kadry',
            'slug' => 'kadry-urlop',
            'head_user_id' => $this->manager->id,
            'sort_order' => 3,
        ]);
        OfficeLeavePolicy::current()->update([
            'approval_steps' => [
                ['roles' => [['type' => 'department_head', 'department_id' => $department->id]]],
            ],
        ]);

        $resolved = app(OfficeLeaveApproverResolver::class)->resolve($this->manager);
        $this->assertSame([[$this->ceo->id]], $this->ids($resolved['chain']));
        $this->assertTrue(collect($resolved['notices'])->contains(
            fn (string $notice) => str_contains($notice, 'eskalowano do CEO')
        ));

        $department->update(['head_user_id' => null]);
        $this->profileFor($this->employee);
        $resolved = app(OfficeLeaveApproverResolver::class)->resolve($this->employee);
        $this->assertSame([[$this->ceo->id]], $this->ids($resolved['chain']));
        $this->assertTrue(collect($resolved['notices'])->contains(
            fn (string $notice) => str_contains($notice, 'nie ma kierownika')
        ));
    }

    public function test_policy_save_blocks_headless_department(): void
    {
        $headless = Department::query()->create([
            'name' => 'Bez obsady',
            'slug' => 'bez-obsady',
            'head_user_id' => null,
            'sort_order' => 4,
        ]);

        $this->actingAs($this->ceo);

        Livewire::test(OfficeLeavePolicySettings::class)
            ->set('steps', [[
                'roles' => [['type' => 'department_head', 'department_id' => $headless->id]],
            ]])
            ->call('savePolicy')
            ->assertHasErrors(['steps.0.roles.0.department_id']);
    }

    public function test_saved_upline_role_is_treated_as_direct_manager(): void
    {
        $department = Department::query()->create([
            'name' => 'Biuro',
            'slug' => 'biuro-upline',
            'head_user_id' => $this->manager->id,
            'sort_order' => 1,
        ]);
        $department->members()->attach($this->employee->id);
        $this->profileFor($this->employee);
        OfficeLeavePolicy::current()->update([
            'approval_steps' => [
                ['roles' => [['type' => 'upline', 'department_id' => null]]],
            ],
        ]);

        $this->assertSame(
            [['roles' => [['type' => 'manager', 'department_id' => null]]]],
            OfficeLeavePolicy::current()->steps()
        );

        $resolved = app(OfficeLeaveApproverResolver::class)->resolve($this->employee);
        $this->assertSame([[$this->manager->id]], $this->ids($resolved['chain']));
        $this->assertSame('manager', $resolved['chain'][0][0]['role']);
    }

    public function test_submit_without_ceo_or_heads_asks_to_configure_them(): void
    {
        Organization::current()->update(['ceo_user_id' => null]);
        $this->profileFor($this->employee);

        try {
            app(OfficeLeaveRequestService::class)->submit($this->employee, [
                'type' => 'annual',
                'starts_on' => $this->weekdayRange(1)[0],
                'ends_on' => $this->weekdayRange(1)[1],
            ]);
            $this->fail('Oczekiwano błędu braku zatwierdzającego.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Ustaw CEO albo kierownika działu', $e->errors()['starts_on'][0]);
        }

        $this->assertSame(0, OfficeLeaveRequest::query()->count());
    }

    private function profileFor(User $user): OfficeProfile
    {
        return OfficeProfile::factory()->create([
            'user_id' => $user->id,
            'annual_leave_days' => 20,
            'is_active' => true,
        ]);
    }

    /**
     * @param  list<list<array{id: int}>>  $chain
     * @return list<list<int>>
     */
    private function ids(array $chain): array
    {
        return array_map(
            fn (array $step) => array_map(fn (array $actor) => $actor['id'], $step),
            $chain
        );
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function weekdayRange(int $days): array
    {
        $cursor = Carbon::create((int) now()->year, 6, 1)->startOfDay();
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
