<?php

namespace Tests\Feature;

use App\Enums\PayrollStatus;
use App\Models\Advance;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\Employee;
use App\Models\EmployeeBankAccount;
use App\Models\Payroll;
use App\Services\CostMatchingService;
use App\Services\CostRegistryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollAdvanceCostRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_payroll_syncs_into_cost_registry_and_unpaid_removes_it(): void
    {
        $employee = Employee::factory()->create(['first_name' => 'Anna', 'last_name' => 'Kowalska']);

        $payroll = Payroll::create([
            'employee_id' => $employee->id,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'hours_amount' => 4200,
            'adjustments_amount' => -200,
            'total_amount' => 4000,
            'currency' => 'PLN',
            'status' => PayrollStatus::APPROVED,
        ]);

        $this->assertNull(app(CostRegistryService::class)->syncFor($payroll));
        $this->assertSame(0, CostEntry::query()->where('source_type', 'payroll')->count());

        $payroll->update(['status' => PayrollStatus::PAID]);

        $entry = CostEntry::query()->where('source_type', 'payroll')->where('source_id', $payroll->id)->sole();
        $this->assertSame('labor.payroll', $entry->category);
        $this->assertSame('employee', $entry->concernable_type);
        $this->assertSame($employee->id, (int) $entry->concernable_id);
        $this->assertNull($entry->mpk_type);
        $this->assertSame(4000.0, (float) $entry->amount);
        $this->assertSame('PLN', $entry->currency);
        $this->assertSame(2026, $entry->period_year);
        $this->assertSame(10, $entry->period_month);
        $this->assertStringContainsString('Anna Kowalska', $entry->name);

        $payroll->update(['status' => PayrollStatus::APPROVED]);
        $this->assertSame(0, CostEntry::query()->where('source_type', 'payroll')->count());
    }

    public function test_advance_syncs_into_cost_registry_on_create(): void
    {
        $employee = Employee::factory()->create(['first_name' => 'Jan', 'last_name' => 'Nowak']);

        $advance = Advance::create([
            'employee_id' => $employee->id,
            'amount' => 500,
            'currency' => 'EUR',
            'date' => '2026-10-12',
            'is_interest_bearing' => false,
            'notes' => 'Na start',
        ]);

        $entry = CostEntry::query()->where('source_type', 'advance')->where('source_id', $advance->id)->sole();
        $this->assertSame('labor.advance', $entry->category);
        $this->assertSame('employee', $entry->concernable_type);
        $this->assertSame($employee->id, (int) $entry->concernable_id);
        $this->assertSame(500.0, (float) $entry->amount);
        $this->assertSame('EUR', $entry->currency);
        $this->assertStringContainsString('Jan Nowak', $entry->name);

        $advance->delete();
        $this->assertSame(0, CostEntry::query()->where('source_type', 'advance')->count());
    }

    public function test_suggest_costs_boosts_payroll_by_employee_iban_and_name(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => '5265877635']);
        $employee = Employee::factory()->create(['first_name' => 'Piotr', 'last_name' => 'Zieliński']);
        EmployeeBankAccount::create([
            'employee_id' => $employee->id,
            'account_number' => 'PL61109010140000071219812874',
            'start_date' => now()->subYear(),
            'end_date' => null,
        ]);

        $payroll = Payroll::create([
            'employee_id' => $employee->id,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'hours_amount' => 3200,
            'adjustments_amount' => 0,
            'total_amount' => 3200,
            'currency' => 'PLN',
            'status' => PayrollStatus::PAID,
        ]);

        $entry = CostEntry::query()->where('source_type', 'payroll')->where('source_id', $payroll->id)->sole();

        $account = BankAccount::create([
            'company_id' => $company->id,
            'name' => 'Rachunek firmowy',
            'account_identification' => 'PL60102010260000000201673040',
            'iban' => 'PL60102010260000000201673040',
            'currency' => 'PLN',
        ]);
        $import = BankStatementImport::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'format' => 'mt940',
            'content_sha256' => hash('sha256', uniqid('import', true)),
            'transaction_count' => 1,
            'created_count' => 1,
            'status' => 'imported',
            'imported_at' => now(),
            'currency' => 'PLN',
        ]);

        $tx = BankTransaction::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'bank_statement_import_id' => $import->id,
            'value_date' => '2026-10-28',
            'entry_date' => '2026-10-28',
            'amount' => 3200,
            'currency' => 'PLN',
            'debit_credit' => BankTransaction::DEBIT,
            'information' => 'Wypłata Piotr Zieliński',
            'counterparty_name' => 'Piotr Zieliński',
            'counterparty_iban' => 'PL61109010140000071219812874',
            'category' => 'labor.payroll',
            'period_year' => 2026,
            'period_month' => 10,
            'fingerprint' => hash('sha256', uniqid('tx', true)),
        ]);

        $suggestions = app(CostMatchingService::class)->suggestCosts($tx, 5);

        $this->assertTrue($suggestions->contains(fn (CostEntry $e) => $e->id === $entry->id));
        $this->assertSame($entry->id, $suggestions->first()->id);
    }
}
