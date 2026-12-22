<?php

namespace Tests\Feature;

use App\Enums\PayrollStatus;
use App\Models\Advance;
use App\Models\CostEntry;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\Role;
use App\Models\TimeLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollAdvanceCostRemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_payroll_gets_project_mpk_when_employee_had_one_project_in_period(): void
    {
        $employee = Employee::factory()->create();
        $project = Project::factory()->create(['name' => 'Kadłub A']);
        $assignment = ProjectAssignment::factory()->create([
            'employee_id' => $employee->id,
            'project_id' => $project->id,
            'role_id' => Role::factory()->create()->id,
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
        ]);
        TimeLog::factory()->create([
            'project_assignment_id' => $assignment->id,
            'start_time' => '2026-10-12 08:00:00',
            'end_time' => '2026-10-12 16:00:00',
            'hours_worked' => 8,
        ]);

        $payroll = Payroll::create([
            'employee_id' => $employee->id,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'hours_amount' => 1000,
            'adjustments_amount' => 0,
            'total_amount' => 1000,
            'currency' => 'PLN',
            'status' => PayrollStatus::PAID,
        ]);

        $entry = CostEntry::query()
            ->where('source_type', CostEntry::SOURCE_PAYROLL)
            ->where('source_id', $payroll->id)
            ->firstOrFail();

        $this->assertSame('labor.payroll', $entry->category);
        $this->assertSame(CostEntry::MPK_PROJECT, $entry->mpk_type);
        $this->assertSame($project->id, $entry->mpk_id);
        $this->assertDatabaseHas('cost_entry_concerns', [
            'cost_entry_id' => $entry->id,
            'concernable_type' => 'employee',
            'concernable_id' => $employee->id,
        ]);
        $this->assertDatabaseHas('cost_entry_concerns', [
            'cost_entry_id' => $entry->id,
            'concernable_type' => 'project',
            'concernable_id' => $project->id,
        ]);
        $this->assertDatabaseHas('cost_entry_concerns', [
            'cost_entry_id' => $entry->id,
            'concernable_type' => 'payroll',
            'concernable_id' => $payroll->id,
        ]);
    }

    public function test_paid_payroll_leaves_mpk_empty_when_employee_had_two_projects(): void
    {
        $employee = Employee::factory()->create();
        $roleId = Role::factory()->create()->id;

        foreach (['Projekt A', 'Projekt B'] as $index => $name) {
            $project = Project::factory()->create(['name' => $name]);
            $assignment = ProjectAssignment::factory()->create([
                'employee_id' => $employee->id,
                'project_id' => $project->id,
                'role_id' => $roleId,
                'start_date' => '2026-10-01',
                'end_date' => '2026-10-31',
            ]);
            TimeLog::factory()->create([
                'project_assignment_id' => $assignment->id,
                'start_time' => '2026-10-'.(10 + $index).' 08:00:00',
                'end_time' => '2026-10-'.(10 + $index).' 16:00:00',
                'hours_worked' => 8,
            ]);
        }

        $payroll = Payroll::create([
            'employee_id' => $employee->id,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'hours_amount' => 1000,
            'adjustments_amount' => 0,
            'total_amount' => 1000,
            'currency' => 'PLN',
            'status' => PayrollStatus::PAID,
        ]);

        $entry = CostEntry::query()
            ->where('source_type', CostEntry::SOURCE_PAYROLL)
            ->where('source_id', $payroll->id)
            ->firstOrFail();

        $this->assertNull($entry->mpk_type);
        $this->assertNull($entry->mpk_id);
        $this->assertDatabaseMissing('cost_entry_concerns', [
            'cost_entry_id' => $entry->id,
            'concernable_type' => 'project',
        ]);
    }

    public function test_advance_concerns_include_employee_advance_number_and_payroll_number(): void
    {
        $employee = Employee::factory()->create();
        $payroll = Payroll::create([
            'employee_id' => $employee->id,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'hours_amount' => 1000,
            'adjustments_amount' => 0,
            'total_amount' => 1000,
            'currency' => 'PLN',
            'status' => PayrollStatus::APPROVED,
        ]);
        $advance = Advance::create([
            'employee_id' => $employee->id,
            'payroll_id' => $payroll->id,
            'amount' => 200,
            'currency' => 'PLN',
            'date' => '2026-10-08',
            'is_interest_bearing' => false,
        ]);

        $entry = CostEntry::query()
            ->where('source_type', CostEntry::SOURCE_ADVANCE)
            ->where('source_id', $advance->id)
            ->firstOrFail();

        $this->assertSame('labor.advance', $entry->category);
        $this->assertSame('employee', $entry->concernable_type);
        $this->assertDatabaseHas('cost_entry_concerns', [
            'cost_entry_id' => $entry->id,
            'concernable_type' => 'employee',
            'concernable_id' => $employee->id,
        ]);
        $this->assertDatabaseHas('cost_entry_concerns', [
            'cost_entry_id' => $entry->id,
            'concernable_type' => 'advance',
            'concernable_id' => $advance->id,
        ]);
        $this->assertDatabaseHas('cost_entry_concerns', [
            'cost_entry_id' => $entry->id,
            'concernable_type' => 'payroll',
            'concernable_id' => $payroll->id,
        ]);

        $entry->load('concerns.concernable');
        $labels = collect($entry->concernItems())->pluck('label')->all();
        $this->assertContains('Zaliczka #'.$advance->id, $labels);
        $this->assertContains('Wypłata #'.$payroll->id, $labels);
    }
}
