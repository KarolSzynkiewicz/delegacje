<?php

namespace Tests\Feature;

use App\Livewire\VehiclesTable;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\VehicleListNavigator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VehicleListNavigatorTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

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

    public function test_vehicle_list_remembers_order_and_show_has_neighbors(): void
    {
        $this->actingAs($this->user);

        $first = Vehicle::factory()->create(['registration_number' => 'AAA 11111']);
        $second = Vehicle::factory()->create(['registration_number' => 'BBB 22222']);

        Livewire::actingAs($this->user)->test(VehiclesTable::class);

        $ids = VehicleListNavigator::ids();
        $this->assertContains((int) $first->id, $ids);
        $this->assertContains((int) $second->id, $ids);
        $this->assertGreaterThanOrEqual(2, count($ids));

        $orderedFirstId = $ids[0];
        $orderedSecondId = $ids[1];
        $orderedFirst = Vehicle::query()->findOrFail($orderedFirstId);
        $orderedSecond = Vehicle::query()->findOrFail($orderedSecondId);

        $response = $this->get(VehicleListNavigator::itemUrl($orderedFirst));
        $response->assertOk()
            ->assertSee('Nawigacja po liście pojazdów', false)
            ->assertSee('Następne')
            ->assertSee('Poprzednie')
            ->assertSee('1 / '.count($ids), false);

        $this->assertStringContainsString(
            'href="'.e(VehicleListNavigator::itemUrl($orderedSecond)).'"',
            $response->getContent()
        );

        $this->get(route('vehicles.show', $orderedFirst))
            ->assertOk()
            ->assertSee('Nawigacja po liście pojazdów', false);
    }

    public function test_neighbors_hidden_for_single_vehicle_list(): void
    {
        $this->actingAs($this->user);

        $only = Vehicle::factory()->create(['registration_number' => 'CCC 33333']);
        VehicleListNavigator::remember([(int) $only->id]);

        $this->get(VehicleListNavigator::itemUrl($only))
            ->assertOk()
            ->assertDontSee('Nawigacja po liście pojazdów', false);
    }
}
