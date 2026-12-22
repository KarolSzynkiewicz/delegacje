<?php

namespace Tests\Feature;

use App\Models\CostEntry;
use App\Models\Project;
use App\Models\ProjectVariableCost;
use App\Models\User;
use App\Services\ProjectVariableCostRemap;
use App\Support\CostTaxonomy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProjectVariableCostRemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_material_stays_and_other_variable_cost_types_become_uncategorized_with_project_mpk(): void
    {
        $project = Project::factory()->create(['name' => 'Projekt remap']);

        $material = ProjectVariableCost::create([
            'project_id' => $project->id,
            'name' => 'Blacha',
            'amount' => 100,
            'currency' => 'PLN',
            'incurred_date' => '2026-04-12',
            'category' => 'material',
        ]);
        $tools = ProjectVariableCost::create([
            'project_id' => $project->id,
            'name' => 'Wiertarka',
            'amount' => 80,
            'currency' => 'PLN',
            'incurred_date' => '2026-04-13',
            'category' => 'tools',
        ]);

        app(ProjectVariableCostRemap::class)->run();

        $this->assertSame('material', $material->fresh()->category);
        $this->assertNull($tools->fresh()->category);

        $this->assertDatabaseHas('cost_entries', [
            'source_type' => CostEntry::SOURCE_PROJECT,
            'source_id' => $material->id,
            'category' => 'project.material',
            'mpk_type' => CostEntry::MPK_PROJECT,
            'mpk_id' => $project->id,
        ]);
        $this->assertDatabaseHas('cost_entries', [
            'source_type' => CostEntry::SOURCE_PROJECT,
            'source_id' => $tools->id,
            'category' => CostTaxonomy::UNCATEGORIZED,
            'mpk_type' => CostEntry::MPK_PROJECT,
            'mpk_id' => $project->id,
        ]);
    }

    public function test_registry_row_without_source_still_gets_project_mpk_from_concernable(): void
    {
        $project = Project::factory()->create();
        $entry = CostEntry::query()->create([
            'source_type' => CostEntry::SOURCE_PROJECT,
            'source_id' => null,
            'name' => 'Stary koszt zmienny',
            'amount' => 40,
            'currency' => 'PLN',
            'period_year' => 2026,
            'period_month' => 4,
            'category' => 'project.tools',
            'concernable_type' => 'project',
            'concernable_id' => $project->id,
        ]);

        app(ProjectVariableCostRemap::class)->run();

        $entry->refresh();
        $this->assertSame(CostTaxonomy::UNCATEGORIZED, $entry->category);
        $this->assertSame(CostEntry::MPK_PROJECT, $entry->mpk_type);
        $this->assertSame($project->id, $entry->mpk_id);
    }

    public function test_variable_cost_form_offers_only_materials(): void
    {
        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $admin = User::factory()->create();
        $adminRole = Role::where('name', 'administrator')->first();
        if ($adminRole) {
            $admin->assignRole($adminRole);
        }

        $this->actingAs($admin)
            ->get(route('project-variable-costs.create'))
            ->assertOk()
            ->assertSee('Materiały')
            ->assertSee('Niesklasyfikowane')
            ->assertDontSee('Sprzęt jednorazowy')
            ->assertDontSee('Podwykonawcy')
            ->assertDontSee('Narzędzia');
    }
}
