<?php

namespace Tests\Feature;

use App\Livewire\BankTransactionClassification;
use App\Livewire\BankTransactionsTable;
use App\Livewire\CostRegistryTable;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Services\CostConcernSync;
use App\Services\CostMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BankTransactionConcernTagsTest extends TestCase
{
    use RefreshDatabase;

    public function test_linked_cost_hides_add_from_registry_and_copies_all_tags(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Tags Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, 120.50, '2026-12-10', 'Wyplata');
        $employee = Employee::factory()->create(['first_name' => 'Ihor', 'last_name' => 'Baran']);
        $project = Project::factory()->create(['name' => 'Kadlub']);
        $entry = CostEntry::create([
            'company_id' => $company->id,
            'name' => 'Payroll: Ihor Baran',
            'amount' => 120.50,
            'currency' => 'PLN',
            'incurred_date' => '2026-12-10',
            'period_year' => 2026,
            'period_month' => 12,
            'category' => 'labor.payroll',
            'financially_irrelevant' => false,
        ]);
        app(CostConcernSync::class)->sync($entry, [
            ['employee', $employee->id],
            ['project', $project->id],
        ]);

        app(CostMatchingService::class)->link($tx, null, $entry->fresh('concerns'), 120.50, $admin, confirm: true);

        $tx->refresh()->load('concerns');
        $this->assertSame(
            ['employee:'.$employee->id, 'project:'.$project->id],
            $tx->concerns->map(fn ($c) => $c->concernable_type.':'.$c->concernable_id)->all()
        );

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => '2026-12', 'companyFilter' => (string) $company->id])
            ->assertSee('Payroll: Ihor Baran')
            ->assertDontSee('+ Koszt z rejestru')
            ->assertSee('#Ihor Baran')
            ->assertSee('#Kadlub')
            ->assertDontSee('Dotyczy:');
    }

    public function test_bank_picker_keeps_multiple_tags(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Multi Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, 80, '2026-12-11', 'Paliwo');
        $project = Project::factory()->create(['name' => 'Site A']);
        $employee = Employee::factory()->create(['first_name' => 'Jan', 'last_name' => 'Kowalski']);

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => '2026-12', 'companyFilter' => (string) $company->id])
            ->call('openConcernablePicker', (string) $tx->id)
            ->call('setConcernablePickerType', 'project')
            ->call('pickConcernable', $project->id)
            ->assertSet('concernablePickerFor', (string) $tx->id)
            ->call('setConcernablePickerType', 'employee')
            ->call('pickConcernable', $employee->id)
            ->call('closeConcernablePicker')
            ->assertSee('#Site A')
            ->assertSee('#Jan Kowalski');

        $tx->refresh()->load('concerns');
        $this->assertCount(2, $tx->concerns);
        $this->assertSame('project', $tx->concernable_type);
        $this->assertSame($project->id, (int) $tx->concernable_id);

        Livewire::actingAs($admin)
            ->test(BankTransactionClassification::class, ['transaction' => $tx])
            ->assertSee('#Site A')
            ->assertSee('#Jan Kowalski');
    }

    public function test_cost_registry_shows_and_edits_multiple_hashtags(): void
    {
        $admin = $this->admin();
        $employee = Employee::factory()->create(['first_name' => 'Ewa', 'last_name' => 'Nowak']);
        $project = Project::factory()->create(['name' => 'Most']);
        $entry = CostEntry::create([
            'name' => 'Bilet',
            'amount' => 40,
            'currency' => 'PLN',
            'incurred_date' => '2026-12-12',
            'period_year' => 2026,
            'period_month' => 12,
            'category' => 'transport.ticket',
            'financially_irrelevant' => false,
        ]);
        app(CostConcernSync::class)->sync($entry, [
            ['employee', $employee->id],
            ['project', $project->id],
        ]);

        Livewire::actingAs($admin)
            ->test(CostRegistryTable::class)
            ->assertSee('#Ewa Nowak')
            ->assertSee('#Most')
            ->call('openConcernablePicker', (string) $entry->id)
            ->call('setConcernablePickerType', 'project')
            ->call('pickConcernable', $project->id)
            ->assertSet('concernablePickerFor', (string) $entry->id);

        $entry->refresh()->load('concerns');
        $this->assertSame(['employee:'.$employee->id], $entry->concerns->map(
            fn ($c) => $c->concernable_type.':'.$c->concernable_id
        )->all());
    }

    private function debit(Company $company, float $amount, string $date, string $info): BankTransaction
    {
        $account = BankAccount::create([
            'company_id' => $company->id,
            'name' => 'Rachunek',
            'account_identification' => 'PL61109010140000071219812874',
            'iban' => 'PL61109010140000071219812874',
            'currency' => 'PLN',
        ]);
        $import = BankStatementImport::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'format' => 'mt940',
            'content_sha256' => hash('sha256', uniqid('', true)),
            'transaction_count' => 1,
            'created_count' => 1,
            'status' => 'imported',
            'imported_at' => now(),
            'currency' => 'PLN',
        ]);
        $carbon = \Carbon\Carbon::parse($date);

        return BankTransaction::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'bank_statement_import_id' => $import->id,
            'value_date' => $date,
            'entry_date' => $date,
            'debit_credit' => 'D',
            'amount' => $amount,
            'currency' => 'PLN',
            'information' => $info,
            'fingerprint' => hash('sha256', uniqid('tx', true)),
            'period_year' => (int) $carbon->format('Y'),
            'period_month' => (int) $carbon->format('n'),
        ]);
    }

    private function admin(): User
    {
        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $user = User::factory()->create();
        $user->assignRole(Role::where('name', 'administrator')->first());

        return $user;
    }
}
