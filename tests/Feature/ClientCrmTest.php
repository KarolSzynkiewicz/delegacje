<?php

namespace Tests\Feature;

use App\Enums\ClientContactChannel;
use App\Enums\ClientContactOutcome;
use App\Enums\ClientContactPurpose;
use App\Enums\ClientType;
use App\Livewire\ClientProjectsTimeline;
use App\Livewire\ClientsTable;
use App\Livewire\ClientTabs;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Company;
use App\Models\Employee;
use App\Models\KsefInvoice;
use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\ProjectDemand;
use App\Models\Role;
use App\Models\TimeLog;
use App\Models\User;
use App\Services\TimeLogService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ClientCrmTest extends TestCase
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

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_can_create_client_and_attach_project(): void
    {
        $response = $this->actingAs($this->user)
            ->post(route('clients.store'), [
                'name' => 'MSC Mediterranean',
                'type' => ClientType::Client->value,
                'short_name' => 'MSC',
                'country' => 'PL',
                'is_active' => '1',
            ]);

        $client = Client::query()->where('name', 'MSC Mediterranean')->first();
        $this->assertNotNull($client);
        $this->assertSame(ClientType::Client, $client->type);
        $response->assertRedirect(route('clients.show', $client));

        $project = Project::factory()->create([
            'client_id' => $client->id,
            'client_name' => $client->name,
        ]);

        $this->assertSame($client->id, $project->fresh()->client_id);
        $this->assertTrue($client->projects()->whereKey($project->id)->exists());
    }

    public function test_service_provider_has_no_project_tabs_and_cannot_own_projects(): void
    {
        $provider = Client::factory()->serviceProvider()->create([
            'name' => 'Warsztat Demo',
        ]);

        $this->assertFalse($provider->canOwnProjects());

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $provider])
            ->assertSee('Usługodawca')
            ->assertDontSeeHtml("setTab('projects')")
            ->assertDontSeeHtml("setTab('hour_audit')");

        $client = Client::factory()->create();
        Project::factory()->create([
            'client_id' => $client->id,
            'client_name' => $client->name,
        ]);

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $client->fresh()])
            ->call('updateClientField', 'type', ClientType::ServiceProvider->value)
            ->assertHasErrors(['type']);

        $this->assertSame(ClientType::Client, $client->fresh()->type);

        $this->actingAs($this->user)
            ->post(route('clients.store'), [
                'name' => 'Podwykonawca ABC',
                'type' => ClientType::ServiceProvider->value,
                'country' => 'PL',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('clients', [
            'name' => 'Podwykonawca ABC',
            'type' => ClientType::ServiceProvider->value,
        ]);
    }

    public function test_client_hour_audit_lists_discrepancies_across_projects(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-10'));

        $client = Client::factory()->create(['name' => 'Audyt Klient']);
        $projectA = Project::factory()->create(['client_id' => $client->id, 'client_name' => $client->name]);
        $projectB = Project::factory()->create(['client_id' => $client->id, 'client_name' => $client->name]);
        $other = Project::factory()->create();

        $this->makeMismatchLog($projectA, 8.0, 6.0);
        $this->makeMismatchLog($projectB, 8.0, 7.0);
        $this->makeMismatchLog($other, 8.0, 5.0);

        $rows = app(TimeLogService::class)->getHourDiscrepancies(
            '2026-11',
            $client->projects()->pluck('id')->all()
        );

        $this->assertCount(2, $rows);
        $projectNames = collect($rows)->pluck('project_name')->all();
        $this->assertContains($projectA->name, $projectNames);
        $this->assertContains($projectB->name, $projectNames);
        $this->assertNotContains($other->name, $projectNames);

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $client])
            ->set('activeTab', 'hour_audit')
            ->set('auditMonth', '2026-11')
            ->assertSee('Audyt niezgodności godzin')
            ->assertSee($projectA->name)
            ->assertSee($projectB->name)
            ->assertDontSee($other->name, false);
    }

    public function test_cannot_delete_client_with_projects(): void
    {
        $client = Client::factory()->create();
        Project::factory()->create(['client_id' => $client->id, 'client_name' => $client->name]);

        $this->actingAs($this->user)
            ->delete(route('clients.destroy', $client))
            ->assertRedirect(route('clients.show', $client));

        $this->assertDatabaseHas('clients', ['id' => $client->id]);
    }

    public function test_can_manage_contacts_and_register_project_attempt(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00'));

        $client = Client::factory()->create();
        $project = Project::factory()->create([
            'client_id' => $client->id,
            'client_name' => $client->name,
        ]);

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $client])
            ->call('openContactForm')
            ->set('contactName', 'Anna Kowalska')
            ->set('contactRole', 'PM klienta')
            ->set('contactEmail', 'anna@example.com')
            ->set('contactPhone', '+48123123123')
            ->set('contactIsPrimary', true)
            ->call('saveContact')
            ->assertHasNoErrors();

        $contact = ClientContact::query()->where('client_id', $client->id)->first();
        $this->assertNotNull($contact);
        $this->assertTrue($contact->is_primary);
        $this->assertSame('Anna Kowalska', $client->fresh()->contact_person);

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $client->fresh()])
            ->call('openAttemptForm', $project->id)
            ->set('attemptContactId', $contact->id)
            ->set('attemptChannel', ClientContactChannel::Phone->value)
            ->set('attemptPurpose', ClientContactPurpose::HoursSettlement->value)
            ->set('attemptOutcome', ClientContactOutcome::Agreed->value)
            ->set('attemptContactedAt', '2026-11-05T10:30')
            ->set('attemptSummary', 'Uzgodniono 7h za 4.11')
            ->call('saveAttempt')
            ->assertHasNoErrors()
            ->assertSet('showAttemptForm', false)
            ->set('activeTab', 'attempts')
            ->assertSee('Uzgodniono 7h za 4.11')
            ->assertSee($project->name);

        $this->assertDatabaseHas('client_contact_attempts', [
            'client_id' => $client->id,
            'project_id' => $project->id,
            'client_contact_id' => $contact->id,
            'outcome' => ClientContactOutcome::Agreed->value,
        ]);

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $client->fresh()])
            ->set('activeTab', 'projects')
            ->assertSee('Ostatni kontakt')
            ->assertSee('05.11.2026');
    }

    public function test_inline_client_and_contact_updates(): void
    {
        $client = Client::factory()->create(['name' => 'Stara Nazwa', 'city' => 'Gdańsk']);
        $contact = $client->contacts()->create([
            'name' => 'Jan Test',
            'role' => 'PM',
            'is_primary' => true,
            'is_active' => true,
        ]);
        $project = Project::factory()->create([
            'client_id' => $client->id,
            'client_name' => $client->name,
        ]);

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $client])
            ->call('updateClientField', 'name', 'Nowa Nazwa Sp. z o.o.')
            ->call('updateClientField', 'city', 'Gdynia')
            ->call('updateContactField', $contact->id, 'phone', '+48 111 222 333')
            ->assertHasNoErrors();

        $this->assertSame('Nowa Nazwa Sp. z o.o.', $client->fresh()->name);
        $this->assertSame('Gdynia', $client->fresh()->city);
        $this->assertSame('+48 111 222 333', $contact->fresh()->phone);
        $this->assertSame('Nowa Nazwa Sp. z o.o.', $project->fresh()->client_name);
    }

    public function test_follow_up_queue_complete_snooze_and_edit(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00'));

        $client = Client::factory()->create();
        $project = Project::factory()->create([
            'client_id' => $client->id,
            'client_name' => $client->name,
        ]);

        $attempt = $client->contactAttempts()->create([
            'project_id' => $project->id,
            'user_id' => $this->user->id,
            'channel' => ClientContactChannel::Phone->value,
            'purpose' => ClientContactPurpose::HoursSettlement->value,
            'outcome' => ClientContactOutcome::Callback->value,
            'contacted_at' => now()->subDay(),
            'next_action_at' => now()->subHour(),
            'summary' => 'Oddzwonić w sprawie godzin',
        ]);

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $client])
            ->assertSee('Oddzwonić w sprawie godzin')
            ->assertSee('zaległe')
            ->call('snoozeFollowUp', $attempt->id, 3)
            ->assertHasNoErrors();

        $attempt->refresh();
        $this->assertTrue($attempt->next_action_at->gt(now()));
        $this->assertTrue($attempt->next_action_at->equalTo(
            now()->addDays(3)->setTime(9, 0)
        ));

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $client->fresh()])
            ->call('updateAttemptField', $attempt->id, 'outcome', ClientContactOutcome::Agreed->value)
            ->call('updateAttemptField', $attempt->id, 'summary', 'Uzgodnione po oddzwonieniu')
            ->call('updateAttemptField', $attempt->id, 'next_action_at', '')
            ->assertHasNoErrors();

        $attempt->refresh();
        $this->assertSame(ClientContactOutcome::Agreed, $attempt->outcome);
        $this->assertSame('Uzgodnione po oddzwonieniu', $attempt->summary);
        $this->assertNull($attempt->next_action_at);

        $open = $client->contactAttempts()->create([
            'project_id' => $project->id,
            'user_id' => $this->user->id,
            'channel' => ClientContactChannel::Phone->value,
            'purpose' => ClientContactPurpose::FollowUp->value,
            'outcome' => ClientContactOutcome::Reached->value,
            'contacted_at' => now(),
            'next_action_at' => now()->addDay(),
            'summary' => 'Jeszcze jeden temat',
        ]);

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $client->fresh()])
            ->call('completeFollowUp', $open->id)
            ->assertHasNoErrors();

        $this->assertNull($open->fresh()->next_action_at);
    }

    public function test_client_projects_tab_shows_demand_timeline_by_project(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-10'));

        $client = Client::factory()->create(['name' => 'Klient Oś']);
        $role = Role::factory()->create(['name' => 'Dekarz']);
        $projectA = Project::factory()->create([
            'client_id' => $client->id,
            'client_name' => $client->name,
            'name' => 'Alpha Site',
            'start_date' => '2026-10-01',
            'end_date' => '2026-12-15',
        ]);
        $projectB = Project::factory()->create([
            'client_id' => $client->id,
            'client_name' => $client->name,
            'name' => 'Beta Yard',
            'start_date' => '2026-10-01',
            'end_date' => '2026-11-30',
        ]);

        ProjectDemand::factory()->create([
            'project_id' => $projectA->id,
            'role_id' => $role->id,
            'required_count' => 5,
            'start_date' => '2026-10-05',
            'end_date' => '2026-11-20',
        ]);
        ProjectDemand::factory()->create([
            'project_id' => $projectB->id,
            'role_id' => $role->id,
            'required_count' => 3,
            'start_date' => '2026-10-12',
            'end_date' => '2026-11-10',
        ]);

        Livewire::actingAs($this->user)
            ->test(ClientProjectsTimeline::class, ['client' => $client->fresh()])
            ->assertSee('Oś zapotrzebowania')
            ->assertSee('Alpha Site')
            ->assertSee('Beta Yard')
            ->assertSee('5 os.')
            ->assertSee('3 os.')
            ->assertSee('Razem');

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $client->fresh()])
            ->set('activeTab', 'projects')
            ->assertSee('Oś zapotrzebowania')
            ->assertSee('Alpha Site');
    }

    private function makeMismatchLog(Project $project, float $hoursWorked, float $clientHours): TimeLog
    {
        $employee = Employee::factory()->create();
        $role = Role::query()->first() ?? Role::factory()->create();

        $assignment = ProjectAssignment::factory()->create([
            'employee_id' => $employee->id,
            'project_id' => $project->id,
            'role_id' => $role->id,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        return TimeLog::create([
            'project_assignment_id' => $assignment->id,
            'start_time' => Carbon::parse('2026-11-05 08:00:00'),
            'end_time' => Carbon::parse('2026-11-05 08:00:00')->addHours($hoursWorked),
            'hours_worked' => $hoursWorked,
            'client_hours' => $clientHours,
        ]);
    }

    public function test_invoices_tab_lists_ksef_invoices_matched_by_nip(): void
    {
        $provider = Client::factory()->serviceProvider()->create([
            'name' => 'Warsztat FV',
            'nip' => '5555555555',
        ]);
        $company = Company::create(['name' => 'Alfa', 'nip' => '5265877635']);

        KsefInvoice::create([
            'company_id' => $company->id,
            'environment' => 'test',
            'subject_role' => KsefInvoice::ROLE_BUYER,
            'ksef_number' => '5555555555-20261005-AAAAAAAAAAAA-AF',
            'invoice_number' => 'FV/CRM/1',
            'invoice_type' => 'Vat',
            'issue_date' => '2026-10-05',
            'seller_nip' => '5555555555',
            'seller_name' => 'Warsztat FV',
            'buyer_identifier_type' => 'Nip',
            'buyer_identifier' => '5265877635',
            'buyer_name' => 'Alfa',
            'net_amount' => 100,
            'gross_amount' => 123,
            'vat_amount_pln' => 23,
            'currency' => 'PLN',
            'invoice_hash' => base64_encode('hash'),
            'metadata' => [],
            'xml_status' => KsefInvoice::XML_PENDING,
        ]);

        Livewire::actingAs($this->user)
            ->test(ClientTabs::class, ['client' => $provider])
            ->assertSee('Faktury')
            ->set('activeTab', 'invoices')
            ->assertSee('FV/CRM/1')
            ->assertSee('Kupujemy')
            ->assertSee('Alfa')
            ->assertSee('5555555555-20261005-AAAAAAAAAAAA-AF');
    }

    public function test_clients_index_is_usable_on_mobile_and_keeps_filters(): void
    {
        Client::factory()->create([
            'name' => 'Aktywny Kontrahent Mobile',
            'short_name' => 'AKM',
            'city' => 'Gdańsk',
            'nip' => '5250001009',
            'is_active' => true,
        ]);
        Client::factory()->create([
            'name' => 'Nieaktywny Kontrahent Mobile',
            'is_active' => false,
        ]);

        $this->actingAs($this->user)
            ->get(route('clients.index'))
            ->assertOk()
            ->assertSee('Kontrahenci')
            ->assertSee('ui-page-header--inline')
            ->assertSee('Dodaj kontrahenta')
            ->assertSee('Aktywny Kontrahent Mobile')
            ->assertDontSee('Nieaktywny Kontrahent Mobile');

        Livewire::actingAs($this->user)
            ->test(ClientsTable::class)
            ->assertSee('Aktywny Kontrahent Mobile')
            ->assertSee('clients-card')
            ->assertSee('Gdańsk')
            ->assertSee('5250001009')
            ->assertSee('Kontakt główny')
            ->assertDontSee('Nieaktywny Kontrahent Mobile')
            ->set('search', 'Brak takiego')
            ->assertSee('Nie znaleziono kontrahentów spełniających kryteria.')
            ->call('clearFilters')
            ->assertSet('search', '')
            ->assertSet('statusFilter', 'all')
            ->assertSet('typeFilter', 'all')
            ->assertSet('attentionFilter', 'all')
            ->assertSee('Nieaktywny Kontrahent Mobile')
            ->assertSee('Aktywny Kontrahent Mobile')
            ->call('sortBy', 'projects_count')
            ->assertSet('sortField', 'projects_count')
            ->assertSet('sortDirection', 'asc')
            ->call('sortBy', 'projects_count')
            ->assertSet('sortDirection', 'desc')
            ->set('typeFilter', 'service_provider')
            ->assertDontSee('Aktywny Kontrahent Mobile');
    }

    public function test_clients_table_shows_sortable_invoice_counts_matched_by_nip(): void
    {
        $few = Client::factory()->create([
            'name' => 'Kontrahent Jeden',
            'nip' => '1111111111',
            'is_active' => true,
        ]);
        $many = Client::factory()->serviceProvider()->create([
            'name' => 'Kontrahent Trzy',
            'nip' => '2222222222',
            'is_active' => true,
        ]);
        Client::factory()->create([
            'name' => 'Kontrahent Zero',
            'nip' => null,
            'is_active' => true,
        ]);
        $company = Company::create(['name' => 'Alfa', 'nip' => '5265877635']);

        $this->makeKsefInvoice($company, 'FV/FEW/1', '1111111111', '5265877635');
        $this->makeKsefInvoice($company, 'FV/MANY/1', '2222222222', '5265877635');
        $this->makeKsefInvoice($company, 'FV/MANY/2', '5265877635', '2222222222');
        $this->makeKsefInvoice($company, 'FV/MANY/3', '2222222222', '5265877635');

        Livewire::actingAs($this->user)
            ->test(ClientsTable::class)
            ->assertSee('Faktury')
            ->assertSee('Kontrahent Jeden')
            ->assertSee('Kontrahent Trzy')
            ->call('sortBy', 'invoices_count')
            ->assertSet('sortField', 'invoices_count')
            ->assertSet('sortDirection', 'asc')
            ->assertSeeInOrder(['Kontrahent Zero', 'Kontrahent Jeden', 'Kontrahent Trzy'])
            ->call('sortBy', 'invoices_count')
            ->assertSet('sortDirection', 'desc')
            ->assertSeeInOrder(['Kontrahent Trzy', 'Kontrahent Jeden', 'Kontrahent Zero']);

        $this->assertSame(1, $few->ksefInvoicesQuery()->count());
        $this->assertSame(3, $many->ksefInvoicesQuery()->count());
    }

    private function makeKsefInvoice(Company $company, string $number, string $sellerNip, string $buyerNip): void
    {
        KsefInvoice::create([
            'company_id' => $company->id,
            'environment' => 'test',
            'subject_role' => KsefInvoice::ROLE_BUYER,
            'ksef_number' => $sellerNip.'-20261005-'.substr(md5($number), 0, 12).'-AF',
            'invoice_number' => $number,
            'invoice_type' => 'Vat',
            'issue_date' => '2026-10-05',
            'seller_nip' => $sellerNip,
            'seller_name' => 'Sprzedawca '.$number,
            'buyer_identifier_type' => 'Nip',
            'buyer_identifier' => $buyerNip,
            'buyer_name' => 'Nabywca '.$number,
            'net_amount' => 100,
            'gross_amount' => 123,
            'vat_amount_pln' => 23,
            'currency' => 'PLN',
            'invoice_hash' => base64_encode($number),
            'metadata' => [],
            'xml_status' => KsefInvoice::XML_PENDING,
        ]);
    }
}
