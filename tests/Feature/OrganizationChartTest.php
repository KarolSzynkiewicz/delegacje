<?php

namespace Tests\Feature;

use App\Livewire\OrganizationChart;
use App\Models\Department;
use App\Models\OfficeProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrganizationChartTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);

        $this->admin = User::factory()->create();
        $adminRole = Role::where('name', 'administrator')->first();
        if ($adminRole) {
            $this->admin->assignRole($adminRole);
        }
    }

    public function test_guest_is_redirected_from_departments(): void
    {
        $this->get(route('organization.index'))->assertRedirect(route('login'));
    }

    public function test_user_without_permission_cannot_open_departments(): void
    {
        $role = Role::create(['name' => 'gosc-org', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)->get(route('organization.index'))->assertForbidden();
    }

    public function test_view_permission_cannot_change_the_chart(): void
    {
        $role = Role::create(['name' => 'podglad-org', 'guard_name' => 'web']);
        $role->givePermissionTo('organization.view');
        $user = User::factory()->create();
        $user->assignRole($role);

        Livewire::actingAs($user)
            ->test(OrganizationChart::class)
            ->call('approve', 'handlowy')
            ->assertStatus(403);

        $this->assertDatabaseCount('departments', 0);
    }

    public function test_empty_chart_offers_presets_and_approving_one_keeps_the_rest(): void
    {
        $this->actingAs($this->admin)
            ->get(route('system-config.index'))
            ->assertOk()
            ->assertSee('Konfigurator działów')
            ->assertSee('CEO')
            ->assertSee('Handlowy')
            ->assertSee('Logistyka')
            ->assertSee('Rekrutacja')
            ->assertSee('Propozycja');

        Livewire::actingAs($this->admin)
            ->test(OrganizationChart::class)
            ->call('approve', 'handlowy')
            ->assertSee('Logistyka')
            ->assertSee('Rekrutacja')
            ->assertSee('Propozycja');

        $this->assertDatabaseHas('departments', [
            'slug' => 'handlowy',
            'name' => 'Handlowy',
            'parent_id' => null,
        ]);
    }

    public function test_custom_department_hides_remaining_suggestions(): void
    {
        Livewire::actingAs($this->admin)
            ->test(OrganizationChart::class)
            ->set('newName', 'Księgowość')
            ->call('addDepartment')
            ->assertHasNoErrors()
            ->assertDontSee('Propozycja')
            ->assertDontSee('Logistyka');

        $this->assertDatabaseHas('departments', [
            'name' => 'Księgowość',
            'slug' => null,
            'parent_id' => null,
        ]);
    }

    public function test_can_staff_a_department_and_nest_another_level(): void
    {
        $ceo = User::factory()->create(['name' => 'Anna Ceo']);
        $head = User::factory()->create(['name' => 'Bartek Szef']);
        $member = User::factory()->create(['name' => 'Cela Pracownik']);
        $peer = User::factory()->create(['name' => 'Dawid Kolega']);
        $siblingHead = User::factory()->create(['name' => 'Ewa Logistyka']);

        Livewire::actingAs($this->admin)
            ->test(OrganizationChart::class)
            ->call('setCeo', (string) $ceo->id)
            ->call('approve', 'handlowy')
            ->call('approve', 'logistyka');

        $sales = Department::query()->where('slug', 'handlowy')->firstOrFail();
        $logistics = Department::query()->where('slug', 'logistyka')->firstOrFail();

        Livewire::actingAs($this->admin)
            ->test(OrganizationChart::class)
            ->call('setHead', $sales->id, (string) $head->id)
            ->call('toggleMember', $sales->id, $member->id)
            ->call('toggleMember', $sales->id, $peer->id)
            ->call('toggleMember', $sales->id, $head->id)
            ->call('setHead', $logistics->id, (string) $siblingHead->id)
            ->set('newName', 'Region')
            ->set('newParentId', (string) $sales->id)
            ->call('addDepartment')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('organizations', ['ceo_user_id' => $ceo->id]);
        $this->assertDatabaseHas('departments', [
            'id' => $sales->id,
            'head_user_id' => $head->id,
        ]);
        $this->assertDatabaseHas('department_user', [
            'department_id' => $sales->id,
            'user_id' => $member->id,
        ]);
        $this->assertDatabaseMissing('department_user', [
            'department_id' => $sales->id,
            'user_id' => $head->id,
        ]);
        $this->assertDatabaseHas('departments', [
            'name' => 'Region',
            'parent_id' => $sales->id,
        ]);

        $chart = $this->actingAs($this->admin)->get(route('system-config.index'));
        $chart->assertOk();
        $salesTile = Str::between($chart->getContent(), 'wire:key="branch-'.$sales->id.'"', 'wire:key="branch-'.$logistics->id.'"');
        $this->assertSame(1, substr_count($salesTile, 'Bartek Szef'));
        $this->assertStringContainsString('Cela Pracownik', $salesTile);
        $this->assertStringContainsString('Dawid Kolega', $salesTile);
        $this->assertStringContainsString('Podwładni (2)', $salesTile);

        $memberPage = $this->actingAs($this->admin)->get(route('users.show', $member));
        $memberReports = Str::between($memberPage->getContent(), 'org-profile__reports', 'org-profile__peers');
        $memberPeers = Str::between($memberPage->getContent(), 'org-profile__peers', 'org-profile-peers-end');
        $this->assertStringContainsString('Bartek Szef', $memberReports);
        $this->assertStringNotContainsString('Anna Ceo', $memberReports);
        $this->assertStringContainsString('Bartek Szef', $memberPeers);
        $this->assertStringContainsString('Dawid Kolega', $memberPeers);
        $this->assertStringNotContainsString('Anna Ceo', $memberPeers);
        $this->assertStringNotContainsString('Ewa Logistyka', $memberPeers);

        $headPage = $this->actingAs($this->admin)->get(route('users.show', $head));
        $headReports = Str::between($headPage->getContent(), 'org-profile__reports', 'org-profile__peers');
        $headPeers = Str::between($headPage->getContent(), 'org-profile__peers', 'org-profile-peers-end');
        $this->assertStringContainsString('Anna Ceo', $headReports);
        $this->assertStringContainsString('Cela Pracownik', $headPeers);
        $this->assertStringContainsString('Dawid Kolega', $headPeers);
        $this->assertStringContainsString('Ewa Logistyka', $headPeers);
        $this->assertStringNotContainsString('Anna Ceo', $headPeers);
    }

    public function test_department_cannot_sit_under_its_own_child(): void
    {
        $parent = Department::query()->create(['name' => 'A', 'sort_order' => 1]);
        $child = Department::query()->create([
            'name' => 'B',
            'parent_id' => $parent->id,
            'sort_order' => 2,
        ]);

        Livewire::actingAs($this->admin)
            ->test(OrganizationChart::class)
            ->call('setParent', $parent->id, (string) $child->id)
            ->assertHasErrors('parent');

        $this->assertNull($parent->fresh()->parent_id);
    }

    public function test_deleting_a_department_lifts_its_children(): void
    {
        $root = Department::query()->create(['name' => 'A', 'sort_order' => 1]);
        $child = Department::query()->create([
            'name' => 'B',
            'parent_id' => $root->id,
            'sort_order' => 2,
        ]);
        $grand = Department::query()->create([
            'name' => 'C',
            'parent_id' => $child->id,
            'sort_order' => 3,
        ]);

        Livewire::actingAs($this->admin)
            ->test(OrganizationChart::class)
            ->call('delete', $child->id);

        $this->assertDatabaseMissing('departments', ['id' => $child->id]);
        $this->assertSame($root->id, $grand->fresh()->parent_id);
    }

    public function test_chart_marks_staffed_headless_department_and_office_user_without_department(): void
    {
        $ceo = User::factory()->create(['name' => 'Anna Ceo']);
        $staff = User::factory()->create(['name' => 'Cela Pracownik']);
        $loner = User::factory()->create(['name' => 'Ewa Bezdzialu']);
        OfficeProfile::factory()->create(['user_id' => $loner->id, 'is_active' => true]);
        OfficeProfile::factory()->create(['user_id' => $ceo->id, 'is_active' => true]);

        $empty = Department::query()->create([
            'name' => 'Pusty',
            'sort_order' => 1,
        ]);
        $staffed = Department::query()->create([
            'name' => 'Obsada',
            'sort_order' => 2,
        ]);
        $staffed->members()->attach($staff->id);

        Livewire::actingAs($this->admin)
            ->test(OrganizationChart::class)
            ->call('setCeo', (string) $ceo->id)
            ->assertSee('Dział ma ludzi i nie ma kierownika')
            ->assertSee('Ewa Bezdzialu')
            ->assertSee('Bez działu')
            ->assertSee('Pracownik biurowy nie ma przypisanego działu')
            ->assertDontSee('org-tile--unassigned', false)
            ->call('select', 'dept:'.$staffed->id)
            ->assertSee('Ewa Bezdzialu');

        $chart = Livewire::actingAs($this->admin)
            ->test(OrganizationChart::class)
            ->call('select', 'dept:'.$staffed->id);
        $addList = Str::between($chart->html(), 'org-people', 'Usuń dział');
        $this->assertStringContainsString('Ewa Bezdzialu', $addList);
        $this->assertStringNotContainsString('Cela Pracownik', $addList);
        $this->assertStringNotContainsString('Anna Ceo', $addList);

        Livewire::actingAs($this->admin)
            ->test(OrganizationChart::class)
            ->call('toggleMember', $empty->id, $staff->id)
            ->assertHasErrors('member');

        $this->assertDatabaseMissing('department_user', [
            'department_id' => $empty->id,
            'user_id' => $staff->id,
        ]);

        $page = $this->actingAs($this->admin)->get(route('system-config.index'));
        $page->assertOk()
            ->assertDontSee('Działy bez kierownika:')
            ->assertDontSee('org-tile--unassigned', false)
            ->assertSee('is-warning', false);

        $emptyTile = Str::between($page->getContent(), 'wire:key="branch-'.$empty->id.'"', 'wire:key="branch-'.$staffed->id.'"');
        $this->assertStringNotContainsString('is-warning', $emptyTile);
        $this->assertStringContainsString('Nie obsadzony', $emptyTile);
    }
}
