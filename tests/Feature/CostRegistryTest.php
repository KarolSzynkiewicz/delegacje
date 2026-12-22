<?php

namespace Tests\Feature;

use App\Livewire\BankTransactionsTable;
use App\Livewire\CostRegistryTable;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\CostPaymentBatch;
use App\Models\FixedCostEntry;
use App\Models\KsefInvoice;
use App\Models\Project;
use App\Models\ProjectVariableCost;
use App\Models\TransportCost;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleRepair;
use App\Services\VehicleRepairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CostRegistryTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);

        $this->admin = User::factory()->create();
        $adminRole = \Spatie\Permission\Models\Role::where('name', 'administrator')->first();
        if ($adminRole) {
            $this->admin->assignRole($adminRole);
        }
    }

    public function test_index_page_renders(): void
    {
        $this->actingAs($this->admin)
            ->get(route('cost-registry.index'))
            ->assertOk()
            ->assertSee('Koszty')
            ->assertSee('Eksport CSV')
            ->assertSee('Szablony cykliczne')
            ->assertSee('Faktury KSeF')
            ->assertSee('Wyciągi bankowe')
            ->assertSee('Dopasowania')
            ->assertSee('+ Dodaj koszt')
            ->assertSee('Wyciąg do mapowania')
            ->assertDontSee('Dodaj wiele')
            ->assertDontSee('+ z projektu');
    }

    public function test_show_page_renders_manual_cost_entry(): void
    {
        $entry = $this->manualEntry('Leasing demo show', 3013.5);

        $this->actingAs($this->admin)
            ->get(route('cost-registry.show', $entry))
            ->assertOk()
            ->assertSee('Leasing demo show')
            ->assertSee('3 013,50')
            ->assertSee('Rejestr kosztów');

        $this->assertSame(
            route('cost-registry.show', $entry),
            $entry->detailUrl()
        );
    }

    public function test_export_csv_respects_filters_and_uses_excel_format(): void
    {
        $company = Company::create(['name' => 'Alfa Sp. z o.o.', 'nip' => '1111111111']);

        $kept = $this->fixedCost([
            'name' => 'Czynsz marcowy',
            'amount' => 1234.5,
            'currency' => 'PLN',
            'accounting_date' => '2026-03-05',
        ]);
        $this->entryFor($kept)->update([
            'company_id' => $company->id,
            'comment' => 'Faktura 3/2026',
        ]);

        $otherMonth = $this->fixedCost([
            'name' => 'Czynsz kwietniowy',
            'amount' => 99,
            'accounting_date' => '2026-04-02',
            'period_start' => '2026-04-01',
            'period_end' => '2026-04-30',
        ]);
        $this->entryFor($otherMonth)->update(['period_month' => 4]);

        $irrelevant = $this->projectCost([
            'name' => 'Przesunięcie wewnętrzne',
            'amount' => 10,
            'incurred_date' => '2026-03-18',
        ]);
        $this->entryFor($irrelevant)->update(['financially_irrelevant' => true, 'period_month' => 3]);

        $response = $this->actingAs($this->admin)
            ->get(route('cost-registry.export-csv', [
                'monthFilter' => '3',
                'yearFilter' => '2026',
                'currencyFilter' => 'PLN',
            ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $disposition = $response->headers->get('content-disposition');
        $this->assertStringContainsString('rejestr-kosztow-2026-03-pln.csv', (string) $disposition);

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Nazwa;Kategoria;Dotyczy;Data;Kwota;Waluta;Komentarz;KSeF;Bank', $csv);
        $this->assertStringContainsString('"Czynsz marcowy";"Najmy / lokale — Czynsz biura";"Biuro (czynsze biurowe, media)";2026-03-05;1234,50;PLN;"Faktura 3/2026"', $csv);
        $this->assertStringContainsString('"Przesunięcie wewnętrzne";', $csv);
        $this->assertStringNotContainsString('Czynsz kwietniowy', $csv);
    }

    public function test_export_csv_requires_view_permission(): void
    {
        $this->fixedCost(['name' => 'Ukryty koszt']);

        $viewer = User::factory()->create();
        $role = \Spatie\Permission\Models\Role::create(['name' => 'eksport-kosztow', 'guard_name' => 'web']);
        $role->givePermissionTo(
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'cost-registry.view', 'guard_name' => 'web'])
        );
        $viewer->assignRole($role);

        $ok = $this->actingAs($viewer)->get(route('cost-registry.export-csv'));
        $ok->assertOk();
        $this->assertStringContainsString('Ukryty koszt', $ok->streamedContent());

        $stranger = User::factory()->create();
        $stranger->assignRole(
            \Spatie\Permission\Models\Role::create(['name' => 'bez-rejestru-kosztow', 'guard_name' => 'web'])
        );

        $this->actingAs($stranger)
            ->get(route('cost-registry.export-csv'))
            ->assertForbidden();
    }

    public function test_legacy_cost_invoice_route_still_downloads_existing_file(): void
    {
        Storage::fake('private');
        Storage::fake('local');

        $withFile = $this->entryFor($this->fixedCost(['name' => 'Czynsz z załącznikiem']));
        Storage::disk('local')->put('cost-invoices/fv.pdf', 'pdf');
        $withFile->update([
            'invoice_path' => 'cost-invoices/fv.pdf',
            'invoice_original_name' => 'fv.pdf',
        ]);

        $this->actingAs($this->admin)
            ->get(route('cost-registry.invoice', $withFile))
            ->assertOk();

        $without = $this->entryFor($this->fixedCost(['name' => 'Media bez załącznika']));
        $this->actingAs($this->admin)
            ->get(route('cost-registry.invoice', $without))
            ->assertNotFound();
    }

    public function test_deleting_source_removes_invoice_file(): void
    {
        Storage::fake('private');
        Storage::fake('local');

        $fixed = $this->fixedCost(['name' => 'Czynsz']);
        $entry = $this->entryFor($fixed);
        Storage::disk('private')->put('cost-invoices/fv.pdf', 'pdf');
        $entry->update([
            'invoice_path' => 'cost-invoices/fv.pdf',
            'invoice_original_name' => 'fv.pdf',
        ]);

        $fixed->delete();

        $this->assertDatabaseCount('cost_entries', 0);
        Storage::disk('private')->assertMissing('cost-invoices/fv.pdf');
    }

    public function test_each_source_type_gets_a_registry_entry_on_create(): void
    {
        $fixed = $this->fixedCost(['name' => 'Czynsz biurowy', 'accounting_date' => '2026-03-05']);
        $project = $this->projectCost(['name' => 'Rusztowania', 'incurred_date' => '2026-04-12']);
        $transport = $this->transportCost(['description' => null, 'cost_type' => 'fuel', 'cost_date' => '2026-05-20']);
        $repair = $this->repair(['price' => 1500, 'end_date' => '2026-06-30']);

        $this->assertDatabaseCount('cost_entries', 4);

        $this->assertDatabaseHas('cost_entries', [
            'source_type' => CostEntry::SOURCE_FIXED,
            'source_id' => $fixed->id,
            'name' => 'Czynsz biurowy',
            'period_year' => 2026,
            'period_month' => 3,
            'company_id' => null,
            'financially_irrelevant' => false,
            'category' => 'overhead.other',
            'mpk_type' => CostEntry::MPK_COMPANY,
        ]);
        $this->assertDatabaseHas('cost_entries', [
            'source_type' => CostEntry::SOURCE_PROJECT,
            'source_id' => $project->id,
            'name' => 'Rusztowania',
            'period_month' => 4,
            'category' => 'project.material',
            'concernable_type' => 'project',
            'concernable_id' => $project->project_id,
        ]);
        $this->assertDatabaseHas('cost_entries', [
            'source_type' => CostEntry::SOURCE_TRANSPORT,
            'source_id' => $transport->id,
            'name' => 'Paliwo',
            'period_month' => 5,
            'category' => 'transport.fuel',
        ]);
        $this->assertDatabaseHas('cost_entries', [
            'source_type' => CostEntry::SOURCE_REPAIR,
            'source_id' => $repair->id,
            'name' => 'Serwis '.$repair->vehicle->registration_number,
            'period_month' => 6,
            'category' => 'fleet.repair',
            'concernable_type' => 'vehicle',
            'concernable_id' => $repair->vehicle_id,
        ]);
    }

    public function test_source_update_does_not_overwrite_registry_name_or_period(): void
    {
        $fixed = $this->fixedCost(['name' => 'Czynsz', 'accounting_date' => '2026-03-05']);
        $entry = $this->entryFor($fixed);
        $entry->update(['name' => 'Czynsz — biuro Gdańsk', 'period_month' => 4]);

        $fixed->update(['name' => 'Czynsz zmieniony', 'amount' => 2222, 'accounting_date' => '2026-08-01']);

        $entry->refresh();
        $this->assertSame('Czynsz — biuro Gdańsk', $entry->name);
        $this->assertSame(4, $entry->period_month);
        $this->assertSame(2222.0, $entry->amount());
    }

    public function test_repair_copy_in_fixed_costs_is_not_counted_twice(): void
    {
        $vehicle = Vehicle::factory()->create();
        $repair = app(VehicleRepairService::class)->startRepair($vehicle, [
            'action_type' => 'repair',
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-03',
            'price' => 900,
            'currency' => 'PLN',
        ]);

        $repair->refresh();
        $this->assertNotNull($repair->fixed_cost_entry_id, 'Serwis z ceną i datą końca tworzy kopię w kosztach stałych.');

        $this->assertDatabaseCount('cost_entries', 1);
        $this->assertDatabaseHas('cost_entries', [
            'source_type' => CostEntry::SOURCE_REPAIR,
            'source_id' => $repair->id,
        ]);
        $this->assertDatabaseMissing('cost_entries', [
            'source_type' => CostEntry::SOURCE_FIXED,
            'source_id' => $repair->fixed_cost_entry_id,
        ]);
    }

    public function test_repair_without_price_is_not_registered(): void
    {
        $this->repair(['price' => null, 'end_date' => null]);

        $this->assertDatabaseCount('cost_entries', 0);
    }

    public function test_deleting_source_removes_registry_entry(): void
    {
        $transport = $this->transportCost();
        $this->assertDatabaseCount('cost_entries', 1);

        $transport->delete();

        $this->assertDatabaseCount('cost_entries', 0);
    }

    public function test_totals_include_all_system_entries_and_keep_currencies_apart(): void
    {
        $this->fixedCost(['name' => 'A', 'amount' => 100, 'currency' => 'PLN']);
        $this->projectCost(['name' => 'B', 'amount' => 50, 'currency' => 'PLN']);
        $this->transportCost(['amount' => 70, 'currency' => 'EUR']);
        $repair = $this->repair(['price' => 30, 'currency' => 'EUR']);

        // Istotność na cost_entry nie wpływa już na sumę rejestru (P&L = bank).
        $this->entryFor($repair)->update(['financially_irrelevant' => true]);

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->assertViewHas('summary', fn (array $summary) => $summary['totals'] === ['EUR' => 100.0, 'PLN' => 150.0]
                && $summary['count'] === 4);
    }

    public function test_filters_by_category_group_month_and_currency(): void
    {
        $this->fixedCost(['name' => 'Styczniowy PLN', 'accounting_date' => '2026-01-10', 'currency' => 'PLN']);
        $this->transportCost(['description' => 'Lutowy EUR', 'cost_date' => '2026-02-10', 'currency' => 'EUR']);

        $component = Livewire::actingAs($this->admin)->test(CostRegistryTable::class);

        $component->set('categoryGroupFilter', 'transport')
            ->assertSee('Lutowy EUR')
            ->assertDontSee('Styczniowy PLN')
            ->set('categoryGroupFilter', '');

        $component->set('categoryFilter', 'transport.fuel')
            ->assertSee('Lutowy EUR')
            ->assertDontSee('Styczniowy PLN')
            ->set('categoryFilter', '');

        $component->set('monthFilter', '1')
            ->assertSee('Styczniowy PLN')
            ->assertDontSee('Lutowy EUR')
            ->set('monthFilter', '');

        $component->set('currencyFilter', 'EUR')
            ->assertSee('Lutowy EUR')
            ->assertDontSee('Styczniowy PLN');
    }

    public function test_legacy_cost_indexes_redirect_to_unified_list(): void
    {
        $this->actingAs($this->admin)
            ->get(route('project-variable-costs.index'))
            ->assertRedirect(route('cost-registry.index', ['categoryGroupFilter' => 'project']));

        $this->actingAs($this->admin)
            ->get(route('fixed-costs.index'))
            ->assertRedirect(route('cost-registry.index'));

        $this->actingAs($this->admin)
            ->get(route('fixed-costs.tab.templates'))
            ->assertOk();
    }

    public function test_existing_row_category_is_read_only_and_follows_source(): void
    {
        $transport = $this->transportCost(['cost_type' => 'ticket', 'description' => 'Bilet PKP']);
        $entry = $this->entryFor($transport);
        $this->assertSame('transport.ticket', $entry->category);
        $this->assertFalse($entry->classification_manual);

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->call('openCategoryPicker', (string) $entry->id)
            ->assertForbidden();

        $entry->refresh();
        $this->assertSame('transport.ticket', $entry->category);

        $transport->update(['amount' => 88.5, 'cost_type' => 'fuel', 'description' => 'Paliwo']);
        $entry->refresh();

        $this->assertSame(88.5, $entry->amount());
        $this->assertSame('transport.fuel', $entry->category);
        $this->assertFalse($entry->classification_manual);
    }

    public function test_inline_draft_creates_standalone_cost(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->call('startDraft')
            ->assertSet('showDraft', true)
            ->set('draft.name', 'Ręczny koszt biura')
            ->set('draft.amount', '150,50')
            ->set('draft.currency', 'PLN')
            ->set('draft.category', 'rent.office')
            ->set('draft.comment', 'Bez źródła')
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->assertSet('showDraft', false);

        $this->assertDatabaseHas('cost_entries', [
            'name' => 'Ręczny koszt biura',
            'source_type' => null,
            'source_id' => null,
            'category' => 'rent.office',
            'classification_manual' => 1,
            'company_id' => null,
            'period_year' => (int) now()->format('Y'),
            'period_month' => (int) now()->format('n'),
            'comment' => 'Bez źródła',
        ]);
    }

    public function test_existing_row_concernable_is_read_only(): void
    {
        $transport = $this->transportCost(['cost_type' => 'ticket', 'description' => 'Bilet']);
        $entry = $this->entryFor($transport);
        $beforeType = $entry->concernable_type;
        $beforeId = $entry->concernable_id;

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->call('openConcernablePicker', (string) $entry->id)
            ->assertForbidden();

        $entry->refresh();
        $this->assertSame($beforeType, $entry->concernable_type);
        $this->assertSame($beforeId, $entry->concernable_id);
    }

    public function test_edit_saves_wrapper_fields_only(): void
    {
        $fixed = $this->fixedCost(['name' => 'Oryginalna nazwa', 'amount' => 123]);
        $entry = $this->entryFor($fixed);

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->assertSet("rows.{$entry->id}.name", 'Oryginalna nazwa')
            ->set("rows.{$entry->id}.name", '  Nazwa z rejestru ')
            ->set("rows.{$entry->id}.comment", 'Przelew wewnątrz holdingu')
            ->assertHasNoErrors()
            ->assertDispatched('cost-registry-saved')
            ->assertSet("rows.{$entry->id}.name", 'Nazwa z rejestru');

        $entry->refresh();
        $this->assertSame('Nazwa z rejestru', $entry->name);
        $this->assertSame('Przelew wewnątrz holdingu', $entry->comment);

        $fixed->refresh();
        $this->assertSame('Oryginalna nazwa', $fixed->name);
        $this->assertSame(123.0, (float) $fixed->amount);
    }

    public function test_edit_requires_update_permission(): void
    {
        $viewer = User::factory()->create();
        $role = \Spatie\Permission\Models\Role::create(['name' => 'podglad-kosztow', 'guard_name' => 'web']);
        $role->givePermissionTo(
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'cost-registry.view', 'guard_name' => 'web'])
        );
        $viewer->assignRole($role);

        $entry = $this->entryFor($this->fixedCost());

        Livewire::actingAs($viewer)
            ->test(CostRegistryTable::class)
            ->assertSee('Koszt stały')
            ->set("rows.{$entry->id}.name", 'Próba zmiany')
            ->assertForbidden();

        $this->assertNotSame('Próba zmiany', $entry->fresh()->name);
    }

    public function test_inline_edit_rejects_empty_name_and_keeps_old_value(): void
    {
        $entry = $this->entryFor($this->fixedCost(['name' => 'Stała nazwa']));

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->set("rows.{$entry->id}.name", '   ')
            ->assertHasErrors(["rows.{$entry->id}.name"]);

        $this->assertSame('Stała nazwa', $entry->fresh()->name);
    }

    public function test_create_many_page_renders(): void
    {
        $this->actingAs($this->admin)
            ->get(route('cost-registry.create-many'))
            ->assertOk()
            ->assertSee('Dodaj wiele kosztów')
            ->assertSee('Spółkę wybierasz raz u góry')
            ->assertDontSee('>Spółka</th>', false);
    }

    public function test_store_many_creates_fixed_costs_with_registry_fields(): void
    {
        $company = Company::create(['name' => 'Gamma Sp. z o.o.', 'nip' => '5555555555']);

        $this->actingAs($this->admin)
            ->post(route('cost-registry.store-many'), [
                'company_id' => (string) $company->id,
                'entries' => [
                    [
                        'accounting_date' => '2026-10-05',
                        'name' => 'Czynsz biuro',
                        'amount' => '4500',
                        'currency' => 'pln',
                        'period' => '2026-10',
                        'category' => 'office',
                        'comment' => 'Faktura 10/2026',
                    ],
                    [
                        'accounting_date' => '2026-10-07',
                        'name' => 'Przelew wewnętrzny',
                        'amount' => '12000.50',
                        'currency' => 'EUR',
                        'period' => '2026-09',
                        'category' => '',
                        'comment' => '',
                    ],
                ],
            ])
            ->assertRedirect(route('cost-registry.index'))
            ->assertSessionHas('success');

        $this->assertSame(2, FixedCostEntry::count());
        $this->assertSame(2, CostEntry::count());

        $first = FixedCostEntry::where('name', 'Czynsz biuro')->firstOrFail();
        $this->assertSame('PLN', $first->currency);
        $this->assertSame('office', $first->category);
        $this->assertSame('2026-10-01', $first->period_start->format('Y-m-d'));
        $this->assertSame('2026-10-31', $first->period_end->format('Y-m-d'));

        $firstEntry = $this->entryFor($first);
        $this->assertSame($company->id, $firstEntry->company_id);
        $this->assertSame(2026, $firstEntry->period_year);
        $this->assertSame(10, $firstEntry->period_month);
        $this->assertSame('Faktura 10/2026', $firstEntry->comment);
        $this->assertFalse($firstEntry->financially_irrelevant);

        $second = FixedCostEntry::where('name', 'Przelew wewnętrzny')->firstOrFail();
        $secondEntry = $this->entryFor($second);
        $this->assertSame($company->id, $secondEntry->company_id, 'Spółka z batcha dotyczy wszystkich wierszy.');
        $this->assertSame(9, $secondEntry->period_month);
        $this->assertNull($secondEntry->comment);
        $this->assertFalse($secondEntry->financially_irrelevant);
    }

    public function test_store_many_validates_rows_and_creates_nothing(): void
    {
        $this->actingAs($this->admin)
            ->from(route('cost-registry.create-many'))
            ->post(route('cost-registry.store-many'), [
                'entries' => [
                    ['accounting_date' => '2026-10-05', 'name' => 'OK', 'amount' => '10', 'currency' => 'PLN', 'period' => '2026-10'],
                    ['accounting_date' => '2026-10-05', 'name' => '', 'amount' => '-1', 'currency' => 'PLN', 'period' => '2026-13'],
                ],
            ])
            ->assertRedirect(route('cost-registry.create-many'))
            ->assertSessionHasErrors(['entries.1.name', 'entries.1.amount', 'entries.1.period']);

        $this->assertSame(0, FixedCostEntry::count());
        $this->assertSame(0, CostEntry::count());
    }

    private function entryFor(\Illuminate\Database\Eloquent\Model $source): CostEntry
    {
        return CostEntry::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fixedCost(array $overrides = []): FixedCostEntry
    {
        return FixedCostEntry::create(array_merge([
            'name' => 'Koszt stały',
            'amount' => 1000,
            'currency' => 'PLN',
            'category' => 'office',
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-31',
            'accounting_date' => '2026-03-05',
        ], $overrides));
    }

    public function test_registry_links_a_ksef_invoice_to_a_cost_before_any_bank_transfer(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => '5265877635']);
        $entry = $this->manualEntry('Leasing przed przelewem', 3013.5);
        $entry->update(['company_id' => $company->id]);

        $invoice = KsefInvoice::create([
            'company_id' => $company->id,
            'environment' => 'test',
            'subject_role' => KsefInvoice::ROLE_BUYER,
            'ksef_number' => '5265877635-20270111-BBBBBBBBBBBB-AF',
            'invoice_number' => 'FV/DEMO/2027/01/011',
            'invoice_type' => 'Vat',
            'issue_date' => '2027-01-11',
            'seller_nip' => '1111111111',
            'seller_name' => 'BusRent',
            'buyer_identifier_type' => 'Nip',
            'buyer_identifier' => '5265877635',
            'buyer_name' => 'Alfa',
            'net_amount' => 2450,
            'gross_amount' => 3013.5,
            'vat_amount_pln' => 563.5,
            'currency' => 'PLN',
            'invoice_hash' => base64_encode('ksef-cost'),
            'metadata' => [],
            'xml_status' => KsefInvoice::XML_PENDING,
        ]);

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->assertSee('+ KSeF')
            ->call('openKsefPicker', $entry->id)
            ->assertSet('ksefAmountMin', '3 013,50')
            ->assertSet('ksefAmountMax', '3 013,50')
            ->assertSee('FV/DEMO/2027/01/011')
            ->call('pickKsefLink', $invoice->id)
            ->assertSet('ksefPickerFor', null);

        $link = CostLink::query()->where('cost_entry_id', $entry->id)->first();
        $this->assertNotNull($link);
        $this->assertSame($invoice->id, $link->ksef_invoice_id);
        $this->assertNull($link->bank_transaction_id);
        $this->assertSame(CostLink::STATUS_CONFIRMED, $link->status);

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->assertSee('FV/DEMO/2027/01/011')
            ->call('unlinkKsefLink', $link->id);

        $this->assertDatabaseMissing('cost_links', ['id' => $link->id]);
    }

    public function test_registry_maps_a_cost_only_to_a_debit_on_the_chosen_statement(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => '5265877635']);
        $chosen = $this->statement($company, 'wyciag-pazdziernik.sta');
        $other = $this->statement($company, 'wyciag-listopad.sta');

        $match = $this->movement($chosen, 400, 'D', '2026-10-12', 'Wypłata Anna');
        $this->movement($chosen, 90, 'C', '2026-10-13', 'Wpływ od klienta');
        $foreign = $this->movement($other, 400, 'D', '2026-10-12', 'Obca wypłata');

        $entry = CostEntry::create([
            'company_id' => $company->id,
            'name' => 'Payroll Anna',
            'amount' => 400,
            'currency' => 'PLN',
            'incurred_date' => '2026-10-12',
            'period_year' => 2026,
            'period_month' => 10,
            'category' => 'labor.payroll',
            'classification_manual' => true,
            'financially_irrelevant' => false,
        ]);

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->assertSee('LP')
            ->assertSee('Nieopłacono')
            ->assertSee('+ Z wyciągu')
            ->call('openBankPicker', $entry->id)
            ->assertSee('Najpierw wskaż wyciąg')
            ->set('statementFilter', (string) $chosen->id)
            ->assertSee('Wypłata Anna')
            ->assertDontSee('Wpływ od klienta')
            ->assertDontSee('Obca wypłata');

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->set('statementFilter', (string) $chosen->id)
            ->call('openBankPicker', $entry->id)
            ->call('pickBankLink', $foreign->id)
            ->assertStatus(404);
        $this->assertSame(0, CostLink::query()->count());

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->set('statementFilter', (string) $chosen->id)
            ->call('openBankPicker', $entry->id)
            ->set('bankPickerSearch', 'Obca')
            ->assertDontSee('Obca wypłata')
            ->set('bankPickerSearch', 'Anna')
            ->call('pickBankLink', $match->id)
            ->assertHasNoErrors()
            ->assertSet('bankPickerFor', null)
            ->assertSee('Opłacono')
            ->assertSee('Wypłata Anna');

        $link = CostLink::query()->sole();
        $this->assertSame($entry->id, $link->cost_entry_id);
        $this->assertSame($match->id, $link->bank_transaction_id);
        $this->assertSame(CostLink::STATUS_CONFIRMED, $link->status);

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->call('unlinkBankLink', $link->id)
            ->assertHasNoErrors();

        $this->assertSame(0, CostLink::query()->count());
    }

    public function test_search_finds_bank_rows_and_costs_by_amount(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => '5265877635']);
        $import = $this->statement($company, 'wyciag.sta');
        $this->movement($import, 1234.50, 'D', '2026-11-12', 'PlatnoscCzynsz');
        $this->movement($import, 10, 'D', '2026-11-12', 'PlatnoscKawa');
        $splitParent = $this->movement($import, 100, 'D', '2026-11-13', 'PlatnoscSplit');
        $splitParent->replaceSplits([
            ['amount' => '60.00', 'period' => '2026-11'],
            ['amount' => '40.00', 'period' => '2026-11'],
        ]);

        CostEntry::create([
            'company_id' => $company->id,
            'name' => 'KosztBiuro',
            'amount' => 1234.50,
            'currency' => 'PLN',
            'incurred_date' => '2026-11-12',
            'period_year' => 2026,
            'period_month' => 11,
            'category' => 'overhead.other',
            'classification_manual' => true,
            'financially_irrelevant' => false,
        ]);
        CostEntry::create([
            'company_id' => $company->id,
            'name' => 'KosztHerbata',
            'amount' => 10,
            'currency' => 'PLN',
            'incurred_date' => '2026-11-12',
            'period_year' => 2026,
            'period_month' => 11,
            'category' => 'overhead.other',
            'classification_manual' => true,
            'financially_irrelevant' => false,
        ]);

        Livewire::actingAs($this->admin)
            ->test(BankTransactionsTable::class, ['period' => '2026-11'])
            ->set('search', '1 234,50')
            ->assertSee('PlatnoscCzynsz')
            ->assertDontSee('PlatnoscKawa')
            ->set('search', '60,00')
            ->assertSee('PlatnoscSplit')
            ->assertDontSee('PlatnoscCzynsz')
            ->set('search', 'PlatnoscCzynsz')
            ->assertSee('PlatnoscCzynsz')
            ->assertDontSee('PlatnoscSplit');

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->set('search', '1234,50')
            ->assertSee('KosztBiuro')
            ->assertDontSee('KosztHerbata')
            ->set('search', 'KosztHerbata')
            ->assertSee('KosztHerbata')
            ->assertDontSee('KosztBiuro');
    }

    public function test_selected_costs_merge_into_one_zx_dropdown_and_keep_zz(): void
    {
        $first = $this->manualEntry('Faktura A', 100);
        $second = $this->manualEntry('Faktura B', 40);

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->set('selectedIds', [(string) $first->id, (string) $second->id])
            ->call('mergeSelectedIntoTransfer')
            ->assertHasNoErrors()
            ->assertSet('selectedIds', [])
            ->assertSee('Jeden przelew')
            ->assertSee('ZX')
            ->assertSee($first->paymentCode())
            ->assertSee($second->paymentCode())
            ->assertSee('Faktura A')
            ->assertSee('Faktura B')
            ->assertSee('140,00');

        $batch = CostPaymentBatch::query()->first();
        $this->assertNotNull($batch);
        $this->assertSame('ZX'.$batch->id, $batch->payment_code);
        $this->assertSame($batch->id, $first->fresh()->payment_batch_id);
        $this->assertSame($batch->id, $second->fresh()->payment_batch_id);
        $this->assertSame('ZZ'.$first->id, $first->fresh()->payment_code);
        $this->assertSame('ZZ'.$second->id, $second->fresh()->payment_code);

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->call('dissolvePaymentBatch', $batch->id)
            ->assertDontSee('Jeden przelew');

        $this->assertDatabaseCount('cost_payment_batches', 0);
        $this->assertNull($first->fresh()->payment_batch_id);
        $this->assertNull($second->fresh()->payment_batch_id);
    }

    public function test_zx_merge_rejects_one_item_and_mixed_currency(): void
    {
        $pln = $this->manualEntry('Tylko PLN', 10, 'PLN');
        $eur = $this->manualEntry('Tylko EUR', 10, 'EUR');

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->set('selectedIds', [(string) $pln->id])
            ->call('mergeSelectedIntoTransfer')
            ->assertHasErrors(['batch']);

        Livewire::actingAs($this->admin)
            ->test(CostRegistryTable::class)
            ->set('selectedIds', [(string) $pln->id, (string) $eur->id])
            ->call('mergeSelectedIntoTransfer')
            ->assertHasErrors(['batch']);

        $this->assertDatabaseCount('cost_payment_batches', 0);
        $this->assertNull($pln->fresh()->payment_batch_id);
    }

    private function manualEntry(string $name, float $amount, string $currency = 'PLN'): CostEntry
    {
        return CostEntry::create([
            'name' => $name,
            'amount' => $amount,
            'currency' => $currency,
            'incurred_date' => '2026-12-01',
            'period_year' => 2026,
            'period_month' => 12,
            'category' => 'other.uncategorized',
            'classification_manual' => true,
            'financially_irrelevant' => false,
        ]);
    }

    private function statement(Company $company, string $filename): BankStatementImport
    {
        $account = BankAccount::create([
            'company_id' => $company->id,
            'name' => 'Rachunek '.$filename,
            'account_identification' => 'PL'.str_pad((string) random_int(1, 999999), 26, '0', STR_PAD_LEFT),
            'iban' => 'PL'.str_pad((string) random_int(1, 999999), 26, '0', STR_PAD_LEFT),
            'currency' => 'PLN',
        ]);

        return BankStatementImport::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'format' => 'mt940',
            'original_filename' => $filename,
            'content_sha256' => hash('sha256', uniqid($filename, true)),
            'transaction_count' => 1,
            'created_count' => 1,
            'status' => BankStatementImport::STATUS_IMPORTED,
            'imported_at' => now(),
            'opening_balance_date' => '2026-10-01',
            'closing_balance_date' => '2026-10-31',
            'currency' => 'PLN',
        ]);
    }

    private function movement(BankStatementImport $import, float $amount, string $side, string $date, string $name): BankTransaction
    {
        return BankTransaction::create([
            'company_id' => $import->company_id,
            'bank_account_id' => $import->bank_account_id,
            'bank_statement_import_id' => $import->id,
            'value_date' => $date,
            'entry_date' => $date,
            'debit_credit' => $side,
            'amount' => $amount,
            'currency' => 'PLN',
            'counterparty_name' => $name,
            'information' => $name,
            'fingerprint' => hash('sha256', uniqid($name, true)),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function projectCost(array $overrides = []): ProjectVariableCost
    {
        return ProjectVariableCost::create(array_merge([
            'project_id' => Project::factory()->create()->id,
            'name' => 'Koszt projektowy',
            'amount' => 500,
            'currency' => 'PLN',
            'incurred_date' => '2026-04-12',
            'category' => 'material',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function transportCost(array $overrides = []): TransportCost
    {
        return TransportCost::create(array_merge([
            'cost_type' => 'fuel',
            'amount' => 300,
            'currency' => 'PLN',
            'cost_date' => '2026-05-20',
            'description' => 'Tankowanie',
            'created_by' => $this->admin->id,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function repair(array $overrides = []): VehicleRepair
    {
        return VehicleRepair::create(array_merge([
            'vehicle_id' => Vehicle::factory()->create()->id,
            'action_type' => 'repair',
            'start_date' => '2026-06-28',
            'end_date' => '2026-06-30',
            'price' => 1500,
            'currency' => 'PLN',
        ], $overrides));
    }
}
