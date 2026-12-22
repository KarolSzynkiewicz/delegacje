<?php

namespace Tests\Unit;

use App\Enums\ServiceActionType;
use App\Models\Advance;
use App\Models\Payroll;
use App\Models\ProjectVariableCost;
use App\Models\TransportCost;
use App\Models\VehicleRepair;
use App\Support\CostTaxonomy;
use Tests\TestCase;

class CostTaxonomyTest extends TestCase
{
    public function test_maps_transport_project_and_repair_sources(): void
    {
        $transport = new TransportCost(['cost_type' => 'ticket', 'employee_id' => 5]);
        $this->assertSame('transport.ticket', CostTaxonomy::fromSource($transport));
        $this->assertSame(['employee', 5], CostTaxonomy::concernableFromSource($transport));

        $project = new ProjectVariableCost(['category' => 'material', 'project_id' => 9]);
        $this->assertSame('project.material', CostTaxonomy::fromSource($project));
        $this->assertSame(['project', 9], CostTaxonomy::concernableFromSource($project));

        $repair = new VehicleRepair([
            'action_type' => ServiceActionType::TIRES,
            'vehicle_id' => 3,
        ]);
        $this->assertSame('fleet.tires', CostTaxonomy::fromSource($repair));
        $this->assertSame(['vehicle', 3], CostTaxonomy::concernableFromSource($repair));

        $payroll = new Payroll(['employee_id' => 12]);
        $this->assertSame('labor.payroll', CostTaxonomy::fromSource($payroll));
        $this->assertSame(['employee', 12], CostTaxonomy::concernableFromSource($payroll));

        $advance = new Advance(['employee_id' => 12]);
        $this->assertSame('labor.advance', CostTaxonomy::fromSource($advance));
        $this->assertSame(['employee', 12], CostTaxonomy::concernableFromSource($advance));
    }

    public function test_maps_legacy_fixed_categories(): void
    {
        $this->assertSame('overhead.other', CostTaxonomy::fromFixedCategory('office'));
        $this->assertSame('overhead.other', CostTaxonomy::fromFixedCategory('leasing'));
        $this->assertSame('overhead.other', CostTaxonomy::fromFixedCategory('insurance'));
        $this->assertSame('overhead.accounting', CostTaxonomy::fromFixedCategory('accounting'));
        $this->assertSame('overhead.other', CostTaxonomy::fromFixedCategory(null));
        $this->assertSame(CostTaxonomy::UNCATEGORIZED, CostTaxonomy::fromTransportCostType('parking'));
        $this->assertSame('transport.fuel', CostTaxonomy::fromTransportCostType('fuel'));
        $this->assertSame('transport.ticket', CostTaxonomy::fromTransportCostType('ticket'));
    }

    public function test_leaf_labels_are_grouped(): void
    {
        $this->assertStringContainsString('Transport', CostTaxonomy::label('transport.fuel'));
        $this->assertStringContainsString('Praca', CostTaxonomy::label('labor.payroll'));
        $this->assertTrue(CostTaxonomy::isValid('project.material'));
        $this->assertFalse(CostTaxonomy::isValid('project.tools'));
        $this->assertSame(CostTaxonomy::UNCATEGORIZED, CostTaxonomy::fromProjectCategory('tools'));
        $this->assertSame(CostTaxonomy::UNCATEGORIZED, CostTaxonomy::normalizeLeaf('project.tools'));
        $this->assertTrue(CostTaxonomy::isValid('fleet.leasing'));
        $this->assertTrue(CostTaxonomy::isValid('labor.advance'));
        $this->assertFalse(CostTaxonomy::isValid('transport.parking'));
        $this->assertFalse(CostTaxonomy::isValid('nope'));
        $this->assertSame('transport.other', CostTaxonomy::normalizeLeaf('transport.parking'));
        $this->assertSame('fleet.leasing', CostTaxonomy::normalizeLeaf('transport.leasing'));
    }
}
