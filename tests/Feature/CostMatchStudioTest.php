<?php

namespace Tests\Feature;

use App\Livewire\CostMatchStudio;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\User;
use App\Services\Bank\Mt940Importer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CostMatchStudioTest extends TestCase
{
    use RefreshDatabase;

    private const SAMPLE = <<<'MT'
{4:
:20:REF001
:25:PL61109010140000071219812874
:28C:1/1
:60F:C261101PLN500,00
:61:2611021102DR100,00NTRFABC//XYZ
:86:Serwis auta FV/1/2026
:62F:C261102PLN400,00
-}
MT;

    public function test_edi_proposes_pair_and_accepting_inherits_category(): void
    {
        Storage::fake('local');
        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $company = Company::create(['name' => 'Studio Co', 'nip' => '5265877635', 'active_from' => '2025-01-01']);
        app(Mt940Importer::class)->importString(self::SAMPLE, $company, null, 'wyciag.sta');
        $tx = BankTransaction::query()->sole();
        $tx->update(['financially_irrelevant' => false, 'category' => null, 'classification_manual' => false]);

        $base = [
            'company_id' => $company->id,
            'amount' => 100,
            'currency' => 'PLN',
            'incurred_date' => '2026-11-02',
            'period_year' => 2026,
            'period_month' => 11,
            'financially_irrelevant' => false,
        ];
        $best = CostEntry::create($base + ['name' => 'Serwis auta', 'source_type' => CostEntry::SOURCE_REPAIR, 'category' => 'fleet.repair']);
        CostEntry::create($base + ['name' => 'Opłata', 'incurred_date' => '2026-11-20', 'source_type' => CostEntry::SOURCE_FIXED, 'category' => 'overhead.other']);

        $this->actingAs($admin)
            ->get('/dashboard2/dopasowania?period=2026-11')
            ->assertOk()
            ->assertSee('Studio dopasowań')
            ->assertSee('Uruchom dopasowanie')
            ->assertSee('Silnik zależności')
            ->assertSee('Lista płac');

        $studio = Livewire::actingAs($admin)
            ->test(CostMatchStudio::class, ['period' => '2026-11'])
            ->call('scan')
            ->assertSet('scanned', true)
            ->assertSee('Serwis auta')
            ->assertSee('Kwota co do grosza')
            ->assertSee('Nazwa kosztu w opisie przelewu')
            ->assertSee('Naprawy / serwis')
            ->assertSee('Inna propozycja');

        $studio->call('reject', $tx->id)
            ->assertSet("picks.{$tx->id}", 1)
            ->assertSee('Opłata')
            ->call('restore', $tx->id)
            ->call('reject', $tx->id)
            ->call('reject', $tx->id)
            ->assertSet("decisions.{$tx->id}", 'rejected')
            ->call('restore', $tx->id)
            ->assertSet("picks.{$tx->id}", 0)
            ->call('accept', $tx->id)
            ->assertSet("decisions.{$tx->id}", 'accepted')
            ->assertSee('Zmapowano');

        $link = CostLink::query()->sole();
        $this->assertSame($best->id, $link->cost_entry_id);
        $this->assertSame(CostLink::STATUS_CONFIRMED, $link->status);
        $this->assertSame('edi', $link->match_method);
        $this->assertSame('fleet.repair', $tx->fresh()->category);
    }
}
