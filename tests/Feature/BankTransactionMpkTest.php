<?php

namespace Tests\Feature;

use App\Livewire\BankTransactionsTable;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\Project;
use App\Models\User;
use App\Services\CostMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BankTransactionMpkTest extends TestCase
{
    use RefreshDatabase;

    public function test_bank_list_shows_mpk_from_linked_cost_and_from_fleet_category(): void
    {
        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $admin = User::factory()->create();
        $adminRole = Role::where('name', 'administrator')->first();
        if ($adminRole) {
            $admin->assignRole($adminRole);
        }

        $company = Company::create(['name' => 'MPK Bank', 'nip' => '5265877635']);
        $account = BankAccount::create([
            'company_id' => $company->id,
            'name' => 'Rachunek',
            'account_identification' => 'PL60102010260000000201673040',
            'iban' => 'PL60102010260000000201673040',
            'currency' => 'PLN',
        ]);
        $import = BankStatementImport::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'format' => 'mt940',
            'content_sha256' => hash('sha256', uniqid('import', true)),
            'transaction_count' => 2,
            'created_count' => 2,
            'status' => 'imported',
            'imported_at' => now(),
            'currency' => 'PLN',
        ]);

        $tires = BankTransaction::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'bank_statement_import_id' => $import->id,
            'value_date' => '2026-12-08',
            'debit_credit' => 'D',
            'amount' => 70,
            'currency' => 'PLN',
            'title' => 'Wymiana opon',
            'fingerprint' => 'fp-tires',
            'category' => 'fleet.tires',
            'period_year' => 2026,
            'period_month' => 12,
        ]);

        $project = Project::factory()->create(['name' => 'Kadłub MPK']);
        $linked = BankTransaction::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'bank_statement_import_id' => $import->id,
            'value_date' => '2026-12-09',
            'debit_credit' => 'D',
            'amount' => 400,
            'currency' => 'PLN',
            'title' => 'Wyplata projektu',
            'fingerprint' => 'fp-payroll',
            'period_year' => 2026,
            'period_month' => 12,
        ]);
        $entry = CostEntry::create([
            'name' => 'Payroll projekt',
            'amount' => 400,
            'currency' => 'PLN',
            'category' => 'labor.payroll',
            'mpk_type' => CostEntry::MPK_PROJECT,
            'mpk_id' => $project->id,
            'period_year' => 2026,
            'period_month' => 12,
            'classification_manual' => true,
        ]);
        app(CostMatchingService::class)->link($linked, null, $entry, 400, $admin, confirm: true);

        $this->assertSame(CostEntry::MPK_PROJECT, $linked->fresh()->mpk_type);
        $this->assertSame($project->id, $linked->fresh()->mpk_id);

        Livewire::actingAs($admin)
            ->withQueryParams(['period' => '2026-12'])
            ->test(BankTransactionsTable::class)
            ->assertSee('MPK')
            ->assertSee('Cała firma')
            ->assertSee('Kadłub MPK');

        $this->assertSame('fleet.tires', $tires->fresh()->category);
    }
}
