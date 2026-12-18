<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Location;
use App\Models\Project;
use App\Models\ProjectAssignment;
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
}
