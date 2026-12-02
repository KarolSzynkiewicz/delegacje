<?php

namespace Tests\Feature;

use App\Livewire\BankTransactionsTable;
use App\Models\BankAccount;
use App\Models\BankImportAttempt;
use App\Models\Company;
use App\Models\User;
use App\Services\Bank\Mt940Importer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BankImportCoverageTest extends TestCase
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
:62F:C261102PLN400,00
-}
MT;

    public function test_import_and_duplicate_attempt_are_logged_per_month(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Bankowa', 'nip' => '5265877635']);
        $importer = app(Mt940Importer::class);

        $importer->importString(self::SAMPLE, $company, null, 'wyciag.sta');
        $imported = BankImportAttempt::query()->sole();
        $this->assertSame(BankImportAttempt::IMPORTED, $imported->outcome);
        $this->assertSame(2026, $imported->period_year);
        $this->assertSame(11, $imported->period_month);

        $importer->importString(self::SAMPLE, $company, null, 'wyciag-kopia.sta');
        $this->assertSame(2, BankImportAttempt::query()->count());
        $this->assertSame(
            BankImportAttempt::NO_NEW,
            BankImportAttempt::query()->latest('id')->first()->outcome
        );
    }

    public function test_empty_month_can_be_marked_checked_and_past_gap_turns_green(): void
    {
        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $admin = User::factory()->create(['name' => 'Anna Import']);
        $admin->assignRole('administrator');

        $company = Company::create([
            'name' => 'Cicha',
            'nip' => '5265877635',
            'active_from' => now()->subYear()->toDateString(),
        ]);
        $account = BankAccount::create([
            'company_id' => $company->id,
            'name' => 'Rachunek',
            'account_identification' => 'PL61109010140000071219812874',
            'iban' => 'PL61109010140000071219812874',
            'currency' => 'PLN',
            'is_active' => true,
        ]);

        $past = now()->subMonth()->format('Y-m');
        $current = now()->format('Y-m');

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => $past])
            ->assertSee('0/1')
            ->assertSee('Impek')
            ->assertSee('Zobacz szczegóły')
            ->assertSee('bank-coverage__lead is-gap', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('inert', false)
            ->call('toggleCoverage')
            ->assertSee('aria-expanded="true"', false)
            ->assertSee('Braki')
            ->assertSee('bank-coverage__row is-gap', false)
            ->assertSee('Brak wyciągu')
            ->assertDontSee('Próba, nic nowego')
            ->call('recordImportCheck', $account->id, BankImportAttempt::EMPTY)
            ->assertSee('1 z 1')
            ->assertSee('Wszystkie rachunki')
            ->assertSee('bank-coverage__row is-ok', false)
            ->assertDontSee('bank-coverage__row is-gap', false)
            ->assertSee('Pusty wyciąg')
            ->assertSee('Potwierdził')
            ->assertSee('Anna Import')
            ->call('recordImportCheck', $account->id, BankImportAttempt::EMPTY);

        $this->assertSame(2, BankImportAttempt::query()->where('bank_account_id', $account->id)->count());

        $this->actingAs($admin)
            ->get(route('bank-transactions.index'))
            ->assertOk()
            ->assertDontSee('Import MT940')
            ->assertSee('Zobacz szczegóły');

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class, ['period' => $current])
            ->assertSee('0/1')
            ->assertSee('inert', false)
            ->call('toggleCoverage')
            ->assertSee('bank-coverage__row is-partial', false)
            ->assertDontSee('bank-coverage__row is-gap', false);
    }

    public function test_coverage_lists_page_companies_and_accounts_by_four(): void
    {
        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $names = ['Alfa', 'Beta', 'Gamma', 'Delta', 'Epsilon'];
        $alfa = null;
        $ids = [];
        foreach ($names as $index => $name) {
            $company = Company::create([
                'name' => $name,
                'nip' => '526587763'.$index,
                'active_from' => now()->subYear()->toDateString(),
            ]);
            $ids[$name] = $company->id;
            $alfa ??= $company;
            $accounts = $name === 'Alfa' ? 5 : 1;
            for ($n = 1; $n <= $accounts; $n++) {
                $iban = sprintf('PL61109010140000071219812%03d', $index * 10 + $n);
                BankAccount::create([
                    'company_id' => $company->id,
                    'name' => $name === 'Alfa' ? 'Rachunek '.$n : 'Rachunek',
                    'account_identification' => $iban,
                    'iban' => $iban,
                    'currency' => 'PLN',
                    'is_active' => true,
                ]);
            }
        }

        Livewire::actingAs($admin)
            ->test(BankTransactionsTable::class)
            ->assertSee('inert', false)
            ->call('toggleCoverage')
            ->assertSee('selectCoverageCompany('.$ids['Alfa'].')', false)
            ->assertSee('selectCoverageCompany('.$ids['Beta'].')', false)
            ->assertSee('selectCoverageCompany('.$ids['Delta'].')', false)
            ->assertSee('selectCoverageCompany('.$ids['Epsilon'].')', false)
            ->assertDontSee('selectCoverageCompany('.$ids['Gamma'].')', false)
            ->assertSee('1–4 z 5')
            ->assertSee('bank-coverage__label">Rachunek 1', false)
            ->assertSee('bank-coverage__label">Rachunek 4', false)
            ->assertDontSee('bank-coverage__label">Rachunek 5', false)
            ->call('setCoverageCompanyPage', 2)
            ->assertSee('selectCoverageCompany('.$ids['Gamma'].')', false)
            ->assertDontSee('selectCoverageCompany('.$ids['Beta'].')', false)
            ->call('setCoverageCompanyPage', 1)
            ->call('selectCoverageCompany', $alfa->id)
            ->call('setCoverageAccountPage', 2)
            ->assertSee('bank-coverage__label">Rachunek 5', false)
            ->assertSee('5–5 z 5')
            ->assertDontSee('bank-coverage__label">Rachunek 1', false);
    }
}
