<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Collection;

class OrganizationRoster
{
    /**
     * @param  Collection<int, Department>  $departments
     * @return list<array{slug: string, name: string}>
     */
    public function suggestions(Collection $departments): array
    {
        $presetSlugs = Department::presetSlugs();
        $hasCustom = $departments->contains(
            fn (Department $department) => $department->slug === null || ! in_array($department->slug, $presetSlugs, true)
        );

        if ($hasCustom) {
            return [];
        }

        $existing = $departments->pluck('slug')->filter()->all();

        return array_values(array_filter(
            Department::PRESETS,
            fn (array $preset) => ! in_array($preset['slug'], $existing, true)
        ));
    }

    /**
     * @param  Collection<int, Department>  $departments
     * @return list<array{department: Department, depth: int, parents: Collection<int, Department>, children: list<mixed>}>
     */
    public function tree(Collection $departments): array
    {
        $seen = [];

        return $this->nest($departments, null, 0, $seen);
    }

    /**
     * @param  Collection<int, Department>  $departments
     * @return list<int>
     */
    public function descendantIds(int $departmentId, Collection $departments): array
    {
        $byParent = $departments->groupBy(fn (Department $department) => $department->parent_id);
        $ids = [];
        $queue = [$departmentId];
        $guard = 0;

        while ($queue !== [] && $guard++ < 500) {
            $current = array_shift($queue);
            foreach ($byParent->get($current, collect()) as $child) {
                $ids[] = $child->id;
                $queue[] = $child->id;
            }
        }

        return $ids;
    }

    /**
     * @return array{
     *     is_ceo: bool,
     *     seats: list<array{name: string, role: string}>,
     *     reports_to: list<array{department: string, manager: ?User}>,
     *     works_with: Collection<int, User>
     * }
     */
    public function profile(User $user): array
    {
        $organization = Organization::query()->with('ceo')->first();
        $ceo = $organization?->ceo;
        $departments = Department::query()->with(['head', 'members'])->orderBy('name')->get();
        $byId = $departments->keyBy('id');
        $isCeo = $ceo !== null && $ceo->id === $user->id;

        $seats = [];
        $reports = [];
        $peerIds = [];

        foreach ($departments as $department) {
            $isHead = $department->head_user_id === $user->id;
            $isMember = $department->members->contains('id', $user->id);

            if ($isHead) {
                $seats[] = ['name' => $department->name, 'role' => 'Kierownik'];
                $reports[] = [
                    'department' => $department->name,
                    'manager' => $this->headAbove($department->parent_id, $byId, $user, $ceo),
                ];
                foreach ($department->members as $member) {
                    $peerIds[] = $member->id;
                }
                foreach ($departments as $sibling) {
                    if ($sibling->id === $department->id || $sibling->parent_id !== $department->parent_id) {
                        continue;
                    }
                    if ($sibling->head_user_id) {
                        $peerIds[] = $sibling->head_user_id;
                    }
                }
            } elseif ($isMember) {
                $seats[] = ['name' => $department->name, 'role' => 'Pracownik'];
                $manager = ($department->head && $department->head->id !== $user->id)
                    ? $department->head
                    : $this->headAbove($department->parent_id, $byId, $user, $ceo);
                $reports[] = [
                    'department' => $department->name,
                    'manager' => $manager,
                ];
                if ($department->head) {
                    $peerIds[] = $department->head->id;
                }
                foreach ($department->members as $member) {
                    $peerIds[] = $member->id;
                }
            }
        }

        if ($isCeo) {
            foreach ($departments as $department) {
                if ($department->parent_id === null && $department->head_user_id) {
                    $peerIds[] = $department->head_user_id;
                }
            }
        }

        $directory = $this->directory($departments, $ceo);
        $worksWith = collect($peerIds)
            ->unique()
            ->reject(fn (int $id) => $id === $user->id)
            ->map(fn (int $id) => $directory->get($id))
            ->filter()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return [
            'is_ceo' => $isCeo,
            'seats' => $seats,
            'reports_to' => $reports,
            'works_with' => $worksWith,
        ];
    }

    /**
     * @param  Collection<int, Department>  $byId
     */
    private function headAbove(?int $parentId, Collection $byId, User $self, ?User $ceo): ?User
    {
        $guard = 0;

        while ($parentId && $guard++ < 50) {
            $parent = $byId->get($parentId);
            if (! $parent) {
                break;
            }
            if ($parent->head && $parent->head->id !== $self->id) {
                return $parent->head;
            }
            $parentId = $parent->parent_id;
        }

        if ($ceo && $ceo->id !== $self->id) {
            return $ceo;
        }

        return null;
    }

    /**
     * @param  Collection<int, Department>  $departments
     * @return Collection<int, User>
     */
    private function directory(Collection $departments, ?User $ceo): Collection
    {
        $users = collect();
        if ($ceo) {
            $users->push($ceo);
        }
        foreach ($departments as $department) {
            if ($department->head) {
                $users->push($department->head);
            }
            foreach ($department->members as $member) {
                $users->push($member);
            }
        }

        return $users->keyBy('id');
    }

    /**
     * @param  Collection<int, Department>  $departments
     * @param  array<int, true>  $seen
     * @return list<array{department: Department, depth: int, parents: Collection<int, Department>, children: list<mixed>}>
     */
    private function nest(Collection $departments, ?int $parentId, int $depth, array &$seen): array
    {
        if ($depth > 30) {
            return [];
        }

        return $departments
            ->filter(fn (Department $department) => $department->parent_id === $parentId && ! isset($seen[$department->id]))
            ->sortBy(fn (Department $department) => sprintf('%06d-%s', $department->sort_order, mb_strtolower($department->name)))
            ->values()
            ->map(function (Department $department) use ($departments, $depth, &$seen) {
                $seen[$department->id] = true;
                $blocked = array_merge([$department->id], $this->descendantIds($department->id, $departments));

                return [
                    'department' => $department,
                    'depth' => $depth,
                    'parents' => $departments
                        ->reject(fn (Department $candidate) => in_array($candidate->id, $blocked, true))
                        ->values(),
                    'children' => $this->nest($departments, $department->id, $depth + 1, $seen),
                ];
            })
            ->all();
    }
}
