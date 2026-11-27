<?php

namespace App\Http\Controllers;

use App\Http\Requests\PrepareReturnTripRequest;
use App\Http\Requests\StoreReturnTripRequest;
use App\Http\Requests\UpdateReturnTripRequest;
use App\Models\Employee;
use App\Models\Location;
use App\Models\LogisticsEvent;
use App\Models\Vehicle;
use App\Services\AssignmentQueryService;
use App\Services\ReturnTripService;
use App\Services\TransportCostTicketService;
use App\Support\VehicleDocumentExpiry;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReturnTripController extends Controller
{
    public function __construct(
        protected ReturnTripService $returnTripService,
        protected AssignmentQueryService $assignmentQueryService,
        protected TransportCostTicketService $transportCostTicketService
    ) {}

    /**
     * Display a listing of return trips.
     */
    public function index(): View
    {
        return view('return-trips.index');
    }

    /**
     * Show the form for creating a new return trip.
     */
    public function create(): View
    {
        // Employees will be loaded dynamically via Livewire based on selected date
        $vehicles = Vehicle::where('type', 'company_vehicle')
            ->operational()
            ->orderBy('registration_number')
            ->get();

        $baseLocation = Location::getBase();

        $vehicleDocConfirmPayload = VehicleDocumentExpiry::confirmPayload($vehicles);

        return view('return-trips.create', compact('vehicles', 'baseLocation', 'vehicleDocConfirmPayload'));
    }

    /**
     * Handle form submission - prepare return trip first.
     * Works for both create and edit modes.
     */
    public function prepareFromForm(PrepareReturnTripRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        // Ręczne zbudowanie query string, tablice są poprawnie zakodowane
        $query = http_build_query($validated);

        return redirect(route('return-trips.prepare').'?'.$query);
    }

    /**
     * Prepare return trip (dry-run / simulation).
     * Shows what will happen without committing changes.
     */
    public function prepare(PrepareReturnTripRequest $request): View|RedirectResponse
    {
        // If no data provided, redirect to appropriate form
        if (! $request->has('employee_ids') && ! $request->old('employee_ids')) {
            $isEditMode = $request->input('edit_mode', false);
            $returnTripId = $request->input('return_trip_id');

            if ($isEditMode && $returnTripId) {
                return redirect()
                    ->route('return-trips.edit', $returnTripId)
                    ->with('info', 'Proszę wypełnić formularz przygotowania zjazdu.');
            }

            return redirect()->route('return-trips.create')
                ->with('info', 'Proszę wypełnić formularz przygotowania zjazdu.');
        }

        // Get data from request (either from POST or from old input)
        $validated = $request->validated();

        try {
            $employeeIds = $validated['employee_ids'];
            $returnDate = \Carbon\Carbon::parse($validated['return_date']);
            $returnVehicle = isset($validated['vehicle_id'])
                ? Vehicle::findOrFail($validated['vehicle_id'])
                : null;
            $endDate = isset($validated['end_date'])
                ? \Carbon\Carbon::parse($validated['end_date'])
                : null;

            $isEditMode = $validated['edit_mode'] ?? false;
            $returnTripId = $validated['return_trip_id'] ?? null;
            $excludeEventId = ($isEditMode && $returnTripId) ? $returnTripId : null;

            $preparation = $this->returnTripService->prepareZjazd($employeeIds, $returnDate, $returnVehicle, $endDate, $excludeEventId);

            // Store preparation in session for commit
            session(['return_trip_preparation' => serialize($preparation)]);

            // Get employee names for display
            $employeeNames = [];
            foreach ($validated['employee_ids'] as $employeeId) {
                $employee = \App\Models\Employee::find($employeeId);
                if ($employee) {
                    $employeeNames[$employeeId] = $employee->full_name;
                }
            }

            $returnVehicle = isset($validated['vehicle_id'])
                ? Vehicle::find($validated['vehicle_id'])
                : null;

            return view('return-trips.prepare', compact('preparation', 'employeeNames', 'returnVehicle', 'validated', 'isEditMode', 'returnTripId'));
        } catch (\Illuminate\Validation\ValidationException $e) {
            $isEditMode = $request->input('edit_mode', false);
            $returnTripId = $request->input('return_trip_id');

            if ($isEditMode && $returnTripId) {
                return redirect()
                    ->route('return-trips.edit', $returnTripId)
                    ->withErrors($e->errors())
                    ->withInput();
            }

            return redirect()
                ->route('return-trips.create')
                ->withErrors($e->errors())
                ->withInput();
        } catch (\Exception $e) {
            $isEditMode = $request->input('edit_mode', false);
            $returnTripId = $request->input('return_trip_id');

            if ($isEditMode && $returnTripId) {
                return redirect()
                    ->route('return-trips.edit', $returnTripId)
                    ->with('error', 'Wystąpił błąd podczas przygotowania zjazdu: '.$e->getMessage())
                    ->withInput();
            }

            return redirect()
                ->route('return-trips.create')
                ->with('error', 'Wystąpił błąd podczas przygotowania zjazdu: '.$e->getMessage())
                ->withInput();
        }
    }

    /**
     * Store a newly created return trip (commit the preparation).
     */
    public function store(StoreReturnTripRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        // Get preparation from session
        $preparationSerialized = session('return_trip_preparation');
        if (! $preparationSerialized) {
            return redirect()
                ->route('return-trips.create')
                ->with('error', 'Sesja przygotowania zjazdu wygasła. Proszę przygotować zjazd ponownie.');
        }

        try {
            // Get existing event if editing
            $existingEvent = null;
            $preparation = null;

            if (isset($validated['return_trip_id'])) {
                $existingEvent = LogisticsEvent::findOrFail($validated['return_trip_id']);

                // Only allow updating if status is not CANCELLED
                if ($existingEvent->status === \App\Enums\LogisticsEventStatus::CANCELLED) {
                    return redirect()
                        ->route('return-trips.show', $existingEvent)
                        ->with('error', 'Nie można edytować anulowanych zjazdów.');
                }

                // Get preparation data from session before reversing
                // We need employee_ids, return_date, and vehicle_id from the original preparation
                $originalPreparation = unserialize($preparationSerialized);

                // Reverse previous return trip changes (restore original end dates)
                // This must be done BEFORE preparing new zjazd to restore the state
                $this->returnTripService->reverseZjazd($existingEvent);

                // Re-prepare the return trip with restored assignments
                // This is necessary because the original preparation was done on already-shortened assignments
                $employeeIds = $originalPreparation->employeeIds;
                $returnDate = $originalPreparation->returnDate;
                $returnVehicle = $originalPreparation->returnVehicle;
                $endDate = isset($validated['end_date'])
                    ? \Carbon\Carbon::parse($validated['end_date'])
                    : null;

                $preparation = $this->returnTripService->prepareZjazd($employeeIds, $returnDate, $returnVehicle, $endDate, $existingEvent->id);
            } else {
                // For new return trips, use preparation from session
                $preparation = unserialize($preparationSerialized);
            }

            // Commit the return trip (create or update)
            $notes = $validated['notes'] ?? null;
            $status = isset($validated['status'])
                ? \App\Enums\LogisticsEventStatus::from($validated['status'])
                : null;
            $endDate = isset($validated['end_date'])
                ? \Carbon\Carbon::parse($validated['end_date'])
                : null;
            $event = $this->returnTripService->commitZjazd($preparation, $notes, $existingEvent, $status, $endDate);

            // Clear preparation from session
            session()->forget('return_trip_preparation');

            return redirect()
                ->route('return-trips.show', $event)
                ->with('success', 'Zjazd został utworzony pomyślnie.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()
                ->back()
                ->withErrors($e->errors())
                ->withInput();
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', 'Wystąpił błąd podczas tworzenia zjazdu: '.$e->getMessage())
                ->withInput();
        }
    }

    /**
     * Display the specified return trip.
     */
    public function show(LogisticsEvent $returnTrip): View
    {
        $returnTrip->load([
            'vehicle',
            'fromLocation',
            'toLocation',
            'creator',
            'participants.employee',
            'participants.assignment' => function ($morphTo) {
                $morphTo->morphWith([
                    \App\Models\VehicleAssignment::class => ['vehicle'],
                    \App\Models\ProjectAssignment::class => ['project'],
                    \App\Models\AccommodationAssignment::class => ['accommodation'],
                ]);
            },
            'transportCosts' => fn ($query) => $query->orderBy('cost_date', 'desc'),
        ]);

        return view('return-trips.show', compact('returnTrip'));
    }

    /**
     * Show the form for editing a return trip.
     * Only allowed for PLANNED status.
     */
    public function edit(LogisticsEvent $returnTrip): View|RedirectResponse
    {
        return redirect()
            ->route('return-trips.show', $returnTrip)
            ->with('error', 'Edycja zjazdów jest wyłączona. Możesz tylko anulować zjazd.');

        // Only allow editing if status is not CANCELLED and not COMPLETED
        if ($returnTrip->status === \App\Enums\LogisticsEventStatus::CANCELLED) {
            return redirect()
                ->route('return-trips.show', $returnTrip)
                ->with('error', 'Nie można edytować anulowanych zjazdów.');
        }

        if ($returnTrip->status === \App\Enums\LogisticsEventStatus::COMPLETED) {
            return redirect()
                ->route('return-trips.show', $returnTrip)
                ->with('error', 'Nie można edytować zakończonych zjazdów.');
        }

        // Get employees with active assignments
        $employees = $this->assignmentQueryService->getEmployeesWithActiveAssignments(Carbon::now());

        $vehicles = Vehicle::where('type', 'company_vehicle')
            ->where(function ($q) use ($returnTrip) {
                $q->whereNull('retired_at');
                if ($returnTrip->vehicle_id) {
                    $q->orWhere('id', $returnTrip->vehicle_id);
                }
            })
            ->orderBy('registration_number')
            ->get();

        // Get current participants
        $currentEmployeeIds = $returnTrip->participants->pluck('employee_id')->toArray();

        return view('return-trips.edit', compact('returnTrip', 'employees', 'vehicles', 'currentEmployeeIds'));
    }

    /**
     * Update a return trip.
     * Reverses previous changes and applies new ones.
     */
    public function update(UpdateReturnTripRequest $request, LogisticsEvent $returnTrip): RedirectResponse
    {
        // Only allow updating if status is PLANNED
        if ($returnTrip->status !== \App\Enums\LogisticsEventStatus::PLANNED) {
            return redirect()
                ->route('return-trips.show', $returnTrip)
                ->with('error', 'Można edytować tylko zjazdy ze statusem "Zaplanowane".');
        }

        $validated = $request->validated();

        try {
            // Reverse previous return trip changes
            $this->returnTripService->reverseZjazd($returnTrip);

            // Prepare new return trip
            $employeeIds = $validated['employee_ids'];
            $returnDate = \Carbon\Carbon::parse($validated['return_date']);
            $returnVehicle = isset($validated['vehicle_id'])
                ? Vehicle::findOrFail($validated['vehicle_id'])
                : null;
            $endDate = isset($validated['end_date'])
                ? \Carbon\Carbon::parse($validated['end_date'])
                : null;

            $preparation = $this->returnTripService->prepareZjazd($employeeIds, $returnDate, $returnVehicle, $endDate, $returnTrip->id);

            // Commit new return trip (updates existing event)
            $notes = $validated['notes'] ?? null;
            $endDate = isset($validated['end_date'])
                ? \Carbon\Carbon::parse($validated['end_date'])
                : null;
            $event = $this->returnTripService->commitZjazd($preparation, $notes, $returnTrip, null, $endDate);

            return redirect()
                ->route('return-trips.show', $event)
                ->with('success', 'Zjazd został zaktualizowany pomyślnie.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()
                ->back()
                ->withErrors($e->errors())
                ->withInput();
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', 'Wystąpił błąd podczas aktualizacji zjazdu: '.$e->getMessage())
                ->withInput();
        }
    }

    /**
     * Cancel a return trip.
     * Reverses all assignments and sets status to CANCELLED.
     */
    public function cancel(LogisticsEvent $returnTrip): RedirectResponse
    {
        // Only allow cancellation if status is PLANNED
        if ($returnTrip->status !== \App\Enums\LogisticsEventStatus::PLANNED) {
            return redirect()
                ->route('return-trips.show', $returnTrip)
                ->with('error', 'Można anulować tylko zjazdy ze statusem "Planowany".');
        }

        try {
            // Reverse all assignments (restore original end dates, delete return trip assignments)
            $this->returnTripService->reverseZjazd($returnTrip);

            // Set status to CANCELLED
            $returnTrip->update([
                'status' => \App\Enums\LogisticsEventStatus::CANCELLED,
            ]);

            return redirect()
                ->route('return-trips.show', $returnTrip)
                ->with('success', 'Zjazd został anulowany i wszystkie przypisania zostały cofnięte.');
        } catch (\Exception $e) {
            return redirect()
                ->route('return-trips.show', $returnTrip)
                ->with('error', 'Wystąpił błąd podczas anulowania zjazdu: '.$e->getMessage());
        }
    }

    /**
     * Wypisz jedną osobę ze zjazdu i cofnij tylko jej skrócone przypisania.
     * Koszty biletów zostają.
     */
    public function removeParticipant(LogisticsEvent $returnTrip, Employee $employee): RedirectResponse
    {
        if ($returnTrip->type !== \App\Enums\LogisticsEventType::RETURN) {
            abort(404);
        }

        try {
            $result = $this->returnTripService->removeParticipant($returnTrip, (int) $employee->id);

            $message = 'Wypisano uczestnika: '.$employee->full_name.'.';
            if ($result['assignments_restored'] > 0) {
                $message .= ' Przywrócono '.$result['assignments_restored'].' przypisań do dat sprzed zjazdu.';
            }
            if ($returnTrip->transportCosts()->where('cost_type', 'ticket')->exists()) {
                $message .= ' Koszty biletów pozostały.';
            }

            return redirect()
                ->route('return-trips.show', $returnTrip)
                ->with('success', $message);
        } catch (ValidationException $e) {
            return redirect()
                ->route('return-trips.show', $returnTrip)
                ->with('error', collect($e->errors())->flatten()->first() ?: $e->getMessage());
        } catch (\Exception $e) {
            Log::error('Error removing return trip participant', [
                'return_trip_id' => $returnTrip->id,
                'employee_id' => $employee->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->route('return-trips.show', $returnTrip)
                ->with('error', 'Wystąpił błąd podczas wypisywania uczestnika: '.$e->getMessage());
        }
    }

    /**
     * Create a return trip from Livewire planner session data (v2 flow).
     */
    public function storeV2(Request $request): RedirectResponse
    {
        $lock = Cache::lock('return-trips.store-v2.user.'.(auth()->id() ?? 0), 120);
        if (! $lock->get()) {
            return redirect()
                ->route('return-trips.index')
                ->with('warning', 'Zapis zjazdu już trwa lub został wykonany. Sprawdź listę zjazdów.');
        }

        try {
            $data = session()->pull('return_trip_v2_data', []);
            if (! is_array($data)) {
                $data = [];
            }

            if (empty($data['return_date']) || empty($data['employee_ids'])) {
                return redirect()->route('return-trips.create')
                    ->with('error', 'Brak danych zjazdu. Spróbuj ponownie.');
            }

            try {
                $returnDate = Carbon::parse($data['return_date']);
                $endDate = ! empty($data['end_date']) ? Carbon::parse($data['end_date']) : null;
                $vehicle = ! empty($data['vehicle_id']) ? Vehicle::find($data['vehicle_id']) : null;
                $employeeIds = $data['employee_ids'];

                $preparation = $this->returnTripService->prepareZjazd(
                    $employeeIds,
                    $returnDate,
                    $vehicle,
                    $endDate,
                );

                $returnTrip = $this->returnTripService->commitZjazd(
                    $preparation,
                    $data['notes'] ?? null,
                    endDate: $endDate,
                );

                if (! empty($data['is_public_transport']) && ! empty($data['ticket_costs_per_employee'])) {
                    $this->createReturnTripTicketCosts($returnTrip, $data);
                }

                return redirect()->route('return-trips.show', $returnTrip)
                    ->with('success', 'Zjazd został pomyślnie zapisany.');
            } catch (\Illuminate\Validation\ValidationException $e) {
                session(['return_trip_v2_data' => $data]);
                $msg = collect($e->errors())->flatten()->first() ?? 'Błąd walidacji.';

                return redirect()->route('return-trips.create')
                    ->with('error', $msg);
            } catch (\Exception $e) {
                session(['return_trip_v2_data' => $data]);

                return redirect()->route('return-trips.create')
                    ->with('error', 'Błąd podczas zapisu zjazdu: '.$e->getMessage());
            }
        } finally {
            $lock->release();
        }
    }

    private function createReturnTripTicketCosts(\App\Models\LogisticsEvent $returnTrip, array $data): void
    {
        $startAirportId = $data['start_airport_location_id'] ?? null;
        $endAirportId = $data['end_airport_location_id'] ?? null;
        $costDate = $returnTrip->event_date
            ?? (isset($data['return_date']) ? Carbon::parse($data['return_date']) : now()->startOfDay());
        $costDateString = Carbon::parse($costDate)->toDateString();

        foreach (($data['ticket_costs_per_employee'] ?? []) as $employeeId => $costData) {
            $amount = $costData['amount'] ?? null;
            $currency = $costData['currency'] ?? 'PLN';

            if (! $amount) {
                continue;
            }

            $employee = Employee::find($employeeId);
            if (! $employee) {
                continue;
            }

            $airportNote = null;
            if ($startAirportId || $endAirportId) {
                $airportNames = Location::whereIn('id', array_filter([(int) $startAirportId, (int) $endAirportId]))
                    ->pluck('name', 'id');
                $fromName = $airportNames[(int) $startAirportId] ?? null;
                $toName = $airportNames[(int) $endAirportId] ?? null;
                if ($fromName && $toName) {
                    $airportNote = 'Lotnisko: '.$fromName.' → '.$toName;
                }
            }

            $this->transportCostTicketService->upsertTicket($returnTrip, (int) $employeeId, [
                'amount' => $amount,
                'currency' => $currency,
                'cost_date' => $costDateString,
                'description' => 'Bilet powrotny – '.$employee->full_name,
                'file_path' => $costData['attachment_path'] ?? null,
                'notes' => $airportNote,
                'segment_index' => 0,
                'created_by' => auth()->id() ?? 1,
            ]);
        }
    }
}
