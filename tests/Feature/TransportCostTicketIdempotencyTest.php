<?php

namespace Tests\Feature;

use App\Enums\LogisticsEventStatus;
use App\Enums\LogisticsEventType;
use App\Models\Employee;
use App\Models\Location;
use App\Models\LogisticsEvent;
use App\Models\TransportCost;
use App\Models\User;
use App\Services\TransportCostTicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransportCostTicketIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected TransportCostTicketService $tickets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);

        $this->user = User::factory()->create();
        $adminRole = \Spatie\Permission\Models\Role::where('name', 'administrator')->first();
        if ($adminRole) {
            $this->user->assignRole($adminRole);
        }

        $this->actingAs($this->user);
        $this->tickets = app(TransportCostTicketService::class);

        Location::factory()->create(['is_base' => true, 'name' => 'Baza']);
    }

    public function test_upsert_ticket_does_not_duplicate_for_same_employee_and_segment(): void
    {
        $event = $this->makeEvent();
        $employee = Employee::factory()->create();

        $first = $this->tickets->upsertTicket($event, $employee->id, [
            'amount' => 100,
            'currency' => 'PLN',
            'cost_date' => '2026-11-17',
            'description' => 'Bilet - '.$employee->full_name,
            'segment_index' => 0,
        ]);

        $second = $this->tickets->upsertTicket($event, $employee->id, [
            'amount' => 150,
            'currency' => 'EUR',
            'cost_date' => '2026-11-17',
            'description' => 'Bilet - '.$employee->full_name,
            'segment_index' => 0,
        ]);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, TransportCost::query()
            ->where('logistics_event_id', $event->id)
            ->where('cost_type', 'ticket')
            ->count());
        $this->assertEquals('150.00', $second->fresh()->amount);
        $this->assertSame('EUR', $second->fresh()->currency);
        $this->assertSame($employee->id, $second->fresh()->employee_id);
    }

    public function test_upsert_allows_separate_segments_for_same_employee(): void
    {
        $event = $this->makeEvent();
        $employee = Employee::factory()->create();

        $this->tickets->upsertTicket($event, $employee->id, [
            'amount' => 80,
            'currency' => 'PLN',
            'cost_date' => '2026-11-17',
            'description' => 'Bilet (odcinek 1) - '.$employee->full_name,
            'segment_index' => 0,
        ]);
        $this->tickets->upsertTicket($event, $employee->id, [
            'amount' => 90,
            'currency' => 'PLN',
            'cost_date' => '2026-11-17',
            'description' => 'Bilet (odcinek 2) - '.$employee->full_name,
            'segment_index' => 1,
        ]);

        $this->assertSame(2, TransportCost::query()
            ->where('logistics_event_id', $event->id)
            ->where('cost_type', 'ticket')
            ->where('employee_id', $employee->id)
            ->count());
    }

    public function test_departure_store_v2_rejects_empty_session_without_creating_tickets(): void
    {
        session()->forget('departure_v2_data');

        $response = $this->get(route('departures.store-v2'));

        $response->assertRedirect(route('departures.index'));
        $this->assertSame(0, TransportCost::query()->where('cost_type', 'ticket')->count());
    }

    public function test_return_store_v2_rejects_empty_session(): void
    {
        session()->forget('return_trip_v2_data');

        $response = $this->get(route('return-trips.store-v2'));

        $response->assertRedirect(route('return-trips.create'));
        $response->assertSessionHas('error');
    }

    protected function makeEvent(): LogisticsEvent
    {
        $base = Location::query()->where('is_base', true)->firstOrFail();
        $field = Location::factory()->create(['is_base' => false]);

        return LogisticsEvent::create([
            'type' => LogisticsEventType::DEPARTURE,
            'status' => LogisticsEventStatus::PLANNED,
            'event_date' => '2026-11-17',
            'end_date' => '2026-11-20',
            'from_location_id' => $base->id,
            'to_location_id' => $field->id,
            'created_by' => $this->user->id,
        ]);
    }
}
