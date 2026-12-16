<?php

namespace Tests\Feature;

use App\Livewire\BankTransactionsTable;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\CostPaymentBatch;
use App\Models\KsefInvoice;
use App\Models\User;
use App\Services\Bank\PaymentCodeProposer;
use App\Services\CostMatchingService;
use App\Support\CostTaxonomy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PaymentCodeProposerTest extends TestCase
{
    use RefreshDatabase;

    public function test_period_list_proposes_zz_and_ksef_then_confirm_inherits_category(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'PropCo', 'nip' => '5265877635']);
        $entry = $this->entry($company, 'Czynsz listopad', 123.00, 'fleet.repair');
        $invoice = $this->invoice($company, '5265877635-20261105-AAAAAAAAAAAA-AF', 'FV/11/2026', 123);
        $tx = $this->debit(
            $company,
            123,
            '2026-11-05',
            'czynsz zz '.$entry->id.' oraz 5265877635 - 20261105 - AAAAAAAAAAAA - AF'
        );

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => '2026-11'])
            ->assertSee('Czynsz listopad')
            ->assertSee('Propozycja Ediego')
            ->assertSee('Zatwierdź propozycję kosztu')
            ->assertSee('Zatwierdź propozycję KSeF')
            ->assertSee('FV/11/2026')
            ->assertViewHas('proposedOnPage', 1)
            ->assertViewHas('ksefProposedOnPage', 1)
            ->assertSee('Propozycje KSeF')
            ->assertDontSee('Razem z '.$entry->paymentCode())
            ->assertSeeHtml('data-ksef-tx="'.$tx->id.'"')
            ->assertSee('Zatwierdź propozycje')
            ->call('confirmVisibleProposals')
            ->assertDispatched('bank-proposals-reviewed', accepted: true, count: 1)
            ->assertDispatched('bank-proposals-reviewed', fn ($event, $data) => $data['categories'] === [
                $data['linkIds'][0] => CostTaxonomy::shortLabel('fleet.repair'),
            ])
            ->assertViewHas('ksefProposedOnPage', 1)
            ->assertSee('Propozycje KSeF')
            ->assertSeeHtml('data-ksef-tx="'.$tx->id.'"')
            ->call('confirmCostLink', CostLink::query()->whereNotNull('ksef_invoice_id')->sole()->id, 'ksef')
            ->assertViewHas('ksefProposedOnPage', 0)
            ->assertDontSee('Propozycje KSeF')
            ->assertDontSeeHtml('data-ksef-tx="'.$tx->id.'"')
            ->assertDontSeeHtml('class="bank-proposal"')
            ->assertDontSee('Zatwierdź propozycje')
            ->assertHasNoErrors();

        $links = CostLink::query()->orderBy('id')->get();
        $this->assertCount(2, $links);
        $this->assertSame([CostLink::STATUS_CONFIRMED, CostLink::STATUS_CONFIRMED], $links->pluck('status')->all());
        $this->assertSame([PaymentCodeProposer::METHOD_ZZ, PaymentCodeProposer::METHOD_KSEF], $links->pluck('match_method')->all());
        $this->assertSame($entry->id, $links[0]->cost_entry_id);
        $this->assertNull($links[0]->ksef_invoice_id);
        $this->assertSame($invoice->id, $links[1]->ksef_invoice_id);
        $this->assertNull($links[1]->cost_entry_id);
        $this->assertSame('fleet.repair', $tx->fresh()->category);
    }

    public function test_confirmation_animates_only_a_category_actually_written_by_the_cost(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'PropCo', 'nip' => '5265877635']);
        foreach ([false, true] as $manual) {
            $entry = $this->entry($company, 'Serwis', 40, 'fleet.repair');
            $tx = $this->debit($company, 40, '2026-11-08', $entry->paymentCode());
            if ($manual) {
                $tx->update(['classification_manual' => true, 'category' => 'transport.fuel']);
            }
            $table = Livewire::actingAs($admin)->test(BankTransactionsTable::class, ['period' => '2026-11']);
            $link = $tx->activeCostLinks()->sole();
            $table->call('confirmCostLink', $link->id)
                ->assertDispatched('bank-proposals-reviewed',
                    linkIds: [$link->id],
                    categories: $manual ? [] : [$link->id => CostTaxonomy::shortLabel('fleet.repair')],
                );
            $this->assertSame($manual ? 'transport.fuel' : 'fleet.repair', $tx->fresh()->category);
        }
    }

    public function test_rejects_title_proposal_and_does_not_recreate_it(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'PropCo', 'nip' => '5265877635']);
        $entry = $this->entry($company, 'Serwis', 40, 'fleet.repair');
        $tx = $this->debit($company, 40, '2026-11-08', 'ZZ-'.$entry->id);

        app(PaymentCodeProposer::class)->proposeForPage(collect([$tx->fresh()]), $admin);
        $link = CostLink::query()->sole();

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => '2026-11'])
            ->assertSee('Odrzuć propozycję kosztu')
            ->call('rejectCostLink', $link->id)
            ->assertDispatched('bank-proposals-reviewed', accepted: false, count: 1)
            ->assertDontSeeHtml('class="bank-proposal"');

        app(PaymentCodeProposer::class)->proposeForPage(collect([$tx->fresh()]), $admin);

        $this->assertSame(1, CostLink::query()->count());
        $this->assertSame(CostLink::STATUS_REJECTED, $link->fresh()->status);
    }

    public function test_stays_quiet_when_amount_or_codes_do_not_match(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'PropCo', 'nip' => '5265877635']);
        $entry = $this->entry($company, 'Inny', 80, 'overhead.other');
        $second = $this->entry($company, 'Drugi', 80, 'overhead.other');
        $tx = $this->debit($company, 10, '2026-11-08', 'ZZ'.$entry->id);
        $ambiguous = $this->debit($company, 80, '2026-11-09', 'ZZ'.$entry->id.' ZZ'.$second->id);

        app(PaymentCodeProposer::class)->proposeForPage(collect([$tx, $ambiguous]), $admin);

        $this->assertSame(0, CostLink::query()->count());
    }

    public function test_zx_sum_proposes_each_system_cost_without_confirming(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'PropCo', 'nip' => '5265877635']);
        $first = $this->entry($company, 'Faktura A', 100, 'fleet.repair');
        $second = $this->entry($company, 'Faktura B', 40, 'transport.toll');
        $second->update(['period_month' => 12]);
        $batch = CostPaymentBatch::assembleFrom(collect([$first, $second]), $admin);
        $tx = $this->debit($company, 140, '2026-11-12', 'jeden przelew zx-'.$batch->id);
        $short = $this->debit($company, 90, '2026-11-12', 'ZX'.$batch->id);

        $duplicate = $this->debit($company, 140, '2026-11-13', $batch->paymentCode());
        $single = $this->debit($company, 100, '2026-11-14', $first->paymentCode());
        app(PaymentCodeProposer::class)->proposeForPage(collect([$single, $short, $tx, $duplicate]), $admin);

        $links = CostLink::query()->orderBy('cost_entry_id')->get();
        $this->assertFalse($short->fresh()->isSplit());
        $this->assertFalse($duplicate->fresh()->isSplit());
        $this->assertSame(['Faktura A', 'Faktura B'], $tx->classificationLines()->pluck('name')->all());
        $this->assertSame(['100.00', '40.00'], $tx->splits->pluck('amount')->all());
        $this->assertSame(['2026-11', '2026-12'], $tx->splits->map->periodKey()->all());
        $this->assertSame([null, null], $tx->splits->pluck('category')->all());
        $this->assertSame($tx->splits->modelKeys(), $links->pluck('bank_transaction_split_id')->all());
        $this->assertSame($tx->splits->pluck('amount')->all(), $links->pluck('amount')->all());
        $this->assertCount(2, $links);
        $this->assertSame([CostLink::STATUS_PROPOSED, CostLink::STATUS_PROPOSED], $links->pluck('status')->all());
        $this->assertSame([PaymentCodeProposer::METHOD_ZX, PaymentCodeProposer::METHOD_ZX], $links->pluck('match_method')->all());
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $links->pluck('cost_entry_id')->all());
        $this->assertTrue($links->every(fn (CostLink $link) => (int) $link->bank_transaction_id === (int) $tx->id));

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => '2026-11'])
            ->assertViewHas('proposedOnPage', 2)
            ->assertViewHas('ksefProposedOnPage', 0)
            ->assertDontSee('Propozycje KSeF')
            ->assertSee($batch->paymentCode())
            ->assertSee($first->paymentCode())
            ->assertSee($second->paymentCode())
            ->call('confirmVisibleProposals')
            ->assertDispatched('bank-proposals-reviewed', accepted: true, count: 2)
            ->assertDispatched('bank-proposals-reviewed', fn ($event, $data) => $data['categories'] == [
                $links[0]->id => CostTaxonomy::shortLabel('fleet.repair'),
                $links[1]->id => CostTaxonomy::shortLabel('transport.toll'),
            ]);

        $this->assertNull($tx->fresh()->category);
        $this->assertSame(['fleet.repair', 'transport.toll'], $tx->splits()->pluck('category')->all());
        $this->assertSame($tx->splits->modelKeys(), $tx->splits()->pluck('id')->all());
        $this->assertCount(2, CostLink::all());
    }

    public function test_zx_review_is_independent_and_amount_is_fixed_until_unlinked(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'PropCo', 'nip' => '5265877635']);
        $a = $this->entry($company, 'Serwis', 100, 'fleet.repair');
        $b = $this->entry($company, 'Autostrada', 40, 'transport.toll');
        $batch = CostPaymentBatch::assembleFrom(collect([$a, $b]), $admin);
        $tx = $this->debit($company, 140, '2026-11-12', $batch->paymentCode());
        $table = Livewire::actingAs($admin)->test(BankTransactionsTable::class, ['period' => '2026-11'])
            ->assertSee('Do zatwierdzenia: 2');
        [$first, $second] = $tx->splits()->get();
        $linkA = $first->activeCostLinks()->sole();
        $linkB = $second->activeCostLinks()->sole();
        $table->set("splitRows.{$first->id}.amount", '90,00')
            ->assertHasErrors("splitRows.{$first->id}.amount")
            ->call('confirmCostLink', $linkA->id)
            ->assertSee('Do zatwierdzenia: 1')
            ->assertSee($batch->paymentCode().' › '.$a->paymentCode())
            ->call('rejectCostLink', $linkB->id)
            ->assertViewHas('proposedOnPage', 0)
            ->set('categoryGroupFilter', CostTaxonomy::groupOf('fleet.repair'))
            ->assertSee('Zatwierdzone: 1');

        $this->assertSame('100.00', $first->fresh()->amount);
        $this->assertSame('fleet.repair', $first->fresh()->category);
        $this->assertNull($second->fresh()->category);
        $this->assertSame(CostLink::STATUS_REJECTED, $linkB->fresh()->status);
        $this->assertSame(2, $tx->costLinks()->count());
    }

    public function test_zx_moves_existing_links_by_cost_without_changing_decisions_or_repeating_an_undone_split(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'PropCo', 'nip' => '5265877635']);
        $a = $this->entry($company, 'A', 310.01, 'fleet.repair');
        $b = $this->entry($company, 'B', 89.99, 'transport.toll');
        $c = $this->entry($company, 'C', 0.01, 'transport.fuel');
        $batch = CostPaymentBatch::assembleFrom(collect([$a, $b, $c]), $admin);
        $tx = $this->debit($company, 400.01, '2026-11-12', 'Z X '.$batch->id);
        $matching = app(CostMatchingService::class);
        $linkB = $matching->link($tx, null, $b, 89.99, $admin, 'zx', confirm: true);
        $linkA = $matching->link($tx, null, $a, 310.01, $admin, 'zx', confirm: true);
        $linkC = $matching->link($tx, null, $c, 0.01, $admin, 'zx');
        $tx->refresh();
        $this->assertSame('transport.toll', $tx->category);
        $proposer = app(PaymentCodeProposer::class);
        $proposer->proposeForPage(collect([$tx]), $admin);

        $this->assertNull($tx->category);
        $this->assertSame(['310.01', '89.99', '0.01'], $tx->classificationLines()->pluck('amount')->all());
        $this->assertSame(['fleet.repair', 'transport.toll', null], $tx->splits->pluck('category')->all());
        $this->assertSame([$linkA->id, $linkB->id, $linkC->id], $tx->splits->map(fn ($s) => $s->activeCostLinks()->sole()->id)->all());
        $this->assertTrue($linkB->confirmed_at->equalTo($linkB->fresh()->confirmed_at));
        $this->assertSame($admin->id, $linkB->fresh()->confirmed_by);
        $this->assertSame(CostLink::STATUS_PROPOSED, $linkC->fresh()->status);

        $tx->clearSplits();
        $proposer->proposeForPage(collect([$tx->fresh()]), $admin);
        $this->assertFalse($tx->fresh()->isSplit());
        $this->assertSame(3, $tx->activeCostLinks()->whereNull('bank_transaction_split_id')->count());
    }

    public function test_zx_respects_manual_work_partial_links_and_rejections(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'PropCo', 'nip' => '5265877635']);
        $a = $this->entry($company, 'A', 100, 'fleet.repair');
        $b = $this->entry($company, 'B', 40, 'transport.toll');
        $batch = CostPaymentBatch::assembleFrom(collect([$a, $b]), $admin);
        $tx = $this->debit($company, 140, '2026-11-12', $batch->paymentCode());
        $proposer = app(PaymentCodeProposer::class);
        $tx->update(['classification_manual' => true, 'category' => 'transport.fuel']);
        $proposer->proposeForPage(collect([$tx]), $admin);
        $this->assertSame('transport.fuel', $tx->fresh()->category);
        $this->assertFalse($tx->fresh()->isSplit());
        $tx->update(['classification_manual' => false, 'category' => null]);
        $matching = app(CostMatchingService::class);
        $link = $matching->link($tx, null, $a, 100, $admin, 'zx');
        $proposer->proposeForPage(collect([$tx]), $admin);
        $this->assertFalse($tx->fresh()->isSplit());
        $matching->reject($link, $admin);
        $proposer->proposeForPage(collect([$tx]), $admin);
        $this->assertFalse($tx->fresh()->isSplit());
        $this->assertSame(CostLink::STATUS_REJECTED, $tx->costLinks()->sole()->status);
    }

    public function test_invoice_number_token_proposes_ksef_without_a_cost(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'PropCo', 'nip' => '5265877635']);
        $invoice = $this->invoice($company, '5265877635-20261105-BBBBBBBBBBBB-AF', 'FV/11/2026', 50);
        $tx = $this->debit($company, 50, '2026-11-06', 'zapłata fv/11/2026');

        app(PaymentCodeProposer::class)->proposeForPage(collect([$tx->fresh()]), $admin);

        $link = CostLink::query()->sole();
        $this->assertSame(PaymentCodeProposer::METHOD_KSEF, $link->match_method);
        $this->assertSame($invoice->id, $link->ksef_invoice_id);
        $this->assertNull($link->cost_entry_id);
        $this->assertSame(CostLink::STATUS_PROPOSED, $link->status);

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => '2026-11'])
            ->assertViewHas('ksefProposedOnPage', 1)
            ->assertSee('Pokaż propozycję KSeF: FV/11/2026')
            ->assertSeeHtml('data-ksef-tx="'.$tx->id.'"')
            ->assertSee('Dostawca')
            ->assertSee('Zatwierdź propozycję KSeF')
            ->assertSee('Odrzuć propozycję KSeF')
            ->call('confirmCostLink', $link->id)
            ->assertDispatched('bank-proposals-reviewed', accepted: true, count: 1, categories: [])
            ->assertDontSee('Pokaż propozycję KSeF: FV/11/2026')
            ->assertDontSeeHtml('class="bank-proposal"')
            ->assertSee('Odłącz fakturę KSeF');
    }

    private function entry(Company $company, string $name, float $amount, string $category): CostEntry
    {
        return CostEntry::create([
            'company_id' => $company->id,
            'name' => $name,
            'amount' => $amount,
            'currency' => 'PLN',
            'incurred_date' => '2026-11-05',
            'period_year' => 2026,
            'period_month' => 11,
            'category' => $category,
            'classification_manual' => true,
            'financially_irrelevant' => false,
        ]);
    }

    private function invoice(Company $company, string $ksefNumber, string $invoiceNumber, float $gross): KsefInvoice
    {
        return KsefInvoice::create([
            'company_id' => $company->id,
            'environment' => 'test',
            'subject_role' => KsefInvoice::ROLE_BUYER,
            'ksef_number' => $ksefNumber,
            'invoice_number' => $invoiceNumber,
            'invoice_type' => 'Vat',
            'issue_date' => '2026-11-04',
            'seller_nip' => '5555555555',
            'seller_name' => 'Dostawca',
            'buyer_identifier_type' => 'Nip',
            'buyer_identifier' => '5265877635',
            'buyer_name' => $company->name,
            'net_amount' => round($gross / 1.23, 2),
            'gross_amount' => $gross,
            'vat_amount_pln' => round($gross - ($gross / 1.23), 2),
            'currency' => 'PLN',
            'invoice_hash' => base64_encode(substr(md5($ksefNumber), 0, 12)),
            'metadata' => [],
            'xml_status' => KsefInvoice::XML_PENDING,
        ]);
    }

    private function debit(Company $company, float $amount, string $date, string $info): BankTransaction
    {
        $account = BankAccount::query()->where('company_id', $company->id)->first()
            ?? BankAccount::create([
                'company_id' => $company->id,
                'name' => 'Rachunek',
                'account_identification' => 'PL'.str_pad((string) $company->id, 26, '0', STR_PAD_LEFT),
                'iban' => 'PL'.str_pad((string) $company->id, 26, '0', STR_PAD_LEFT),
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
