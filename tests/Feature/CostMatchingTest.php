<?php

namespace Tests\Feature;

use App\Livewire\BankTransactionsTable;
use App\Livewire\CostMatchingBoard;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\FixedCostEntry;
use App\Models\KsefInvoice;
use App\Models\User;
use App\Services\CostMatchingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CostMatchingTest extends TestCase
{
    use RefreshDatabase;

    public function test_matching_page_and_manual_link_to_ksef_and_cost(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'MatchCo', 'nip' => '5265877635']);
        $tx = $this->debit($company, 123.00, '2026-11-05', 'Przelew za FV/1');

        $invoice = KsefInvoice::create([
            'company_id' => $company->id,
            'environment' => 'test',
            'subject_role' => KsefInvoice::ROLE_BUYER,
            'ksef_number' => '5265877635-20261105-AAAAAAAAAAAA-AF',
            'invoice_number' => 'FV/1/2026',
            'invoice_type' => 'Vat',
            'issue_date' => '2026-11-04',
            'seller_nip' => '5555555555',
            'seller_name' => 'Warsztat',
            'buyer_identifier_type' => 'Nip',
            'buyer_identifier' => '5265877635',
            'buyer_name' => 'MatchCo',
            'net_amount' => 100,
            'gross_amount' => 123,
            'vat_amount_pln' => 23,
            'currency' => 'PLN',
            'invoice_hash' => base64_encode('h1'),
            'metadata' => [],
            'xml_status' => KsefInvoice::XML_PENDING,
        ]);

        $source = FixedCostEntry::create([
            'name' => 'Czynsz biuro',
            'amount' => 123,
            'currency' => 'PLN',
            'period_start' => Carbon::parse('2026-11-01'),
            'period_end' => Carbon::parse('2026-11-30'),
            'accounting_date' => '2026-11-05',
        ]);
        $entry = CostEntry::query()->where('source_id', $source->id)->first()
            ?? CostEntry::create([
                'source_type' => CostEntry::SOURCE_FIXED,
                'source_id' => $source->id,
                'company_id' => $company->id,
                'name' => 'Czynsz biuro',
                'period_year' => 2026,
                'period_month' => 11,
            ]);
        $entry->update(['company_id' => $company->id, 'period_year' => 2026, 'period_month' => 11]);

        $this->actingAs($admin)
            ->get(route('cost-matching.index'))
            ->assertOk()
            ->assertSee('Dopasowania');

        Livewire::actingAs($admin)
            ->test(CostMatchingBoard::class, [])
            ->set('companyFilter', (string) $company->id)
            ->set('coverageFilter', 'need_doc')
            ->call('selectTransaction', $tx->id)
            ->set('linkAmount', '60.00')
            ->set('confirmOnCreate', true)
            ->call('linkInvoice', $invoice->id)
            ->assertHasNoErrors();

        $this->assertSame(1, CostLink::count());
        $first = CostLink::first();
        $this->assertSame(CostLink::STATUS_CONFIRMED, $first->status);
        $this->assertSame($invoice->id, $first->ksef_invoice_id);
        $this->assertSame('60.00', $first->amount);

        Livewire::actingAs($admin)
            ->test(CostMatchingBoard::class)
            ->set('selectedId', (string) $tx->id)
            ->set('linkAmount', '63.00')
            ->call('linkCost', $entry->id)
            ->assertHasNoErrors();

        $this->assertSame(2, CostLink::count());
        $this->assertSame(0.0, app(CostMatchingService::class)->remainingAmount($tx->fresh()));
        $this->assertSame('matched', app(CostMatchingService::class)->coverage($tx->fresh()));
    }

    public function test_can_delete_link_and_attach_missing_side(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'MatchCo2', 'nip' => '5265877635']);
        $tx = $this->debit($company, 200, '2026-11-05', 'Test link');

        $invoice = KsefInvoice::create([
            'company_id' => $company->id,
            'environment' => 'test',
            'subject_role' => KsefInvoice::ROLE_BUYER,
            'ksef_number' => '5265877635-20261105-BBBBBBBBBBBB-AF',
            'invoice_number' => 'FV/2/2026',
            'invoice_type' => 'Vat',
            'issue_date' => '2026-11-04',
            'seller_nip' => '5555555555',
            'seller_name' => 'Warsztat',
            'buyer_identifier_type' => 'Nip',
            'buyer_identifier' => '5265877635',
            'buyer_name' => 'MatchCo2',
            'net_amount' => 162.6,
            'gross_amount' => 200,
            'vat_amount_pln' => 37.4,
            'currency' => 'PLN',
            'invoice_hash' => base64_encode('h2'),
            'metadata' => [],
            'xml_status' => KsefInvoice::XML_PENDING,
        ]);

        $source = FixedCostEntry::create([
            'name' => 'Koszt do doklejenia',
            'amount' => 200,
            'currency' => 'PLN',
            'period_start' => Carbon::parse('2026-11-01'),
            'period_end' => Carbon::parse('2026-11-30'),
            'accounting_date' => '2026-11-05',
        ]);
        $entry = CostEntry::query()->where('source_id', $source->id)->first()
            ?? CostEntry::create([
                'source_type' => CostEntry::SOURCE_FIXED,
                'source_id' => $source->id,
                'company_id' => $company->id,
                'name' => 'Koszt do doklejenia',
                'period_year' => 2026,
                'period_month' => 11,
            ]);
        $entry->update(['company_id' => $company->id, 'name' => 'Koszt do doklejenia']);

        Livewire::actingAs($admin)
            ->test(CostMatchingBoard::class)
            ->call('selectTransaction', $tx->id)
            ->set('linkAmount', '200')
            ->call('linkInvoice', $invoice->id)
            ->assertHasNoErrors();

        $link = CostLink::query()->sole();
        $this->assertNull($link->cost_entry_id);

        Livewire::actingAs($admin)
            ->test(CostMatchingBoard::class)
            ->set('selectedId', (string) $tx->id)
            ->call('startAttachToLink', $link->id)
            ->call('linkCost', $entry->id)
            ->assertHasNoErrors();

        $link->refresh();
        $this->assertSame($entry->id, $link->cost_entry_id);
        $this->assertSame($invoice->id, $link->ksef_invoice_id);

        Livewire::actingAs($admin)
            ->test(CostMatchingBoard::class)
            ->set('selectedId', (string) $tx->id)
            ->call('deleteLink', $link->id)
            ->assertHasNoErrors();

        $this->assertSame(0, CostLink::count());
    }

    public function test_modes_and_progress_snapshot_render(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'MatchModes', 'nip' => '5265877635']);
        $this->debit($company, 80, '2026-11-05', 'Bez pary');

        KsefInvoice::create([
            'company_id' => $company->id,
            'environment' => 'test',
            'subject_role' => KsefInvoice::ROLE_BUYER,
            'ksef_number' => '5265877635-20261105-CCCCCCCCCCCC-AF',
            'invoice_number' => 'FV/MODE/1',
            'invoice_type' => 'Vat',
            'issue_date' => '2026-11-04',
            'seller_nip' => '5555555555',
            'seller_name' => 'Warsztat',
            'buyer_identifier_type' => 'Nip',
            'buyer_identifier' => '5265877635',
            'buyer_name' => 'MatchModes',
            'net_amount' => 65,
            'gross_amount' => 80,
            'vat_amount_pln' => 15,
            'currency' => 'PLN',
            'invoice_hash' => base64_encode('h3'),
            'metadata' => [],
            'xml_status' => KsefInvoice::XML_PENDING,
        ]);

        $this->actingAs($admin)
            ->get(route('cost-matching.index'))
            ->assertOk()
            ->assertSee('Postęp kolejki bankowej')
            ->assertSee('Bez kategorii P&L')
            ->assertSee('Klasyfikacja P&L');

        Livewire::actingAs($admin)
            ->test(CostMatchingBoard::class)
            ->set('companyFilter', (string) $company->id)
            ->assertSet('mode', 'bank')
            ->call('setMode', 'ksef')
            ->assertSet('mode', 'ksef')
            ->assertSee('FV/MODE/1')
            ->call('setMode', 'system')
            ->assertSet('mode', 'system');
    }

    public function test_split_transaction_can_link_on_parent_or_child(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'MatchSplit', 'nip' => '5265877635']);
        $tx = $this->debit($company, 1000, '2026-11-05', 'Karta zbiorcza');
        $tx->replaceSplits([
            ['amount' => '600.00', 'period' => '2026-11'],
            ['amount' => '400.00', 'period' => '2026-11'],
        ]);
        $child = $tx->fresh()->splits()->orderBy('position')->first();

        $invoice = KsefInvoice::create([
            'company_id' => $company->id,
            'environment' => 'test',
            'subject_role' => KsefInvoice::ROLE_BUYER,
            'ksef_number' => '5265877635-20261105-SPLITSPLITSP-AF',
            'invoice_number' => 'FV/SPLIT/1',
            'invoice_type' => 'Vat',
            'issue_date' => '2026-11-04',
            'seller_nip' => '5555555555',
            'seller_name' => 'Sklep',
            'buyer_identifier_type' => 'Nip',
            'buyer_identifier' => '5265877635',
            'buyer_name' => 'MatchSplit',
            'net_amount' => 813.01,
            'gross_amount' => 1000,
            'vat_amount_pln' => 186.99,
            'currency' => 'PLN',
            'invoice_hash' => base64_encode('hsplit'),
            'metadata' => [],
            'xml_status' => KsefInvoice::XML_PENDING,
        ]);

        $matching = app(CostMatchingService::class);

        // Link na rodzicu (cała kwota) — niezależny od podziału P&L.
        $parentLink = $matching->link($tx, $invoice, null, 1000, $admin, 'manual', null, true);
        $this->assertNull($parentLink->bank_transaction_split_id);
        $this->assertSame(0.0, $matching->remainingAmount($tx->fresh()));

        $parentLink->delete();

        $childInvoice = KsefInvoice::create([
            'company_id' => $company->id,
            'environment' => 'test',
            'subject_role' => KsefInvoice::ROLE_BUYER,
            'ksef_number' => '5265877635-20261105-SPLITCHILD01-AF',
            'invoice_number' => 'FV/SPLIT/2',
            'invoice_type' => 'Vat',
            'issue_date' => '2026-11-04',
            'seller_nip' => '5555555555',
            'seller_name' => 'Sklep',
            'buyer_identifier_type' => 'Nip',
            'buyer_identifier' => '5265877635',
            'buyer_name' => 'MatchSplit',
            'net_amount' => 487.8,
            'gross_amount' => 600,
            'vat_amount_pln' => 112.2,
            'currency' => 'PLN',
            'invoice_hash' => base64_encode('hsplit2'),
            'metadata' => [],
            'xml_status' => KsefInvoice::XML_PENDING,
        ]);

        $link = $matching->link($tx, $childInvoice, null, 600, $admin, 'manual', null, true, $child);
        $this->assertSame($child->id, $link->bank_transaction_split_id);
        $this->assertSame(0.0, $matching->remainingAmountForSplit($child->fresh()));
        $this->assertSame(400.0, $matching->remainingAmount($tx->fresh()));
    }

    public function test_viewer_cannot_create_links(): void
    {
        $role = Role::create(['name' => 'match-view', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'cost-links.view', 'guard_name' => 'web']));
        $viewer = User::factory()->create();
        $viewer->assignRole($role);

        $company = Company::create(['name' => 'MatchCo', 'nip' => '5265877635']);
        $tx = $this->debit($company, 50, '2026-11-05', 'Test');

        Livewire::actingAs($viewer)
            ->test(CostMatchingBoard::class)
            ->call('selectTransaction', $tx->id)
            ->call('linkInvoice', 1)
            ->assertForbidden();
    }

    public function test_bank_table_can_link_cost_and_ksef_from_row_picker(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'MatchRow', 'nip' => '5265877635']);
        $tx = $this->debit($company, 123.00, '2026-11-05', 'Przelew kontekst');

        $invoice = KsefInvoice::create([
            'company_id' => $company->id,
            'environment' => 'test',
            'subject_role' => KsefInvoice::ROLE_BUYER,
            'ksef_number' => '5265877635-20261105-ROWROWROWROW-AF',
            'invoice_number' => 'FV/ROW/2026',
            'invoice_type' => 'Vat',
            'issue_date' => '2026-11-04',
            'seller_nip' => '5555555555',
            'seller_name' => 'Dostawca Row',
            'buyer_identifier_type' => 'Nip',
            'buyer_identifier' => '5265877635',
            'buyer_name' => 'MatchRow',
            'net_amount' => 100,
            'gross_amount' => 123,
            'vat_amount_pln' => 23,
            'currency' => 'PLN',
            'invoice_hash' => base64_encode('row-h1'),
            'metadata' => [],
            'xml_status' => KsefInvoice::XML_PENDING,
        ]);

        $entry = CostEntry::create([
            'company_id' => $company->id,
            'name' => 'Koszt systemowy row',
            'amount' => 123,
            'currency' => 'PLN',
            'incurred_date' => '2026-11-05',
            'period_year' => 2026,
            'period_month' => 11,
            'category' => 'overhead.other',
            'classification_manual' => true,
            'financially_irrelevant' => false,
        ]);

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => '2026-11', 'companyFilter' => (string) $company->id])
            ->assertSee('+ Koszt z rejestru')
            ->assertSeeHtml('data-tip="Brak powiązania z rejestrem"')
            ->assertDontSeeHtml('bank-ctx__empty')
            ->assertDontSeeHtml('bank-docs__empty')
            ->assertDontSee('KSeF —')
            ->call('openLinkPicker', (string) $tx->id, 'cost')
            ->assertSet('linkPickerKind', 'cost')
            ->call('pickCostLink', $entry->id)
            ->assertSet('linkPickerFor', null)
            ->assertHasNoErrors();

        $this->assertSame(1, CostLink::count());
        $this->assertSame($entry->id, CostLink::first()->cost_entry_id);
        $this->assertNull(CostLink::first()->ksef_invoice_id);

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => '2026-11', 'companyFilter' => (string) $company->id])
            ->assertSee('Koszt systemowy row')
            ->assertDontSee('+ Koszt z rejestru')
            ->call('openLinkPicker', (string) $tx->id, 'ksef')
            ->call('pickKsefLink', $invoice->id)
            ->assertHasNoErrors();

        // Druga strona doklejana do tego samego CostLink (nie nowa alokacja kwoty).
        $this->assertSame(1, CostLink::count());
        $link = CostLink::query()->first();
        $this->assertSame($entry->id, $link->cost_entry_id);
        $this->assertSame($invoice->id, $link->ksef_invoice_id);

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => '2026-11', 'companyFilter' => (string) $company->id])
            ->call('unlinkCostLink', $link->id)
            ->assertHasNoErrors();

        $this->assertSame(0, CostLink::count());
    }

    public function test_bank_table_can_link_cost_on_split_parent(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'MatchParent', 'nip' => '5265877635']);
        $tx = $this->debit($company, 123.00, '2026-11-05', 'Przelew podzielony');
        $tx->replaceSplits([
            ['amount' => '60.00', 'period' => '2026-11'],
            ['amount' => '63.00', 'period' => '2026-11'],
        ]);

        $entry = CostEntry::create([
            'company_id' => $company->id,
            'name' => 'Koszt na całą operację',
            'amount' => 123,
            'currency' => 'PLN',
            'incurred_date' => '2026-11-05',
            'period_year' => 2026,
            'period_month' => 11,
            'category' => 'overhead.other',
            'classification_manual' => true,
            'financially_irrelevant' => false,
        ]);

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => '2026-11', 'companyFilter' => (string) $company->id])
            ->call('openLinkPicker', (string) $tx->id, 'cost')
            ->assertSet('linkPickerFor', (string) $tx->id)
            ->call('pickCostLink', $entry->id)
            ->assertSet('linkPickerFor', null)
            ->assertHasNoErrors();

        $link = CostLink::query()->first();
        $this->assertNotNull($link);
        $this->assertSame($tx->id, $link->bank_transaction_id);
        $this->assertNull($link->bank_transaction_split_id);
        $this->assertSame($entry->id, $link->cost_entry_id);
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
