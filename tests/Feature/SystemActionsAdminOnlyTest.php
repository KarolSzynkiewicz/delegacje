<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SystemActionsAdminOnlyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::where('name', 'administrator')->first());
    }

    public function test_role_forms_do_not_offer_system_actions(): void
    {
        $this->actingAs($this->admin)
            ->get(route('user-roles.create'))
            ->assertOk()
            ->assertDontSee('system-actions.view', false)
            ->assertDontSee('system-actions.update', false);

        $role = Role::create(['name' => 'koordynator', 'guard_name' => 'web']);

        $this->actingAs($this->admin)
            ->get(route('user-roles.edit', $role))
            ->assertOk()
            ->assertDontSee('system-actions.view', false)
            ->assertDontSee('system-actions.update', false);
    }

    public function test_saving_a_role_cannot_grant_system_actions(): void
    {
        Permission::findOrCreate('system-actions.view', 'web');
        Permission::findOrCreate('tasks.view', 'web');

        $this->actingAs($this->admin)
            ->post(route('user-roles.store'), [
                'name' => 'koordynator',
                'permissions' => ['tasks.view', 'system-actions.view', 'system-actions.update'],
            ])
            ->assertRedirect(route('user-roles.index'));

        $role = Role::where('name', 'koordynator')->firstOrFail();

        $this->assertTrue($role->hasPermissionTo('tasks.view'));
        $this->assertFalse($role->hasPermissionTo('system-actions.view'));
        $this->assertFalse($role->permissions()->where('name', 'like', 'system-actions.%')->exists());
    }

    public function test_non_admin_cannot_open_system_actions_even_with_the_permission(): void
    {
        $role = Role::create(['name' => 'operator', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::findOrCreate('system-actions.view', 'web'));
        $role->givePermissionTo(Permission::findOrCreate('system-actions.update', 'web'));

        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)
            ->get(route('system-actions.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('system-actions.clear-cache'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('system-actions.index'))
            ->assertOk()
            ->assertDontSee('Pobierz backup bazy danych')
            ->assertDontSee('Backup danych')
            ->assertDontSee('Import pełnego profilu kandydata')
            ->assertDontSee('Import bazy kandydatów');

        $this->actingAs($this->admin)
            ->get('/system-actions/backup-database')
            ->assertNotFound();
    }
}
