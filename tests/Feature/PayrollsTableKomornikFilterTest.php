<?php

namespace Tests\Feature;

use App\Enums\PayrollStatus;
use App\Livewire\PayrollsTable;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PayrollsTableKomornikFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $user = User::factory()->create();
        $adminRole = \Spatie\Permission\Models\Role::where('name', 'administrator')->first();
        if ($adminRole) {
            $user->assignRole($adminRole);
        }
        $this->actingAs($user);
    }

    public function test_komornik_filter_keeps_garnished_employees_only(): void
    {
        $with = Employee::factory()->create([
            'first_name' => 'Z',
            'last_name' => 'Komornikiem',
            'has_komornik' => true,
        ]);
        $without = Employee::factory()->create([
            'first_name' => 'Bez',
            'last_name' => 'Komornika',
            'has_komornik' => false,
        ]);

        $this->payrollFor($with);
        $this->payrollFor($without);

        Livewire::test(PayrollsTable::class)
            ->assertSee('Z Komornikiem')
            ->assertSee('Bez Komornika')
            ->set('komornikFilter', 'yes')
            ->assertSee('Z Komornikiem')
            ->assertDontSee('Bez Komornika')
            ->set('komornikFilter', 'no')
            ->assertSee('Bez Komornika')
            ->assertDontSee('Z Komornikiem');
    }

    public function test_month_filter_keeps_payrolls_overlapping_that_month(): void
    {
        $september = Employee::factory()->create(['first_name' => 'Ala', 'last_name' => 'Wrzesien']);
        $october = Employee::factory()->create(['first_name' => 'Olek', 'last_name' => 'Pazdziernik']);

        $this->payrollFor($september, '2026-09-01', '2026-09-30');
        $this->payrollFor($october, '2026-10-01', '2026-10-31');

        Livewire::test(PayrollsTable::class)
            ->assertSee('Ala Wrzesien')
            ->assertSee('Olek Pazdziernik')
            ->assertSee('Rozliczenie zbiorowe')
            ->assertSee('Miesiąc')
            ->assertDontSee('Data od')
            ->assertDontSee('Data do')
            ->set('periodMonth', '2026-09')
            ->assertSee('Ala Wrzesien')
            ->assertDontSee('Olek Pazdziernik');
    }

    private function payrollFor(Employee $employee, string $start = '2026-09-01', string $end = '2026-09-30'): Payroll
    {
        return Payroll::query()->create([
            'employee_id' => $employee->id,
            'period_start' => $start,
            'period_end' => $end,
            'hours_amount' => 0,
            'adjustments_amount' => 0,
            'total_amount' => 0,
            'currency' => 'PLN',
            'status' => PayrollStatus::DRAFT,
        ]);
    }
}
