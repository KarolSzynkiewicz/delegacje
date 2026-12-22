<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Location;
use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\ProjectDemand;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeeklyOverviewMobileChromeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);

        $user = User::factory()->create();
        $adminRole = \Spatie\Permission\Models\Role::where('name', 'administrator')->first();
        if ($adminRole) {
            $user->assignRole($adminRole);
        }
        $this->actingAs($user);
    }

    public function test_current_week_hides_the_return_pill_and_other_weeks_link_back_quietly(): void
    {
        Carbon::setTestNow('2026-12-16');

        $location = Location::factory()->create(['name' => 'Chantiers Piriou']);
        $empty = Project::factory()->create([
            'name' => 'Nowy Concarneau',
            'location_id' => $location->id,
            'status' => 'active',
            'start_date' => '2026-11-01',
            'end_date' => '2027-02-01',
        ]);
        $staffed = Project::factory()->create([
            'name' => 'SAEN Concarneau',
            'location_id' => $location->id,
            'status' => 'active',
            'start_date' => '2026-11-01',
            'end_date' => '2027-02-01',
        ]);
        $employee = Employee::factory()->create([
            'first_name' => 'Ivan',
            'last_name' => 'Stucov',
        ]);
        ProjectAssignment::factory()->create([
            'project_id' => $staffed->id,
            'employee_id' => $employee->id,
            'role_id' => Role::factory(),
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-20',
        ]);

        $current = $this->get(route('weekly-overview.index'));

        $current->assertOk();
        $current->assertDontSee('Wróć do bieżącego', false);
        $current->assertDontSee('wo-week-now', false);
        $current->assertDontSee('>Bieżący<', false);
        $current->assertSee('aria-label="Poprzedni tydzień"', false);
        $current->assertSee('aria-label="Następny tydzień"', false);
        $current->assertSee('bi-chevron-left', false);
        $current->assertSee('bi-chevron-right', false);

        $current->assertSee('class="wo-radar__toggle"', false);
        $current->assertSee('aria-controls="wo-radar-list"', false);
        $current->assertSee('aria-expanded="false"', false);
        $current->assertSee(':aria-expanded="listOpen ? \'true\' : \'false\'"', false);
        $current->assertSee('wo-radar__head-static', false);
        $current->assertSee('id="wo-radar-list"', false);

        $current->assertSee('wo-project-head', false);
        $current->assertSee('wo-project-head__loc', false);
        $current->assertSee('wo-project-head__stats', false);
        $current->assertSee('Nowy Concarneau', false);
        $current->assertSee('wo-project-empty', false);
        $current->assertSee('Brak danych dla tego projektu w tym tygodniu.', false);
        $current->assertSee('bi-plus-circle', false);
        $current->assertSee('Dodaj zapotrzebowanie', false);

        $other = $this->get(route('weekly-overview.index', [
            'start_date' => '2026-12-07',
            'project_id' => $empty->id,
        ]));

        $other->assertOk();
        $other->assertSee('Wróć do bieżącego', false);
        $other->assertSee('wo-week-back', false);
        $other->assertDontSee('wo-week-now', false);
        $other->assertDontSee('>Bieżący<', false);
        $other->assertSee(route('weekly-overview.index', ['project_id' => $empty->id]));

        Carbon::setTestNow();
    }

    public function test_mobile_audit_markup_for_matrix_tooltips_radar_and_project_chrome(): void
    {
        Carbon::setTestNow('2026-12-16');

        $location = Location::factory()->create(['name' => 'Chantiers Piriou']);
        $project = Project::factory()->create([
            'name' => 'SAEN Concarneau',
            'location_id' => $location->id,
            'status' => 'active',
            'start_date' => '2026-11-01',
            'end_date' => '2027-02-01',
        ]);
        $role = Role::factory()->create(['name' => 'Spawacz']);
        $employee = Employee::factory()->create([
            'first_name' => 'Ivan',
            'last_name' => 'Stucov',
        ]);
        ProjectAssignment::factory()->create([
            'project_id' => $project->id,
            'employee_id' => $employee->id,
            'role_id' => $role->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-20',
        ]);
        ProjectDemand::factory()->create([
            'project_id' => $project->id,
            'role_id' => $role->id,
            'required_count' => 15,
            'start_date' => '2026-11-01',
            'end_date' => '2027-02-01',
        ]);

        $response = $this->get(route('weekly-overview.index', [
            'start_date' => '2026-12-14',
            'project_id' => $project->id,
        ]));

        $response->assertOk();

        $response->assertSee('data-wo-matrix', false);
        $response->assertSee('wo-demand-matrix-scroll', false);
        $response->assertSee('wo-demand-matrix__week--current', false);
        $response->assertSee('class="d-none d-md-inline">Tydzień 51', false);
        $response->assertSee('class="d-md-none">T51', false);
        $response->assertSee('__woMatrixScrollBound', false);
        $response->assertSee('Najedź na linię', false);
        $response->assertSee('Warstwy projektów włączysz przyciskiem', false);
        $response->assertSee('wo-demand-cards', false);

        $response->assertSee('data-cl-tooltip', false);
        $response->assertSee('__clTooltipBound', false);
        $response->assertSee('Ilu jest przypisanych do projektu / na ilu było zapotrzebowanie', false);

        $response->assertSee('Pokaż więcej', false);
        $response->assertSee('Pokaż wszystkie', false);
        $response->assertSee('mobileLimit: 8', false);
        $response->assertSee('wo-radar__toggle', false);

        $response->assertSee('0 osób · 0 transferów', false);
        $response->assertSee('0 osób · 0 wyjazdów', false);
        $response->assertSee('0 osób · 0 zjazdów', false);
        $response->assertDontSee('Transfer:', false);
        $response->assertDontSee('Wyjeżdża:', false);
        $response->assertDontSee('Zjeżdża:', false);

        $response->assertSee('wo-stat-caption">Osoby', false);
        $response->assertSee('wo-stat-caption">Auta', false);
        $response->assertSee('wo-stat-caption">Domy', false);
        $response->assertSee('wo-delta-btn__label">Zmiany', false);
        $response->assertSee('Zmiany w obsadzie', false);

        $response->assertSee('wo-planner-btn', false);
        $response->assertSee('Zobacz planer dzienny', false);
        $response->assertDontSee('btn-warning', false);
        $response->assertSee('wo-icon-btn', false);
        $response->assertSee('Edytuj zapotrzebowanie', false);

        $response->assertSee('title="Liczba przypisanych w tym tygodniu">1 osoba', false);
        $response->assertDontSee('śr. —', false);
        $response->assertDontSee('wo-assigned-avg-rate--empty', false);
        $response->assertDontSee('>Bieżący<', false);
        $response->assertDontSee('Wróć do bieżącego', false);

        Carbon::setTestNow();
    }
}
