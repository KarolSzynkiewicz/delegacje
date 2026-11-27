<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BankStatementsUiTest extends TestCase
{
    use RefreshDatabase;

    private const SAMPLE = <<<'MT'
{4:
:20:REFUI
:25:PL61109010140000071219812874
:28C:2/1
:60F:C261101PLN1000,00
:61:2611051105DR75,25NTRFCZYNSZ//B1
:86:Czynsz biuro listopad
:62F:C261105PLN924,75
-}
MT;

    public function test_admin_can_import_mt940_and_browse_transactions(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $company = Company::create(['name' => 'Bankowa UI', 'nip' => '5265877635']);

        $this->actingAs($admin)
            ->get(route('bank-statements.import', ['company' => $company->id]))
            ->assertOk()
            ->assertSee('Import MT940');

        $upload = UploadedFile::fake()->createWithContent('wyciag.sta', self::SAMPLE);

        // Nieznany IBAN → prośba o spółkę (plik w sesji).
        $this->actingAs($admin)
            ->post(route('bank-statements.store'), [
                'mt940_file' => $upload,
            ])
            ->assertRedirect(route('bank-statements.import'))
            ->assertSessionHas('warning')
            ->assertSessionHas('warning', fn (string $msg) => str_contains($msg, 'Nie znaleziono rachunku'));

        $this->actingAs($admin)
            ->get(route('bank-statements.import'))
            ->assertOk()
            ->assertSee('PL61109010140000071219812874')
            ->assertSee('utworzy nowy rachunek', false);

        // Wybór spółki bez ponownego pliku → import + nowy rachunek.
        $this->actingAs($admin)
            ->post(route('bank-statements.store'), [
                'company_id' => $company->id,
            ])
            ->assertRedirect(route('bank-transactions.index', ['company' => $company->id]))
            ->assertSessionHas('success');

        $tx = BankTransaction::query()->sole();
        $this->assertSame('75.25', $tx->amount);
        $this->assertSame('D', $tx->debit_credit);
        $this->assertDatabaseHas('bank_accounts', [
            'company_id' => $company->id,
            'iban' => 'PL61109010140000071219812874',
        ]);

        $this->actingAs($admin)
            ->get(route('bank-transactions.index', ['company' => $company->id]))
            ->assertOk()
            ->assertSee('Wyciągi bankowe')
            ->assertSee('Zaimportowano');

        // Ten sam plik ponownie — auto-match istniejącego rachunku, bez pytania o spółkę.
        $this->actingAs($admin)
            ->post(route('bank-statements.store'), [
                'mt940_file' => UploadedFile::fake()->createWithContent('wyciag-kopia.sta', self::SAMPLE),
            ])
            ->assertRedirect(route('bank-statements.import', ['company' => $company->id]))
            ->assertSessionHas('warning')
            ->assertSessionHas('warning', fn (string $msg) => str_contains($msg, 'już zaimportowany')
                && str_contains($msg, 'nic nie dodano'));

        $this->assertSame(1, BankTransaction::count());

        $this->actingAs($admin)
            ->get(route('bank-statements.import', ['company' => $company->id]))
            ->assertOk()
            ->assertSee('już zaimportowany', false);

        $this->actingAs($admin)
            ->get(route('bank-transactions.show', $tx))
            ->assertOk()
            ->assertSee('75,25')
            ->assertSee('Obciążenie')
            ->assertSee('Czynsz biuro listopad');

        $this->actingAs($admin)
            ->get(route('companies.show', ['company' => $company, 'tab' => 'bank']))
            ->assertOk()
            ->assertSee('Rachunki bankowe')
            ->assertSee('PL61109010140000071219812874')
            ->assertSee('Santander')
            ->assertDontSee('Import MT940');

        $this->actingAs($admin)
            ->get(route('companies.bank.show', $company))
            ->assertRedirect(route('companies.show', [
                'company' => $company,
                'tab' => 'bank',
            ]));
    }

    public function test_known_iban_imports_without_asking_for_company(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $company = Company::create(['name' => 'Bankowa UI', 'nip' => '5265877635']);
        BankAccount::create([
            'company_id' => $company->id,
            'name' => 'Santander PLN',
            'account_identification' => 'PL61109010140000071219812874',
            'iban' => 'PL61109010140000071219812874',
            'bank_code' => 'santander',
            'currency' => 'PLN',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('bank-statements.store'), [
                'mt940_file' => UploadedFile::fake()->createWithContent('wyciag.sta', self::SAMPLE),
            ])
            ->assertRedirect(route('bank-transactions.index', ['company' => $company->id]))
            ->assertSessionHas('success');

        $this->assertSame(1, BankTransaction::count());
        $this->assertSame(1, BankAccount::count());
    }

    public function test_admin_can_add_bank_account_from_company_page(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Bankowa UI', 'nip' => '5265877635']);

        $this->actingAs($admin)
            ->post(route('companies.bank.accounts.store', $company), [
                'name' => 'Paribas EUR',
                'iban' => 'PL79 1600 1114 1850 0000 0000 0001',
                'currency' => 'EUR',
                'bank_code' => '',
            ])
            ->assertRedirect(route('companies.show', [
                'company' => $company,
                'tab' => 'bank',
            ]));

        $this->assertDatabaseHas('bank_accounts', [
            'company_id' => $company->id,
            'iban' => 'PL79160011141850000000000001',
            'bank_code' => 'paribas',
            'currency' => 'EUR',
        ]);
    }

    public function test_viewer_without_import_permission_cannot_upload(): void
    {
        $role = Role::create(['name' => 'bank-podglad', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'bank-transactions.view', 'guard_name' => 'web']));
        $viewer = User::factory()->create();
        $viewer->assignRole($role);

        $company = Company::create(['name' => 'Bankowa UI', 'nip' => '5265877635']);

        $this->actingAs($viewer)->get(route('bank-transactions.index'))->assertOk();
        $this->actingAs($viewer)->get(route('bank-statements.import'))->assertForbidden();
        $this->actingAs($viewer)
            ->post(route('bank-statements.store'), [
                'company_id' => $company->id,
                'mt940_file' => UploadedFile::fake()->createWithContent('x.sta', self::SAMPLE),
            ])
            ->assertForbidden();
    }

    private function admin(): User
    {
        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $user = User::factory()->create();
        $user->assignRole(Role::where('name', 'administrator')->first());

        return $user;
    }
}
