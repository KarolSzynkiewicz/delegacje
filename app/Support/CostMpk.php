<?php

namespace App\Support;

use App\Models\BankTransaction;
use App\Models\BankTransactionSplit;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\Department;
use App\Models\Project;
use Illuminate\Database\Eloquent\Model;

/**
 * MPK na wyciągu: ręczny wybór, powiązany koszt, zapisane MPK, projekt z „dotyczy” albo reguła kategorii.
 */
final class CostMpk
{
    /** @var array<string, array{target: string, department_id: ?int}>|null */
    private static ?array $assignmentCache = null;

    /**
     * @return array{0: ?string, 1: ?int}
     */
    public static function resolve(Model $row): array
    {
        if ($row->mpk_manual && $row->mpk_type) {
            return [$row->mpk_type, $row->mpk_id ? (int) $row->mpk_id : null];
        }

        $fromLink = self::fromLinkedCost($row);
        if ($fromLink[0]) {
            return $fromLink;
        }

        if ($row->mpk_type) {
            return [$row->mpk_type, $row->mpk_id ? (int) $row->mpk_id : null];
        }

        return self::derive($row);
    }

    /**
     * Katalog do pickera MPK: działy w kolejności drzewa i projekty, bez przełączania zakładek.
     *
     * @return array{departments: list<array{id: int, parent_id: ?int, label: string, depth: int, under: ?string}>, projects: list<array{id: int, label: string}>}
     */
    public static function pickerCatalog(string $term = ''): array
    {
        $term = trim($term);
        $departments = Department::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id', 'sort_order']);

        $rows = [];
        foreach (CostMpkRules::departmentRows($departments) as $row) {
            $department = $row['department'];
            $rows[] = [
                'id' => (int) $department->id,
                'parent_id' => $department->parent_id ? (int) $department->parent_id : null,
                'label' => $department->name,
                'depth' => (int) $row['depth'],
                'under' => null,
            ];
        }

        $byId = [];
        foreach ($rows as $row) {
            $byId[$row['id']] = $row;
        }
        foreach ($rows as $index => $row) {
            $parts = [];
            $parentId = $row['parent_id'];
            $guard = 0;
            while ($parentId && isset($byId[$parentId]) && $guard < 20) {
                array_unshift($parts, $byId[$parentId]['label']);
                $parentId = $byId[$parentId]['parent_id'];
                $guard++;
            }
            $rows[$index]['under'] = $parts === [] ? null : implode(' · ', $parts);
        }

        if ($term !== '') {
            $needle = mb_strtolower($term);
            $keep = [];
            foreach ($rows as $row) {
                if (str_contains(mb_strtolower($row['label']), $needle)) {
                    $keep[$row['id']] = true;
                }
            }
            $byId = [];
            foreach ($rows as $row) {
                $byId[$row['id']] = $row;
            }
            foreach (array_keys($keep) as $id) {
                $parentId = $byId[$id]['parent_id'] ?? null;
                while ($parentId && isset($byId[$parentId])) {
                    $keep[$parentId] = true;
                    $parentId = $byId[$parentId]['parent_id'];
                }
            }
            $rows = array_values(array_filter($rows, fn (array $row) => isset($keep[$row['id']])));
        }

        return [
            'departments' => $rows,
            'projects' => Project::query()
                ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
                ->orderBy('name')
                ->limit(200)
                ->get(['id', 'name'])
                ->map(fn (Project $p) => ['id' => (int) $p->id, 'label' => $p->name])
                ->all(),
        ];
    }

    public static function label(Model $row): ?string
    {
        [$type, $id] = self::resolve($row);

        if ($type === CostEntry::MPK_PROJECT && $id) {
            if (
                $row->mpk_type === CostEntry::MPK_PROJECT
                && (int) $row->mpk_id === $id
                && $row->relationLoaded('mpkProject')
                && $row->mpkProject
            ) {
                return $row->mpkProject->name;
            }

            return \App\Models\Project::query()->whereKey($id)->value('name') ?: 'Projekt #'.$id;
        }

        if ($type === CostEntry::MPK_COMPANY) {
            return 'Cała firma';
        }

        if ($type === CostEntry::MPK_DEPARTMENT && $id) {
            return \App\Models\Department::query()->whereKey($id)->value('name') ?: 'Dział #'.$id;
        }

        return null;
    }

    public static function applyResolved(Model $row): void
    {
        if ($row->mpk_manual || $row->mpk_type) {
            return;
        }

        self::refresh($row);
    }

    public static function refresh(Model $row): void
    {
        if ($row->mpk_manual) {
            return;
        }

        [$type, $id] = self::fromLinkedCost($row);
        if (! $type) {
            [$type, $id] = self::derive($row);
        }

        if ($row->mpk_type === $type && ((int) ($row->mpk_id ?? 0) === (int) ($id ?? 0))) {
            return;
        }

        $row->forceFill([
            'mpk_type' => $type,
            'mpk_id' => $id,
        ])->saveQuietly();
    }

    /**
     * @return array{0: ?string, 1: ?int}
     */
    private static function derive(Model $row): array
    {
        $projectIds = [];
        if (method_exists($row, 'concerns')) {
            $concerns = $row->relationLoaded('concerns') ? $row->concerns : $row->concerns()->get();
            foreach ($concerns as $concern) {
                if ($concern->concernable_type === 'project' && $concern->concernable_id) {
                    $projectIds[] = (int) $concern->concernable_id;
                }
            }
        }
        $projectIds = array_values(array_unique($projectIds));
        if (count($projectIds) === 1) {
            return [CostEntry::MPK_PROJECT, $projectIds[0]];
        }

        if ($row->concernable_type === 'project' && $row->concernable_id) {
            return [CostEntry::MPK_PROJECT, (int) $row->concernable_id];
        }

        return self::fromCategoryRule($row->category);
    }

    /**
     * @return array{0: ?string, 1: ?int}
     */
    private static function fromLinkedCost(Model $row): array
    {
        $links = $row->relationLoaded('activeCostLinks')
            ? $row->activeCostLinks
            : $row->activeCostLinks()->with('costEntry')->get();

        $fallback = [null, null];
        foreach ($links as $link) {
            if ($link->status === CostLink::STATUS_REJECTED) {
                continue;
            }
            $entry = $link->relationLoaded('costEntry')
                ? $link->costEntry
                : $link->costEntry()->first();
            if (! $entry?->mpk_type) {
                continue;
            }
            $resolved = [$entry->mpk_type, $entry->mpk_id ? (int) $entry->mpk_id : null];
            if ($link->status === CostLink::STATUS_CONFIRMED) {
                return $resolved;
            }
            if (! $fallback[0]) {
                $fallback = $resolved;
            }
        }

        return $fallback;
    }

    /**
     * @return array{0: ?string, 1: ?int}
     */
    private static function fromCategoryRule(?string $category): array
    {
        if (! $category) {
            return [null, null];
        }

        $rule = self::assignments()[$category] ?? null;
        if ($rule) {
            if ($rule['target'] === CostMpkRules::COMPANY) {
                return [CostEntry::MPK_COMPANY, null];
            }
            if ($rule['department_id']) {
                return [CostEntry::MPK_DEPARTMENT, (int) $rule['department_id']];
            }
        }

        $group = CostTaxonomy::groupOf($category);
        if (in_array($group, ['transport', 'fleet', 'rent', 'overhead'], true)) {
            return [CostEntry::MPK_COMPANY, null];
        }

        return [null, null];
    }

    /**
     * @return array<string, array{target: string, department_id: ?int}>
     */
    private static function assignments(): array
    {
        return self::$assignmentCache ??= CostMpkRules::assignments();
    }

    public static function backfill(): void
    {
        BankTransaction::query()->with(['activeCostLinks.costEntry'])->orderBy('id')->each(function (BankTransaction $tx) {
            self::applyResolved($tx);
        });

        BankTransactionSplit::query()->with(['activeCostLinks.costEntry'])->orderBy('id')->each(function (BankTransactionSplit $split) {
            self::applyResolved($split);
        });
    }
}
