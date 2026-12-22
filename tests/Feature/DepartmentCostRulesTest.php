<?php

namespace Tests\Feature;

use App\Livewire\DepartmentCostRules;
use App\Models\CostCategoryMpkRule;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DepartmentCostRulesTest extends TestCase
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

    public function test_guest_is_redirected_from_department_costs(): void
    {
        $this->get(route('organization.costs'))->assertRedirect(route('login'));
    }

    public function test_user_without_permission_cannot_open_department_costs(): void
    {
        $role = Role::create(['name' => 'gosc-koszty-dzialow', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)->get(route('organization.costs'))->assertForbidden();
    }

    public function test_board_starts_with_every_kind_in_the_uncategorized_basket(): void
    {
        Department::query()->create(['name' => 'Flota', 'slug' => 'flota', 'sort_order' => 1]);

        $this->actingAs($this->admin)
            ->get(route('organization.costs'))
            ->assertOk()
            ->assertSee('Niesklasyfikowane')
            ->assertSee('Cała firma')
            ->assertSee('Flota')
            ->assertSee('Koszty paliwa')
            ->assertSee('Koszty biletów')
            ->assertSee('Koszty serwisu')
            ->assertSee('Koszty najmu mieszkań')
            ->assertSee('Koszty wynagrodzeń')
            ->assertDontSee('Księgowość / prawnicy')
            ->assertDontSee('Materiały');
    }

    public function test_admin_can_drop_a_kind_onto_a_department_company_or_basket(): void
    {
        $fleet = Department::query()->create(['name' => 'Flota', 'slug' => 'flota', 'sort_order' => 1]);

        Livewire::actingAs($this->admin)
            ->test(DepartmentCostRules::class)
            ->call('assign', 'transport.fuel', 'dept:'.$fleet->id)
            ->assertSee('Koszty paliwa');

        $this->assertDatabaseHas('cost_category_mpk_rules', [
            'category' => 'transport.fuel',
            'target' => CostCategoryMpkRule::TARGET_DEPARTMENT,
            'department_id' => $fleet->id,
        ]);

        Livewire::actingAs($this->admin)
            ->test(DepartmentCostRules::class)
            ->call('assign', 'labor.payroll', 'company');

        $this->assertDatabaseHas('cost_category_mpk_rules', [
            'category' => 'labor.payroll',
            'target' => CostCategoryMpkRule::TARGET_COMPANY,
            'department_id' => null,
        ]);

        Livewire::actingAs($this->admin)
            ->test(DepartmentCostRules::class)
            ->call('assign', 'overhead.bank', 'company')
            ->assertStatus(422);

        Livewire::actingAs($this->admin)
            ->test(DepartmentCostRules::class)
            ->call('assign', 'transport.fuel', 'basket');

        $this->assertDatabaseMissing('cost_category_mpk_rules', [
            'category' => 'transport.fuel',
        ]);
    }

    public function test_view_permission_cannot_assign_a_kind(): void
    {
        $fleet = Department::query()->create(['name' => 'Flota', 'sort_order' => 1]);
        $role = Role::create(['name' => 'podglad-koszty-dzialow', 'guard_name' => 'web']);
        $role->givePermissionTo('organization.view');
        $user = User::factory()->create();
        $user->assignRole($role);

        Livewire::actingAs($user)
            ->test(DepartmentCostRules::class)
            ->call('assign', 'transport.fuel', 'dept:'.$fleet->id)
            ->assertStatus(403);

        $this->assertDatabaseCount('cost_category_mpk_rules', 0);
    }

    public function test_deleting_a_department_returns_its_kinds_to_the_basket(): void
    {
        $fleet = Department::query()->create(['name' => 'Flota', 'sort_order' => 1]);

        Livewire::actingAs($this->admin)
            ->test(DepartmentCostRules::class)
            ->call('assign', 'fleet.repair', 'dept:'.$fleet->id);

        $fleet->delete();

        $this->assertDatabaseMissing('cost_category_mpk_rules', [
            'category' => 'fleet.repair',
        ]);
    }
}
