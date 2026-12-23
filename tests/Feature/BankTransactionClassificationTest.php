<?php

namespace Tests\Feature;

use App\Livewire\BankTransactionClassification;
use App\Livewire\BankTransactionsTable;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\Project;
use App\Models\User;
use App\Services\CostMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BankTransactionClassificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_set_category_and_concernable_on_bank_transaction(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'BankClass Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, 120.50, '2026-11-10', 'ORLEN paliwo');
        $project = Project::factory()->create(['name' => 'Site A']);

        Livewire::actingAs($admin)
            ->test(BankTransactionClassification::class, ['transaction' => $tx])
            ->call('pickCategory', 'transport.fuel')
            ->assertSet('categoryPickerOpen', false);

        $tx->refresh();
        $this->assertSame('transport.fuel', $tx->category);
        $this->assertTrue($tx->classification_manual);

        Livewire::actingAs($admin)
            ->test(BankTransactionClassification::class, ['transaction' => $tx])
            ->call('openConcernablePicker')
            ->call('setConcernablePickerType', 'project')
            ->call('pickConcernable', $project->id);

        $tx->refresh();
        $this->assertSame('project', $tx->concernable_type);
        $this->assertSame($project->id, (int) $tx->concernable_id);
    }

    public function test_confirmed_cost_entry_link_fills_empty_category_on_bank(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Absorb Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, 80, '2026-11-11', 'Serwis');
        $entry = CostEntry::create([
            'company_id' => $company->id,
            'name' => 'Naprawa',
            'amount' => 80,
            'currency' => 'PLN',
            'incurred_date' => '2026-11-11',
            'period_year' => 2026,
            'period_month' => 11,
            'category' => 'fleet.repair',
            'concernable_type' => null,
            'concernable_id' => null,
            'financially_irrelevant' => false,
        ]);

        app(CostMatchingService::class)->link($tx, null, $entry, 80, $admin, confirm: true);

        $tx->refresh();
        $this->assertSame('fleet.repair', $tx->category);
        $this->assertSame(1, CostLink::query()->where('bank_transaction_id', $tx->id)->count());

        $other = Company::create(['name' => 'Manual Co', 'nip' => '7010007000']);
        $manual = $this->debit($other, 80, '2026-11-12', 'Serwis ręczny');
        $manual->update(['category' => 'transport.fuel', 'classification_manual' => true]);
        $otherEntry = $entry->replicate()->fill(['company_id' => $other->id, 'payment_code' => null]);
        $otherEntry->save();
        $proposed = app(CostMatchingService::class)->link($manual, null, $otherEntry, 80, $admin);
        $this->assertNull(CostLink::find($proposed->id)->confirmed_at);
        app(CostMatchingService::class)->confirm($proposed, $admin);
        $this->assertSame('transport.fuel', $manual->fresh()->category);
    }

    public function test_show_page_includes_classification_card(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Show Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, 10, '2026-11-12', 'Test');

        $this->actingAs($admin)
            ->get(route('bank-transactions.show', $tx))
            ->assertOk()
            ->assertSee('Klasyfikacja', false)
            ->assertSeeLivewire(BankTransactionClassification::class);
    }

    public function test_index_table_supports_inline_category_and_irrelevant(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Inline Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, 45, '2026-11-13', 'Paliwo ORLE');

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class)
            ->set('period', '2026-11')
            ->assertSee('Operacje z miesiąca')
            ->assertSee('Klasyfikacja')
            ->assertSee('Faktury')
            ->assertSee('Kontekst')
            ->assertSee('Bez kategorii')
            ->assertSee('Paliwo ORLE')
            ->call('previousMonth')
            ->assertSet('period', '2026-10')
            ->call('nextMonth')
            ->assertSet('period', '2026-11')
            ->call('openCategoryPicker', (string) $tx->id)
            ->call('pickCategory', 'transport.fuel')
            ->call('openConcernablePicker', (string) $tx->id)
            ->assertSet('concernablePickerFor', (string) $tx->id)
            ->assertSee('Tagi')
            ->assertSee('Enter = w bazie')
            ->call('closeConcernablePicker')
            ->assertSet('concernablePickerFor', null)
            ->call('toggleIrrelevant', $tx->id)
            ->set("rows.{$tx->id}.notes", 'Tankowanie floty — uzasadnienie')
            ->set("rows.{$tx->id}.period", '2026-10')
            ->set("rows.{$tx->id}.title", 'Paliwo na budowę')
            ->set("rows.{$tx->id}.title", 'Paliwo ORLE');

        $tx->refresh();
        $this->assertSame('transport.fuel', $tx->category);
        $this->assertTrue($tx->financially_irrelevant);
        $this->assertTrue($tx->classification_manual);
        $this->assertSame('Tankowanie floty — uzasadnienie', $tx->notes);
        $this->assertSame(2026, $tx->period_year);
        $this->assertSame(10, $tx->period_month);
        $this->assertNull($tx->title);
        $this->assertSame('Paliwo ORLE', $tx->information);

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class)
            ->set('period', '2026-11')
            ->set("rows.{$tx->id}.title", 'Paliwo na budowę');

        $tx->refresh();
        $this->assertSame('Paliwo na budowę', $tx->title);
        $this->assertSame('Paliwo ORLE', $tx->information);
    }

    public function test_category_picked_on_one_selected_row_applies_to_all_selected(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Bulk Co', 'nip' => '5265877635']);
        $first = $this->debit($company, 40, '2026-11-14', 'Paliwo A');
        $second = $this->debitOn($first, 55, '2026-11-15', 'Paliwo B');
        $other = $this->debitOn($first, 70, '2026-11-16', 'Paliwo C');

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class)
            ->set('period', '2026-11')
            ->assertSee('Zaznacz wszystkie operacje na stronie')
            ->set('selectedIds', [(string) $first->id, (string) $second->id])
            ->call('openCategoryPicker', (string) $first->id)
            ->call('pickCategory', 'transport.fuel');

        $this->assertSame('transport.fuel', $first->fresh()->category);
        $this->assertSame('transport.fuel', $second->fresh()->category);
        $this->assertNull($other->fresh()->category);

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class)
            ->set('period', '2026-11')
            ->set('selectedIds', [(string) $first->id, (string) $second->id])
            ->call('openCategoryPicker', (string) $other->id)
            ->call('pickCategory', 'fleet.repair');

        $this->assertSame('fleet.repair', $other->fresh()->category);
        $this->assertSame('transport.fuel', $first->fresh()->category);
        $this->assertSame('transport.fuel', $second->fresh()->category);
    }

    public function test_bank_transactions_index_is_full_width(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('bank-transactions.index'))
            ->assertOk()
            ->assertSee('container-fluid', false);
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

        return $this->debitOn(
            BankTransaction::make([
                'company_id' => $company->id,
                'bank_account_id' => $account->id,
                'bank_statement_import_id' => $import->id,
            ]),
            $amount,
            $date,
            $info,
        );
    }

    private function debitOn(BankTransaction $source, float $amount, string $date, string $info): BankTransaction
    {
        $carbon = \Carbon\Carbon::parse($date);

        return BankTransaction::create([
            'company_id' => $source->company_id,
            'bank_account_id' => $source->bank_account_id,
            'bank_statement_import_id' => $source->bank_statement_import_id,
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
