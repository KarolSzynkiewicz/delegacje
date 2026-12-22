<?php

namespace Tests\Feature;

use App\Enums\LogisticsEventStatus;
use App\Enums\LogisticsEventType;
use App\Enums\ServiceActionType;
use App\Enums\TransportMode;
use App\Models\Accommodation;
use App\Models\AccommodationLease;
use App\Models\CostEntry;
use App\Models\Employee;
use App\Models\FixedCostEntry;
use App\Models\Location;
use App\Models\LogisticsEvent;
use App\Models\LogisticsEventParticipant;
use App\Models\Project;
use App\Models\Transport;
use App\Models\TransportCost;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleRepair;
use App\Services\SystemCostRemap;
use App\Support\CostTaxonomy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemCostRemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_transport_ticket_maps_to_fuel_or_ticket_with_company_mpk_and_many_concerns(): void
    {
        $user = User::factory()->create();
        $employee = Employee::factory()->create();
        $other = Employee::factory()->create();
        $vehicle = Vehicle::factory()->create();
        $base = Location::factory()->create();
        $field = Location::factory()->create();

        $event = LogisticsEvent::create([
            'type' => LogisticsEventType::DEPARTURE,
            'status' => LogisticsEventStatus::PLANNED,
            'event_date' => '2026-11-17',
            'end_date' => '2026-11-20',
            'from_location_id' => $base->id,
            'to_location_id' => $field->id,
            'vehicle_id' => $vehicle->id,
            'created_by' => $user->id,
        ]);
        LogisticsEventParticipant::create([
            'logistics_event_id' => $event->id,
            'employee_id' => $other->id,
            'status' => 'pending',
        ]);
        $ticket = Transport::create([
            'logistics_event_id' => $event->id,
            'mode' => TransportMode::TRAIN,
            'ticket_number' => 'PKP-1',
            'departure_datetime' => '2026-11-17 08:00:00',
            'arrival_datetime' => '2026-11-17 12:00:00',
        ]);

        $cost = TransportCost::create([
            'logistics_event_id' => $event->id,
            'vehicle_id' => $vehicle->id,
            'transport_id' => $ticket->id,
            'employee_id' => $employee->id,
            'cost_type' => 'ticket',
            'amount' => 120,
            'currency' => 'PLN',
            'cost_date' => '2026-11-17',
            'created_by' => $user->id,
        ]);

        $entry = CostEntry::query()
            ->where('source_type', CostEntry::SOURCE_TRANSPORT)
            ->where('source_id', $cost->id)
            ->firstOrFail();

        $this->assertSame('transport.ticket', $entry->category);
        $this->assertSame(CostEntry::MPK_COMPANY, $entry->mpk_type);
        $this->assertEqualsCanonicalizing(
            [
                'employee:'.$employee->id,
                'employee:'.$other->id,
                'vehicle:'.$vehicle->id,
                'logistics_event:'.$event->id,
                'transport:'.$ticket->id,
            ],
            $entry->concerns()->get()->map(fn ($c) => $c->concernable_type.':'.$c->concernable_id)->all()
        );
    }

    public function test_parking_transport_cost_becomes_uncategorized(): void
    {
        $user = User::factory()->create();
        $cost = TransportCost::create([
            'cost_type' => 'parking',
            'amount' => 20,
            'currency' => 'PLN',
            'cost_date' => '2026-11-18',
            'created_by' => $user->id,
        ]);

        $this->assertDatabaseHas('cost_entries', [
            'source_type' => CostEntry::SOURCE_TRANSPORT,
            'source_id' => $cost->id,
            'category' => CostTaxonomy::UNCATEGORIZED,
            'mpk_type' => CostEntry::MPK_COMPANY,
        ]);
    }

    public function test_repair_maps_action_to_fleet_taxonomy_and_concerns_vehicle_and_project(): void
    {
        $vehicle = Vehicle::factory()->create();
        $project = Project::factory()->create();
        $repair = VehicleRepair::create([
            'vehicle_id' => $vehicle->id,
            'project_id' => $project->id,
            'action_type' => ServiceActionType::INSPECTION,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-02',
            'price' => 400,
            'currency' => 'PLN',
        ]);

        $entry = CostEntry::query()
            ->where('source_type', CostEntry::SOURCE_REPAIR)
            ->where('source_id', $repair->id)
            ->firstOrFail();

        $this->assertSame('fleet.inspection', $entry->category);
        $this->assertSame(CostEntry::MPK_COMPANY, $entry->mpk_type);
        $this->assertDatabaseHas('cost_entry_concerns', [
            'cost_entry_id' => $entry->id,
            'concernable_type' => 'vehicle',
            'concernable_id' => $vehicle->id,
        ]);
        $this->assertDatabaseHas('cost_entry_concerns', [
            'cost_entry_id' => $entry->id,
            'concernable_type' => 'project',
            'concernable_id' => $project->id,
        ]);
    }

    public function test_lease_creates_housing_cost_concerned_with_apartment_and_suggests_start_month(): void
    {
        $accommodation = Accommodation::factory()->create(['name' => 'Chata remap']);
        $lease = AccommodationLease::create([
            'accommodation_id' => $accommodation->id,
            'type' => 'wynajmowany',
            'start_date' => '2026-03-15',
            'end_date' => '2026-05-10',
            'monthly_rent' => 1800,
            'currency' => 'EUR',
        ]);

        $entry = CostEntry::query()
            ->where('source_type', CostEntry::SOURCE_LEASE)
            ->where('source_id', $lease->id)
            ->firstOrFail();

        $this->assertSame('rent.housing', $entry->category);
        $this->assertSame(CostEntry::MPK_COMPANY, $entry->mpk_type);
        $this->assertSame(2026, $entry->period_year);
        $this->assertSame(3, $entry->period_month);
        $this->assertSame('accommodation', $entry->concernable_type);
        $this->assertSame($accommodation->id, $entry->concernable_id);
        $this->assertDatabaseHas('cost_entry_concerns', [
            'cost_entry_id' => $entry->id,
            'concernable_type' => 'accommodation',
            'concernable_id' => $accommodation->id,
        ]);
    }

    public function test_fixed_cost_maps_to_company_overhead(): void
    {
        $fixed = FixedCostEntry::create([
            'name' => 'Czynsz biurowy',
            'amount' => 2000,
            'currency' => 'PLN',
            'category' => 'office',
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-31',
            'accounting_date' => '2026-03-05',
        ]);

        app(SystemCostRemap::class)->run();

        $this->assertDatabaseHas('cost_entries', [
            'source_type' => CostEntry::SOURCE_FIXED,
            'source_id' => $fixed->id,
            'category' => 'overhead.other',
            'mpk_type' => CostEntry::MPK_COMPANY,
        ]);
        $this->assertDatabaseHas('cost_entries', [
            'source_type' => CostEntry::SOURCE_FIXED,
            'source_id' => FixedCostEntry::create([
                'name' => 'Księgowość',
                'amount' => 500,
                'currency' => 'PLN',
                'category' => 'accounting',
                'accounting_date' => '2026-03-06',
            ])->id,
            'category' => 'overhead.accounting',
        ]);
    }
}
