<?php

namespace App\Support;

use App\Models\CostCategoryMpkRule;
use App\Models\Department;
use Illuminate\Support\Collection;

/**
 * Domyślne MPK rodzaju kosztu: dział, cała firma albo koszyk nieprzypisanych.
 * Projekt z kontekstu kosztu nadpisze tę regułę w późniejszym kroku.
 */
final class CostMpkRules
{
    public const BASKET = 'basket';

    public const COMPANY = 'company';

    /**
     * Rodzaje, które system wystawia sam z biletu, wyjazdu, serwisu, najmu albo płacy.
     *
     * @return list<array{code: string, label: string, group: string}>
     */
    public static function systemKinds(): array
    {
        return [
            ['code' => 'transport.ticket', 'label' => 'Koszty biletów', 'group' => 'Transport'],
            ['code' => 'transport.fuel', 'label' => 'Koszty paliwa', 'group' => 'Transport'],
            ['code' => 'transport.toll', 'label' => 'Koszty opłat drogowych', 'group' => 'Transport'],
            ['code' => 'transport.other', 'label' => 'Koszty parkingu', 'group' => 'Transport'],
            ['code' => 'fleet.repair', 'label' => 'Koszty serwisu', 'group' => 'Flota'],
            ['code' => 'fleet.inspection', 'label' => 'Koszty przeglądów', 'group' => 'Flota'],
            ['code' => 'fleet.tires', 'label' => 'Koszty opon', 'group' => 'Flota'],
            ['code' => 'rent.housing', 'label' => 'Koszty najmu mieszkań', 'group' => 'Najmy'],
            ['code' => 'rent.office', 'label' => 'Koszty najmu biura', 'group' => 'Najmy'],
            ['code' => 'labor.payroll', 'label' => 'Koszty wynagrodzeń', 'group' => 'Praca'],
            ['code' => 'labor.advance', 'label' => 'Koszty zaliczek', 'group' => 'Praca'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function assignableLeaves(): array
    {
        return array_column(self::systemKinds(), 'code');
    }

    public static function isAssignable(?string $category): bool
    {
        return $category !== null && in_array($category, self::assignableLeaves(), true);
    }

    public static function tileLabel(string $category): string
    {
        foreach (self::systemKinds() as $kind) {
            if ($kind['code'] === $category) {
                return $kind['label'];
            }
        }

        return CostTaxonomy::shortLabel($category);
    }

    /**
     * @return array<string, array{target: string, department_id: ?int}>
     */
    public static function assignments(): array
    {
        $out = [];

        foreach (CostCategoryMpkRule::query()->get(['category', 'target', 'department_id']) as $rule) {
            if (! self::isAssignable($rule->category)) {
                continue;
            }

            if ($rule->target === CostCategoryMpkRule::TARGET_COMPANY) {
                $out[$rule->category] = ['target' => self::COMPANY, 'department_id' => null];

                continue;
            }

            if ($rule->target === CostCategoryMpkRule::TARGET_DEPARTMENT && $rule->department_id) {
                $out[$rule->category] = [
                    'target' => 'dept:'.$rule->department_id,
                    'department_id' => (int) $rule->department_id,
                ];
            }
        }

        return $out;
    }

    public static function assign(string $category, string $target): void
    {
        abort_unless(self::isAssignable($category), 422);

        if ($target === self::BASKET) {
            CostCategoryMpkRule::query()->where('category', $category)->delete();

            return;
        }

        if ($target === self::COMPANY) {
            CostCategoryMpkRule::query()->updateOrCreate(
                ['category' => $category],
                ['target' => CostCategoryMpkRule::TARGET_COMPANY, 'department_id' => null]
            );

            return;
        }

        abort_unless(str_starts_with($target, 'dept:'), 422);

        $departmentId = (int) substr($target, 5);
        abort_unless(Department::query()->whereKey($departmentId)->exists(), 422);

        CostCategoryMpkRule::query()->updateOrCreate(
            ['category' => $category],
            ['target' => CostCategoryMpkRule::TARGET_DEPARTMENT, 'department_id' => $departmentId]
        );
    }

    /**
     * @param  Collection<int, Department>  $departments
     * @return list<array{department: Department, depth: int}>
     */
    public static function departmentRows(Collection $departments): array
    {
        $byParent = $departments->groupBy(fn (Department $department) => $department->parent_id ?? 0);
        $rows = [];
        $walk = function (int $parentId, int $depth) use (&$walk, &$rows, $byParent): void {
            foreach ($byParent->get($parentId, collect())->sortBy(['sort_order', 'name']) as $department) {
                $rows[] = ['department' => $department, 'depth' => $depth];
                $walk($department->id, $depth + 1);
            }
        };
        $walk(0, 0);

        $seen = collect($rows)->pluck('department.id')->all();
        foreach ($departments as $department) {
            if (! in_array($department->id, $seen, true)) {
                $rows[] = ['department' => $department, 'depth' => 0];
            }
        }

        return $rows;
    }
}
