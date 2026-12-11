<?php

namespace Tests\Feature;

use App\Http\Controllers\BankStatementImportController;
use App\Livewire\BankStatementImportPreview;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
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
            ->assertSee('Import wyciągu');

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

        // Wybór spółki bez ponownego pliku → podgląd, dopiero zatwierdzenie zapisuje.
        $staged = $this->actingAs($admin)
            ->post(route('bank-statements.store'), [
                'company_id' => $company->id,
            ])
            ->assertRedirect(route('bank-statements.import', ['company' => $company->id]));

        $this->actingAs($admin)
            ->get(route('bank-statements.import', ['company' => $company->id]))
            ->assertOk()
            ->assertSee('Czynsz biuro listopad')
            ->assertSee('Nowa');

        $this->confirmPreview($admin, $staged)
            ->call('confirm')
            ->assertRedirect(route('bank-transactions.index', ['company' => $company->id]));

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
            ->assertSee('Wyciągi bankowe');

        // Ten sam plik ponownie — podgląd oznacza operację jako już w systemie.
        $again = $this->actingAs($admin)
            ->post(route('bank-statements.store'), [
                'mt940_file' => UploadedFile::fake()->createWithContent('wyciag-kopia.sta', self::SAMPLE),
            ])
            ->assertRedirect(route('bank-statements.import', ['company' => $company->id]));

        $this->actingAs($admin)
            ->get(route('bank-statements.import', ['company' => $company->id]))
            ->assertOk()
            ->assertSee('Już w systemie');

        $this->confirmPreview($admin, $again)
            ->call('confirm')
            ->assertRedirect(route('bank-statements.import', ['company' => $company->id]));

        $this->assertSame(1, BankTransaction::count());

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

        $staged = $this->actingAs($admin)
            ->post(route('bank-statements.store'), [
                'mt940_file' => UploadedFile::fake()->createWithContent('wyciag.sta', self::SAMPLE),
            ])
            ->assertRedirect(route('bank-statements.import', ['company' => $company->id]));

        $pending = $staged->getSession()->get(BankStatementImportController::PENDING_SESSION_KEY);
        $this->assertIsArray($pending);
        $this->assertArrayHasKey('storage_path', $pending);
        $this->assertArrayNotHasKey('content', $pending);
        Storage::disk('local')->assertExists($pending['storage_path']);

        $this->actingAs($admin)
            ->get(route('bank-statements.import', ['company' => $company->id]))
            ->assertOk()
            ->assertSee('Nowa')
            ->assertSee('Czynsz biuro listopad');

        $this->confirmPreview($admin, $staged)
            ->call('confirm')
            ->assertRedirect(route('bank-transactions.index', ['company' => $company->id]));

        $this->assertSame(1, BankTransaction::count());
        $this->assertSame(1, BankAccount::count());
        Storage::disk('local')->assertMissing($pending['storage_path']);
    }

    public function test_unsupported_file_shows_visible_error_on_import_page(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $response = $this->actingAs($admin)
            ->from(route('bank-statements.import'))
            ->post(route('bank-statements.store'), [
                'mt940_file' => UploadedFile::fake()->createWithContent('x.sta', 'to nie jest wyciąg'),
            ]);

        $response
            ->assertRedirect(route('bank-statements.import'))
            ->assertSessionHasErrors(['mt940_file']);

        $this->assertStringContainsString(
            'Nieobsługiwany format',
            (string) session('errors')->first('mt940_file')
        );

        $this->actingAs($admin)
            ->get(route('bank-statements.import'))
            ->assertOk()
            ->assertSee('Nieobsługiwany format', false);
    }

    public function test_pending_content_roundtrip_preserves_null_bytes_on_disk(): void
    {
        Storage::fake('local');
        $path = 'bank-import-pending/binary-test.bin';
        $binary = "%PDF-1.4\0\0BINARY".random_bytes(32);
        Storage::disk('local')->put($path, $binary);

        $this->assertSame(
            $binary,
            BankStatementImportController::pendingContent(['storage_path' => $path])
        );
    }

    public function test_preview_can_correct_title_and_add_a_manual_row(): void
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

        $staged = $this->actingAs($admin)
            ->post(route('bank-statements.store'), [
                'mt940_file' => UploadedFile::fake()->createWithContent('wyciag.sta', self::SAMPLE),
            ])
            ->assertRedirect(route('bank-statements.import', ['company' => $company->id]));

        $this->confirmPreview($admin, $staged)
            ->set('rows.0.title', 'Czynsz po korekcie')
            ->call('addManual')
            ->set('manual.0.amount', '12,50')
            ->set('manual.0.title', 'Dopłata z palca')
            ->set('manual.0.value_date', '2026-11-06')
            ->call('confirm')
            ->assertRedirect(route('bank-transactions.index', ['company' => $company->id]));

        $imported = BankTransaction::query()->where('amount', '75.25')->sole();
        $this->assertSame('Czynsz po korekcie', $imported->title);
        $this->assertSame('Czynsz po korekcie', $imported->displayInformation());
        $this->assertSame('Czynsz biuro listopad', $imported->statementInformation());

        $manual = BankTransaction::query()->where('amount', '12.50')->sole();
        $this->assertSame('Dopłata z palca', $manual->title);
        $this->assertSame('D', $manual->debit_credit);
        $this->assertSame('2026-11-06', $manual->value_date->toDateString());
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

    private function confirmPreview(User $admin, TestResponse $staged): Testable
    {
        $payload = $staged->getSession()->get(BankStatementImportController::PENDING_SESSION_KEY);
        $this->assertIsArray($payload);
        Cache::put(
            BankStatementImportController::previewCacheKey($admin->id),
            $payload,
            now()->addHour(),
        );

        return Livewire::actingAs($admin)->test(BankStatementImportPreview::class);
    }

    private function admin(): User
    {
        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $user = User::factory()->create();
        $user->assignRole(Role::where('name', 'administrator')->first());

        return $user;
    }
}
