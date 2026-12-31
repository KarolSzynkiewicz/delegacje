<?php

namespace Tests\Feature;

use App\Enums\PayrollStatus;
use App\Livewire\PayrollsTable;
use App\Models\Employee;
use App\Models\EmployeeRate;
use App\Models\Payroll;
use App\Models\ProjectAssignment;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PayrollPeriodPresentationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $this->user = User::factory()->create();
        $adminRole = \Spatie\Permission\Models\Role::where('name', 'administrator')->first();
        if ($adminRole) {
            $this->user->assignRole($adminRole);
        }
        $this->actingAs($this->user);
    }

    public function test_full_month_payroll_shows_month_name_and_status_icon(): void
    {
        $employee = Employee::factory()->create([
            'first_name' => 'Anna',
            'last_name' => 'Nowak',
        ]);

        Payroll::query()->create([
            'employee_id' => $employee->id,
            'period_start' => '2026-02-01',
            'period_end' => '2026-02-28',
            'hours_amount' => 0,
            'adjustments_amount' => 0,
            'total_amount' => 0,
            'currency' => 'PLN',
            'status' => PayrollStatus::ISSUED,
        ]);

        Livewire::test(PayrollsTable::class)
            ->assertSee('Luty 2026')
            ->assertSee('01.02.2026 – 28.02.2026')
            ->assertSee('bi-file-earmark-text', false)
            ->assertSee('Wystawiony')
            ->assertDontSee('01-02-2026');
    }

    public function test_partial_period_keeps_the_date_range(): void
    {
        $employee = Employee::factory()->create();

        Payroll::query()->create([
            'employee_id' => $employee->id,
            'period_start' => '2026-02-10',
            'period_end' => '2026-02-20',
            'hours_amount' => 0,
            'adjustments_amount' => 0,
            'total_amount' => 0,
            'currency' => 'PLN',
            'status' => PayrollStatus::DRAFT,
        ]);

        Livewire::test(PayrollsTable::class)
            ->assertSee('10.02.2026 – 20.02.2026')
            ->assertDontSee('Luty 2026');
    }

    public function test_batch_generator_turns_a_month_into_full_period_dates(): void
    {
        $assignment = ProjectAssignment::factory()->create();
        $employee = $assignment->employee;

        EmployeeRate::query()->create([
            'employee_id' => $employee->id,
            'start_date' => '2026-02-01',
            'end_date' => null,
            'amount' => 100,
            'currency' => 'PLN',
        ]);

        TimeLog::factory()->create([
            'project_assignment_id' => $assignment->id,
            'start_time' => Carbon::parse('2026-02-10 08:00:00'),
            'end_time' => Carbon::parse('2026-02-10 16:00:00'),
            'hours_worked' => 8,
        ]);

        $this->get(route('payrolls.generate-batch'))
            ->assertOk()
            ->assertSee('name="month"', false)
            ->assertDontSee('name="period_start"', false);

        $this->post(route('payrolls.generate-batch.store'), [
            'month' => '2026-02',
        ])->assertRedirect(route('payrolls.index'));

        $payroll = Payroll::query()->where('employee_id', $employee->id)->sole();

        $this->assertSame('2026-02-01', $payroll->period_start->toDateString());
        $this->assertSame('2026-02-28', $payroll->period_end->toDateString());
    }

    public function test_leap_february_uses_the_twenty_ninth(): void
    {
        $this->assertSame(['2028-02-01', '2028-02-29'], Payroll::monthBounds('2028-02'));
        $this->assertSame(['2026-04-01', '2026-04-30'], Payroll::monthBounds('2026-04'));
    }
}
