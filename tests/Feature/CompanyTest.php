<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);

        $this->user = User::factory()->create();

        $adminRole = \Spatie\Permission\Models\Role::where('name', 'administrator')->first();
        if ($adminRole) {
            $this->user->assignRole($adminRole);
        }
    }

    public function test_can_create_company(): void
    {
        $response = $this->actingAs($this->user)
            ->from(route('companies.create'))
            ->post(route('companies.store'), [
                'name' => 'Test Sp. z o.o.',
                'nip' => '1234567890',
                'regon' => '123456789',
                'address' => 'ul. Testowa 1',
                'city' => 'Warszawa',
                'postal_code' => '00-001',
                'country' => 'PL',
                'founded_at' => '2020-01-15',
                'president_name' => 'Jan Kowalski',
            ]);

        $response->assertRedirect(route('companies.index'));
        $this->assertDatabaseHas('companies', [
            'name' => 'Test Sp. z o.o.',
            'nip' => '1234567890',
            'president_name' => 'Jan Kowalski',
            'active_from' => '2020-01-15',
            'active_until' => null,
        ]);
    }

    public function test_rejects_invalid_nip(): void
    {
        $response = $this->actingAs($this->user)
            ->from(route('companies.create'))
            ->post(route('companies.store'), [
                'name' => 'Test Sp. z o.o.',
                'nip' => '123',
            ]);

        $response->assertSessionHasErrors('nip');
    }

    public function test_index_shows_ksef_bank_accounts_and_activity(): void
    {
        $active = Company::create([
            'name' => 'Aktywna PL',
            'nip' => '5265877635',
            'country' => 'PL',
            'requires_ksef' => true,
            'active_from' => now()->subYear()->toDateString(),
        ]);
        BankAccount::create([
            'company_id' => $active->id,
            'name' => 'PLN',
            'account_identification' => 'PL61109010140000071219812874',
            'iban' => 'PL61109010140000071219812874',
            'currency' => 'PLN',
            'is_active' => true,
        ]);
        BankAccount::create([
            'company_id' => $active->id,
            'name' => 'Stary',
            'account_identification' => 'PL61109010140000071219812875',
            'iban' => 'PL61109010140000071219812875',
            'currency' => 'EUR',
            'is_active' => false,
        ]);

        Company::create([
            'name' => 'Foreign GmbH',
            'nip' => '5252445767',
            'country' => 'DE',
            'requires_ksef' => false,
            'active_from' => now()->subYear()->toDateString(),
            'active_until' => now()->subDay()->toDateString(),
        ]);

        $this->actingAs($this->user)
            ->get(route('companies.index'))
            ->assertOk()
            ->assertSee('Aktywność')
            ->assertSee('KSeF')
            ->assertSee('Rachunki');

        Livewire::actingAs($this->user)
            ->test(\App\Livewire\CompaniesTable::class)
            ->assertSee('Aktywna')
            ->assertSee('Nieaktywna')
            ->assertSee('Brak')
            ->assertSee('Poza KSeF')
            ->assertSee('Aktywne rachunki bankowe', false)
            ->assertSeeHtml('tab=bank');
    }
}
