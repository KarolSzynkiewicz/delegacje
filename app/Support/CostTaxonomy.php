<?php

namespace App\Support;

use App\Enums\ServiceActionType;
use App\Models\AccommodationLease;
use App\Models\Advance;
use App\Models\FixedCostEntry;
use App\Models\Payroll;
use App\Models\ProjectAssignment;
use App\Models\ProjectVariableCost;
use App\Models\TimeLog;
use App\Models\TransportCost;
use App\Models\VehicleRepair;
use Illuminate\Database\Eloquent\Model;

/**
 * Jedna taksonomia kosztów + mapowanie ze starych pól źródeł.
 */
final class CostTaxonomy
{
    public const UNCATEGORIZED = 'other.uncategorized';

    /**
     * @return array<string, string> groupKey => label
     */
    public static function groups(): array
    {
        return config('cost_taxonomy.groups', []);
    }

    /**
     * @return array<string, array{group: string, label: string}>
     */
    public static function leaves(): array
    {
        return config('cost_taxonomy.leaves', []);
    }

    /**
     * @return array<string, string> leafCode => label (płasko do selectów)
     */
    public static function leafOptions(): array
    {
        $out = [];
        foreach (self::leaves() as $code => $meta) {
            $group = self::groups()[$meta['group']] ?? $meta['group'];
            $out[$code] = $group.' — '.$meta['label'];
        }

        return $out;
    }

    /**
     * Liście pogrupowane pod `<optgroup>`: groupLabel => [leafCode => leafLabel].
     *
     * @return array<string, array<string, string>>
     */
    public static function leafOptionsGrouped(): array
    {
        $grouped = [];
        foreach (self::leaves() as $code => $meta) {
            $groupLabel = self::groups()[$meta['group']] ?? $meta['group'];
            $grouped[$groupLabel][$code] = $meta['label'];
        }

        return $grouped;
    }

    /**
     * Liście jednej grupy: leafCode => short label.
     *
     * @return array<string, string>
     */
    public static function leavesForGroup(?string $groupKey): array
    {
        if ($groupKey === null || $groupKey === '' || ! array_key_exists($groupKey, self::groups())) {
            return [];
        }

        $out = [];
        foreach (self::leaves() as $code => $meta) {
            if ($meta['group'] === $groupKey) {
                $out[$code] = $meta['label'];
            }
        }

        return $out;
    }

    public static function defaultLeafForGroup(string $groupKey): string
    {
        $leaves = self::leavesForGroup($groupKey);

        return array_key_first($leaves) ?: self::UNCATEGORIZED;
    }

    public static function shortLabel(?string $code): string
    {
        if ($code === null || $code === '') {
            return self::leaves()[self::UNCATEGORIZED]['label'] ?? 'Niesklasyfikowane';
        }

        return self::leaves()[$code]['label'] ?? $code;
    }

    public static function label(?string $code): string
    {
        if ($code === null || $code === '') {
            return self::leaves()[self::UNCATEGORIZED]['label'] ?? 'Niesklasyfikowane';
        }

        $leaf = self::leaves()[$code] ?? null;
        if (! $leaf) {
            return $code;
        }

        $group = self::groups()[$leaf['group']] ?? $leaf['group'];

        return $group.' — '.$leaf['label'];
    }

    public static function groupOf(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return 'other';
        }

        return self::leaves()[$code]['group'] ?? null;
    }

    public static function isValid(?string $code): bool
    {
        return $code !== null && array_key_exists($code, self::leaves());
    }

    /**
     * Liść taksonomii na podstawie istniejącego rekordu źródłowego.
     */
    public static function fromSource(Model $source): string
    {
        return match (true) {
            $source instanceof TransportCost => self::fromTransportCostType($source->cost_type),
            $source instanceof ProjectVariableCost => self::fromProjectCategory($source->category),
            $source instanceof FixedCostEntry => self::fromFixedCategory($source->category),
            $source instanceof VehicleRepair => self::fromRepairAction($source->action_type),
            $source instanceof AccommodationLease => 'rent.housing',
            $source instanceof Payroll => 'labor.payroll',
            $source instanceof Advance => 'labor.advance',
            default => self::UNCATEGORIZED,
        };
    }

    /**
     * @return array{0: ?string, 1: ?int} concernable_type alias, concernable_id
     */
    public static function concernableFromSource(Model $source): array
    {
        $concerns = self::concernsFromSource($source);

        return $concerns[0] ?? [null, null];
    }

    /**
     * Wszystkie obiekty „Dotyczy” wynikające ze źródła.
     *
     * @return list<array{0: string, 1: int}>
     */
    public static function concernsFromSource(Model $source): array
    {
        return match (true) {
            $source instanceof ProjectVariableCost => $source->project_id
                ? [['project', (int) $source->project_id]]
                : [],
            $source instanceof VehicleRepair => self::concernsFromRepair($source),
            $source instanceof TransportCost => self::concernsFromTransport($source),
            $source instanceof AccommodationLease => $source->accommodation_id
                ? [['accommodation', (int) $source->accommodation_id]]
                : [],
            $source instanceof Payroll => self::concernsFromPayroll($source),
            $source instanceof Advance => self::concernsFromAdvance($source),
            default => [],
        };
    }

    /**
     * @return array{0: ?string, 1: ?int}
     */
    public static function mpkFromSource(Model $source): array
    {
        return match (true) {
            $source instanceof ProjectVariableCost => $source->project_id
                ? ['project', (int) $source->project_id]
                : [null, null],
            $source instanceof Payroll => ($projectId = self::uniqueProjectIdForPayroll($source))
                ? ['project', $projectId]
                : [null, null],
            $source instanceof TransportCost,
            $source instanceof VehicleRepair,
            $source instanceof FixedCostEntry,
            $source instanceof AccommodationLease => ['company', null],
            default => [null, null],
        };
    }

    /**
     * Jeden projekt pracownika w okresie wypłaty: najpierw godziny, potem przypisania.
     * Przy zerze albo wielu projektach zwraca null — MPK wtedy nie zgadujemy.
     */
    public static function uniqueProjectIdForPayroll(Payroll $payroll): ?int
    {
        if (! $payroll->employee_id || ! $payroll->period_start || ! $payroll->period_end) {
            return null;
        }

        $fromLogs = TimeLog::query()
            ->join('project_assignments', 'time_logs.project_assignment_id', '=', 'project_assignments.id')
            ->where('project_assignments.employee_id', $payroll->employee_id)
            ->whereBetween('time_logs.start_time', [
                $payroll->period_start->copy()->startOfDay(),
                $payroll->period_end->copy()->endOfDay(),
            ])
            ->whereNotNull('project_assignments.project_id')
            ->distinct()
            ->pluck('project_assignments.project_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($fromLogs->count() === 1) {
            return $fromLogs->first();
        }
        if ($fromLogs->count() > 1) {
            return null;
        }

        $fromAssignments = ProjectAssignment::query()
            ->where('employee_id', $payroll->employee_id)
            ->whereNotNull('project_id')
            ->where('start_date', '<=', $payroll->period_end->copy()->endOfDay())
            ->where(function ($query) use ($payroll) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', $payroll->period_start->copy()->startOfDay());
            })
            ->distinct()
            ->pluck('project_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        return $fromAssignments->count() === 1 ? $fromAssignments->first() : null;
    }

    public static function fromTransportCostType(?string $costType): string
    {
        return match ($costType) {
            'fuel' => 'transport.fuel',
            'ticket' => 'transport.ticket',
            default => self::UNCATEGORIZED,
        };
    }

    public static function fromProjectCategory(?string $category): string
    {
        return match ($category) {
            'material' => 'project.material',
            default => self::UNCATEGORIZED,
        };
    }

    public static function fromFixedCategory(?string $category): string
    {
        // Legacy FixedCostTemplate::categoryOptions()
        return match ($category) {
            'accounting' => 'overhead.accounting',
            'software' => 'overhead.software',
            'marketing' => 'overhead.marketing',
            'hr' => 'overhead.hr',
            'bank' => 'overhead.bank',
            'taxes' => 'overhead.taxes',
            'office', 'leasing', 'insurance', 'other' => 'overhead.other',
            default => 'overhead.other',
        };
    }

    /**
     * Legacy leaf → aktualny (parking/leasing po sprzątaniu taksonomii).
     */
    public static function normalizeLeaf(?string $category): ?string
    {
        if ($category === null || $category === '') {
            return null;
        }

        $normalized = match ($category) {
            'transport.parking' => 'transport.other',
            'transport.leasing' => 'fleet.leasing',
            'project.equipment',
            'project.subcontractor',
            'project.food',
            'project.tools',
            'project.permits',
            'project.other' => self::UNCATEGORIZED,
            default => $category,
        };

        return self::isValid($normalized) ? $normalized : null;
    }

    public static function fromRepairAction(ServiceActionType|string|null $action): string
    {
        $value = $action instanceof ServiceActionType ? $action->value : $action;

        return match ($value) {
            'inspection', 'scheduled' => 'fleet.inspection',
            'tires' => 'fleet.tires',
            default => 'fleet.repair',
        };
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private static function concernsFromTransport(TransportCost $source): array
    {
        $source->loadMissing(['logisticsEvent.participants']);

        $concerns = [];

        if ($source->employee_id) {
            $concerns[] = ['employee', (int) $source->employee_id];
        }

        foreach ($source->logisticsEvent?->participants ?? [] as $participant) {
            if ($participant->employee_id) {
                $concerns[] = ['employee', (int) $participant->employee_id];
            }
        }

        if ($source->vehicle_id) {
            $concerns[] = ['vehicle', (int) $source->vehicle_id];
        } elseif ($source->logisticsEvent?->vehicle_id) {
            $concerns[] = ['vehicle', (int) $source->logisticsEvent->vehicle_id];
        }

        if ($source->logistics_event_id) {
            $concerns[] = ['logistics_event', (int) $source->logistics_event_id];
        }

        if ($source->transport_id) {
            $concerns[] = ['transport', (int) $source->transport_id];
        }

        return $concerns;
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private static function concernsFromRepair(VehicleRepair $source): array
    {
        $concerns = [];

        if ($source->vehicle_id) {
            $concerns[] = ['vehicle', (int) $source->vehicle_id];
        }
        if ($source->project_id) {
            $concerns[] = ['project', (int) $source->project_id];
        }

        return $concerns;
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private static function concernsFromPayroll(Payroll $source): array
    {
        $concerns = [];

        if ($source->employee_id) {
            $concerns[] = ['employee', (int) $source->employee_id];
        }

        $projectId = self::uniqueProjectIdForPayroll($source);
        if ($projectId) {
            $concerns[] = ['project', $projectId];
        }

        if ($source->id) {
            $concerns[] = ['payroll', (int) $source->id];
        }

        return $concerns;
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private static function concernsFromAdvance(Advance $source): array
    {
        $concerns = [];

        if ($source->employee_id) {
            $concerns[] = ['employee', (int) $source->employee_id];
        }

        if ($source->id) {
            $concerns[] = ['advance', (int) $source->id];
        }

        if ($source->payroll_id) {
            $concerns[] = ['payroll', (int) $source->payroll_id];
        }

        return $concerns;
    }
}
