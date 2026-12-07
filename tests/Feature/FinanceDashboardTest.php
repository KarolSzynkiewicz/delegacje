<?php

namespace Tests\Feature;

use App\Livewire\FinanceDashboard;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\KsefSyncRun;
use App\Models\User;
use App\Services\Bank\Mt940Importer;
use App\Services\Finance\MonthCloseReport;
use App\Support\CostTaxonomy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const SAMPLE = <<<'MT'
{4:
:20:REF001
:25:PL61109010140000071219812874
:28C:1/1
:60F:C261101PLN500,00
:61:2611021102DR100,00NTRFABC//XYZ
:86:Zapłata FV/1/2026
:61:2611051105DR40,00NTRFABD//XYZ
:86:Zapłata FV/2/2026
:62F:C261105PLN360,00
-}
MT;

    public function test_month_report_counts_sources_and_mapping(): void
    {
        Storage::fake('local');
        $bankowa = Company::create(['name' => 'Bankowa', 'nip' => '5265877635', 'active_from' => '2025-01-01']);
        $druga = Company::create(['name' => 'Druga', 'nip' => '7010007000', 'active_from' => '2025-01-01']);
        app(Mt940Importer::class)->importString(self::SAMPLE, $bankowa, null, 'wyciag.sta');

        $first = BankTransaction::query()->where('amount', 100)->sole();
        $first->update([
            'financially_irrelevant' => false,
            'category' => array_key_first(CostTaxonomy::leafOptions()),
            'invoice_path' => 'invoices/fv1.pdf',
        ]);
        BankTransaction::query()->where('amount', 40)->update(['financially_irrelevant' => false]);

        KsefSyncRun::create([
            'company_id' => $druga->id,
            'environment' => 'test',
            'subject_role' => 'BUYER',
            'date_type' => 'Invoicing',
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'status' => KsefSyncRun::STATUS_SUCCESS,
        ]);

        $report = app(MonthCloseReport::class)->forMonth(2026, 11);

        $this->assertSame(2, $report['companies_total']);
        $this->assertSame(2, $report['operations']);
        $this->assertSame(['done' => 1, 'total' => 2, 'percent' => 50], $report['metrics']['statements']);
        $this->assertSame(['done' => 1, 'total' => 2, 'percent' => 50], $report['metrics']['ksef']);
        $this->assertSame(['done' => 1, 'total' => 2, 'percent' => 50], $report['metrics']['documents']);
        $this->assertSame(['done' => 1, 'total' => 2, 'percent' => 50], $report['metrics']['categories']);
        $this->assertSame(['done' => 0, 'total' => 2, 'percent' => 0], $report['metrics']['system']);
        $this->assertSame(40, $report['readiness']);

        $byName = collect($report['companies'])->keyBy('name');
        $this->assertSame('ok', $byName['Bankowa']['statement']['state']);
        $this->assertSame(1, $byName['Bankowa']['statement']['covered']);
        $this->assertSame(1, $byName['Bankowa']['statement']['accounts']);
        $this->assertSame('none', $byName['Druga']['statement']['state']);
        $this->assertSame('gap', $byName['Bankowa']['ksef']['state']);
        $this->assertSame('ok', $byName['Druga']['ksef']['state']);

        // Drugi rachunek bez wyciągu — spółka ma częściowy, nie „jakikolwiek = komplet”.
        BankAccount::create([
            'company_id' => $bankowa->id,
            'name' => 'EUR',
            'account_identification' => 'PL61109010140000071219812875',
            'iban' => 'PL61109010140000071219812875',
            'currency' => 'EUR',
            'is_active' => true,
        ]);
        $partial = app(MonthCloseReport::class)->forMonth(2026, 11);
        $bankowaRow = collect($partial['companies'])->firstWhere('name', 'Bankowa');
        $this->assertSame('gap', $bankowaRow['statement']['state']);
        $this->assertSame(1, $bankowaRow['statement']['covered']);
        $this->assertSame(2, $bankowaRow['statement']['accounts']);
        $this->assertSame(['done' => 0, 'total' => 2, 'percent' => 0], $partial['metrics']['statements']);

        $foreign = Company::create([
            'name' => 'Foreign GmbH',
            'nip' => '5252445767',
            'country' => 'DE',
            'requires_ksef' => false,
            'active_from' => '2025-01-01',
        ]);
        $withForeign = app(MonthCloseReport::class)->forMonth(2026, 11);
        $this->assertSame(['done' => 1, 'total' => 2, 'percent' => 50], $withForeign['metrics']['ksef']);
        $foreignRow = collect($withForeign['companies'])->firstWhere('id', $foreign->id);
        $this->assertSame('skip', $foreignRow['ksef']['state']);

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $this->actingAs($admin)
            ->get('/dashboard2?period=2026-11')
            ->assertOk()
            ->assertSee('Domknięcie miesiąca')
            ->assertSee('Listopad 2026')
            ->assertSee('Bankowa')
            ->assertSee('Spółka po spółce');

        Livewire::actingAs($admin)
            ->test(FinanceDashboard::class, ['period' => '2026-11'])
            ->assertSee('data-fd-metric="documents"', false)
            ->call('previousMonth')
            ->assertSet('period', '2026-10')
            ->assertSee('Październik 2026');
    }
}
