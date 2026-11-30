<?php

namespace App\Support;

use App\Enums\ServiceActionType;
use App\Models\Advance;
use App\Models\FixedCostEntry;
use App\Models\Payroll;
use App\Models\ProjectVariableCost;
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
        return match (true) {
            $source instanceof ProjectVariableCost => $source->project_id
                ? ['project', (int) $source->project_id]
                : [null, null],
            $source instanceof VehicleRepair => $source->vehicle_id
                ? ['vehicle', (int) $source->vehicle_id]
                : [null, null],
            $source instanceof TransportCost => self::concernableFromTransport($source),
            $source instanceof Payroll, $source instanceof Advance => $source->employee_id
                ? ['employee', (int) $source->employee_id]
                : [null, null],
            default => [null, null],
        };
    }

    public static function fromTransportCostType(?string $costType): string
    {
        return match ($costType) {
            'fuel' => 'transport.fuel',
            'ticket' => 'transport.ticket',
            'parking' => 'transport.other',
            'toll' => 'transport.toll',
            'other' => 'transport.other',
            default => 'transport.other',
        };
    }

    public static function fromProjectCategory(?string $category): string
    {
        return match ($category) {
            'material' => 'project.material',
            'equipment' => 'project.equipment',
            'subcontractor' => 'project.subcontractor',
            'food' => 'project.food',
            'tools' => 'project.tools',
            'permits' => 'project.permits',
            'other' => 'project.other',
            default => 'project.other',
        };
    }

    public static function fromFixedCategory(?string $category): string
    {
        // Legacy FixedCostTemplate::categoryOptions()
        return match ($category) {
            'office' => 'rent.office',
            'accounting' => 'overhead.accounting',
            'software' => 'overhead.software',
            'leasing' => 'fleet.leasing',
            'insurance' => 'fleet.insurance',
            'marketing' => 'overhead.marketing',
            'hr' => 'overhead.hr',
            'bank' => 'overhead.bank',
            'taxes' => 'overhead.taxes',
            'other' => 'overhead.other',
            default => self::UNCATEGORIZED,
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
     * @return array{0: ?string, 1: ?int}
     */
    private static function concernableFromTransport(TransportCost $source): array
    {
        if ($source->employee_id) {
            return ['employee', (int) $source->employee_id];
        }
        if ($source->vehicle_id) {
            return ['vehicle', (int) $source->vehicle_id];
        }
        if ($source->logistics_event_id) {
            return ['logistics_event', (int) $source->logistics_event_id];
        }

        return [null, null];
    }
}
