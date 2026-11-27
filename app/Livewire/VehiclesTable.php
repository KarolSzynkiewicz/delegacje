<?php

namespace App\Livewire;

use App\Livewire\Concerns\InteractsWithSortableTable;
use App\Models\Vehicle;
use App\Models\VehicleAssignment;
use App\Support\VehicleListNavigator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class VehiclesTable extends Component
{
    use InteractsWithSortableTable;
    use WithPagination;

    public $search = '';

    public $conditionFilter = '';

    public $statusFilter = '';

    public $locationFilter = '';

    public $statusDate = '';

    /** When false (default), retired vehicles stay off the fleet list. */
    public bool $showRetired = false;

    public $sortField = 'registration_number';

    public $sortDirection = 'asc';

    protected $queryString = [
        'search' => ['except' => ''],
        'conditionFilter' => ['except' => ''],
        'statusFilter' => ['except' => ''],
        'locationFilter' => ['except' => ''],
        'statusDate' => ['except' => ''],
        'showRetired' => ['except' => false],
        'sortField' => ['except' => 'registration_number'],
        'sortDirection' => ['except' => 'asc'],
    ];

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingConditionFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingLocationFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusDate(): void
    {
        $this->resetPage();
    }

    public function updatingShowRetired(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->conditionFilter = '';
        $this->statusFilter = '';
        $this->locationFilter = '';
        $this->statusDate = '';
        $this->showRetired = false;
        $this->sortField = 'registration_number';
        $this->sortDirection = 'asc';
        $this->resetPage();
        VehicleListNavigator::forget();
    }

    public function paginationView(): string
    {
        return 'vendor.livewire.simple-pagination';
    }

    protected function sortableFields(): array
    {
        return ['registration_number', 'brand', 'model'];
    }

    public function vehicleOpenUrl(Vehicle $vehicle): string
    {
        return VehicleListNavigator::itemUrl($vehicle);
    }

    public function render()
    {
        $checkDate = $this->statusDate ? Carbon::parse($this->statusDate) : now();
        $query = $this->filteredVehiclesQuery($checkDate);
        $this->applySortToQuery($query);

        if ($this->locationFilter) {
            $allVehicles = $query->get();
            $locationTracker = app(\App\Services\LocationTrackingService::class);

            $filteredVehicles = $allVehicles->filter(function ($vehicle) use ($locationTracker, $checkDate) {
                $status = $locationTracker->getVehicleLocationStatus($vehicle, $checkDate);

                return match ($this->locationFilter) {
                    'base' => ! $status['outside_base'] && ! $status['in_transit'],
                    'transit' => $status['in_transit'],
                    'field' => $status['outside_base'] && ! $status['in_transit'],
                    default => true,
                };
            })->values();

            $this->rememberVehicleList($filteredVehicles->pluck('id'));

            $currentPage = $this->getPage();
            $perPage = 10;
            $vehicles = new LengthAwarePaginator(
                $filteredVehicles->slice(($currentPage - 1) * $perPage, $perPage)->values(),
                $filteredVehicles->count(),
                $perPage,
                $currentPage,
                ['path' => request()->url(), 'query' => request()->query()]
            );
        } else {
            $idQuery = clone $query;
            $this->rememberVehicleList(
                $idQuery->limit(500)->pluck('vehicles.id')
            );

            $query->addSelect([
                'unique_employees_count' => VehicleAssignment::select(DB::raw('count(distinct employee_id)'))
                    ->whereColumn('vehicle_id', 'vehicles.id')
                    ->where('start_date', '<=', $checkDate)
                    ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $checkDate)),
            ]);

            $vehicles = $query->paginate(10);
        }

        return view('livewire.vehicles-table', [
            'vehicles' => $vehicles,
            'checkDate' => $checkDate,
        ]);
    }

    /**
     * @return Builder<Vehicle>
     */
    protected function filteredVehiclesQuery(Carbon $checkDate): Builder
    {
        $query = Vehicle::query();
        if (! $this->showRetired) {
            $query->operational();
        }

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('registration_number', 'like', '%'.$this->search.'%')
                    ->orWhere('brand', 'like', '%'.$this->search.'%')
                    ->orWhere('model', 'like', '%'.$this->search.'%');
            });
        }

        if ($this->conditionFilter) {
            $query->where('technical_condition', $this->conditionFilter);
        }

        if ($this->statusFilter === 'occupied') {
            $query->whereHas('assignments', function ($q) use ($checkDate) {
                $q->where('start_date', '<=', $checkDate)
                    ->where(fn ($q2) => $q2->whereNull('end_date')->orWhere('end_date', '>=', $checkDate));
            });
        } elseif ($this->statusFilter === 'available') {
            $query->whereDoesntHave('assignments', function ($q) use ($checkDate) {
                $q->where('start_date', '<=', $checkDate)
                    ->where(fn ($q2) => $q2->whereNull('end_date')->orWhere('end_date', '>=', $checkDate));
            });
        }

        return $query;
    }

    /**
     * @param  Collection<int, mixed>|iterable<int, mixed>  $ids
     */
    protected function rememberVehicleList(iterable $ids): void
    {
        $fingerprint = md5((string) json_encode([
            'search' => $this->search,
            'conditionFilter' => $this->conditionFilter,
            'statusFilter' => $this->statusFilter,
            'locationFilter' => $this->locationFilter,
            'statusDate' => $this->statusDate,
            'showRetired' => $this->showRetired,
            'sortField' => $this->sortField,
            'sortDirection' => $this->sortDirection,
        ]));

        if (VehicleListNavigator::isCurrent($fingerprint)) {
            return;
        }

        $ordered = collect($ids)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->take(500)
            ->values()
            ->all();

        VehicleListNavigator::rememberWithFingerprint($fingerprint, $ordered);
    }
}
