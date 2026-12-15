<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BankTransactionSplitTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_split_transaction_inline_into_two_children(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Split Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, '1000.00', 'split-test-fp-1');
        $leaf = array_key_first(\App\Support\CostTaxonomy::leafOptions());
        $tx->update(['category' => $leaf]);

        Livewire::actingAs($admin)
            ->test(\App\Livewire\BankTransactionsTable::class)
            ->call('splitTransaction', $tx->id);

        $tx->refresh()->load('splits');
        $this->assertTrue($tx->isSplit());
        $this->assertCount(2, $tx->splits);
        $this->assertSame('500.00', $tx->splits[0]->amount);
        $this->assertSame('500.00', $tx->splits[1]->amount);
        $this->assertSame($leaf, $tx->splits[0]->category);
        $this->assertNull($tx->category);
        $this->assertSame(2026, $tx->splits[0]->period_year);
        $this->assertSame(11, $tx->splits[0]->period_month);
        $this->assertSame(2026, $tx->splits[1]->period_year);
        $this->assertSame(12, $tx->splits[1]->period_month);
    }

    public function test_can_split_transaction_into_twelve_monthly_parts(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Split Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, '1200.00', 'split-test-fp-12');

        Livewire::actingAs($admin)
            ->test(\App\Livewire\BankTransactionsTable::class)
            ->call('splitTransaction', $tx->id, 12, true);

        $tx->refresh()->load('splits');
        $this->assertCount(12, $tx->splits);
        $this->assertEqualsWithDelta(1200.0, $tx->splits->sum(fn ($s) => (float) $s->amount), 0.001);
        $this->assertSame('100.00', $tx->splits[0]->amount);
        $this->assertSame('100.00', $tx->splits[11]->amount);
        $this->assertSame('2026-11', $tx->splits[0]->periodKey());
        $this->assertSame('2027-10', $tx->splits[11]->periodKey());
    }

    public function test_can_add_child_split_inline(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Split Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, '1000.00', 'split-test-fp-2');

        Livewire::actingAs($admin)
            ->test(\App\Livewire\BankTransactionsTable::class)
            ->call('splitTransaction', $tx->id)
            ->call('addChildSplit', $tx->id);

        $tx->refresh()->load('splits');
        $this->assertCount(3, $tx->splits);
        // Nowa linia przychodzi pusta (0) — bez zabierania połowy z poprzedniej.
        $this->assertSame('0.00', number_format((float) $tx->splits->sortByDesc('position')->first()->amount, 2, '.', ''));
        $sum = $tx->splits->sum(fn ($s) => (float) $s->amount);
        $this->assertEqualsWithDelta(1000.0, $sum, 0.001);
        $remaining = round((float) $tx->amount - $sum, 2);
        $this->assertEqualsWithDelta(0.0, $remaining, 0.001);
    }

    public function test_parent_invoice_moves_to_first_child_on_split(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Split Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, '1000.00', 'split-test-fp-3');
        $tx->forceFill([
            'invoice_path' => 'bank-invoices/'.$tx->id.'/parent.pdf',
            'invoice_original_name' => 'parent.pdf',
            'category' => array_key_first(\App\Support\CostTaxonomy::leafOptions()),
        ])->save();

        Livewire::actingAs($admin)
            ->test(\App\Livewire\BankTransactionsTable::class)
            ->call('splitTransaction', $tx->id);

        $tx->refresh()->load('splits');
        $this->assertNull($tx->invoice_path);
        $this->assertNull($tx->category);
        $this->assertSame('bank-invoices/'.$tx->id.'/parent.pdf', $tx->splits[0]->invoice_path);
        $this->assertNull($tx->splits[1]->invoice_path);
    }

    public function test_can_classify_child_inline_via_split_picker_key(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Split Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, '1000.00', 'split-test-fp-4');
        $tx->replaceSplits([
            ['amount' => '500.00', 'period' => '2026-11'],
            ['amount' => '500.00', 'period' => '2026-11'],
        ]);
        $child = $tx->fresh()->splits()->orderBy('position')->first();
        $leaf = array_key_first(\App\Support\CostTaxonomy::leafOptions());

        Livewire::actingAs($admin)
            ->test(\App\Livewire\BankTransactionsTable::class)
            ->call('openCategoryPicker', 's:'.$child->id)
            ->call('pickCategory', $leaf)
            ->assertSet('categoryPickerFor', null);

        $this->assertSame($leaf, $child->fresh()->category);
        $this->assertNull($tx->fresh()->category);
    }

    public function test_can_set_shared_category_on_all_splits(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Split Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, '1000.00', 'split-test-fp-all-cat');
        $tx->replaceSplits([
            ['amount' => '400.00', 'period' => '2026-11'],
            ['amount' => '600.00', 'period' => '2026-12'],
        ]);
        $leaf = array_key_first(\App\Support\CostTaxonomy::leafOptions());

        Livewire::actingAs($admin)
            ->test(\App\Livewire\BankTransactionsTable::class)
            ->call('openCategoryPicker', 'all:'.$tx->id)
            ->assertSet('categoryPickerFor', 'all:'.$tx->id)
            ->call('pickCategory', $leaf)
            ->assertSet('categoryPickerFor', null);

        $tx->refresh()->load('splits');
        $this->assertSame([$leaf, $leaf], $tx->splits->pluck('category')->all());
        $this->assertNull($tx->category);
    }

    public function test_list_renders_parent_and_child_rows(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Split Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, '1000.00', 'split-test-fp-5');
        $tx->replaceSplits([
            ['amount' => '500.00', 'period' => '2026-11'],
            ['amount' => '500.00', 'period' => '2026-11'],
        ]);

        Livewire::actingAs($admin)
            ->test(\App\Livewire\BankTransactionsTable::class, ['period' => '2026-11', 'companyFilter' => (string) $company->id])
            ->assertSee('Podpozycja 1')
            ->assertSee('Podpozycja 2')
            ->assertSee('Na podpozycjach')
            ->assertSee('500,00')
            ->assertSee('Rozdzielono')
            ->assertSee('Kwoty zgodne')
            ->assertSee('50%')
            ->assertSee('+ Dodaj podpozycję')
            ->assertSee('Dodaj fakturę KSeF')
            ->assertSee('+ Koszt z rejestru')
            ->assertDontSee('Scal podział')
            ->assertDontSeeHtml('>na podpozycjach<')
            ->assertDontSee('÷ 2');
    }

    public function test_can_rename_child_split_inline(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Split Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, '1000.00', 'split-test-fp-7');
        $tx->replaceSplits([
            ['amount' => '500.00', 'period' => '2026-11'],
            ['amount' => '500.00', 'period' => '2026-11'],
        ]);
        $child = $tx->fresh()->splits()->orderBy('position')->first();

        Livewire::actingAs($admin)
            ->test(\App\Livewire\BankTransactionsTable::class)
            ->set("splitRows.{$child->id}.name", 'Prowizja wymiany')
            ->assertHasNoErrors();

        $this->assertSame('Prowizja wymiany', $child->fresh()->name);
        $this->assertSame('Prowizja wymiany', $child->fresh()->label());
    }

    public function test_can_remove_child_and_last_removal_collapses_to_parent(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Split Co', 'nip' => '5265877635']);
        $tx = $this->debit($company, '1000.00', 'split-test-fp-6');
        $leaf = array_key_first(\App\Support\CostTaxonomy::leafOptions());
        $tx->replaceSplits([
            ['amount' => '400.00', 'period' => '2026-11', 'category' => $leaf],
            ['amount' => '350.00', 'period' => '2026-11'],
            ['amount' => '250.00', 'period' => '2026-11'],
        ]);

        $children = $tx->fresh()->splits()->orderBy('position')->get();
        $this->assertCount(3, $children);

        Livewire::actingAs($admin)
            ->test(\App\Livewire\BankTransactionsTable::class)
            ->call('removeChildSplit', $children[1]->id);

        $tx->refresh()->load('splits');
        $this->assertCount(2, $tx->splits);
        $this->assertTrue($tx->isSplit());

        $left = $tx->splits()->orderBy('position')->get();
        // Zostawiamy dziecko z kategorią jako ostatnie → po scaleniu wraca na rodzica.
        Livewire::actingAs($admin)
            ->test(\App\Livewire\BankTransactionsTable::class)
            ->call('removeChildSplit', $left[1]->id);

        $tx->refresh()->load('splits');
        $this->assertFalse($tx->isSplit());
        $this->assertCount(0, $tx->splits);
        $this->assertSame($leaf, $tx->category);
    }

    private function debit(Company $company, string $amount, string $fingerprint): BankTransaction
    {
        $account = BankAccount::create([
            'company_id' => $company->id,
            'name' => 'EUR',
            'account_identification' => 'PL'.substr(preg_replace('/\D/', '', $fingerprint).str_repeat('0', 26), 0, 26),
            'iban' => 'PL'.substr(preg_replace('/\D/', '', $fingerprint).str_repeat('0', 26), 0, 26),
            'currency' => 'EUR',
            'is_active' => true,
        ]);
        $import = BankStatementImport::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'format' => 'mt940',
            'content_sha256' => hash('sha256', $fingerprint),
            'transaction_count' => 1,
            'created_count' => 1,
            'status' => 'imported',
            'imported_at' => now(),
            'currency' => 'EUR',
        ]);

        return BankTransaction::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'bank_statement_import_id' => $import->id,
            'value_date' => '2026-11-10',
            'entry_date' => '2026-11-10',
            'debit_credit' => 'D',
            'amount' => $amount,
            'currency' => 'EUR',
            'information' => 'Koszt testowy',
            'fingerprint' => $fingerprint,
            'period_year' => 2026,
            'period_month' => 11,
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
