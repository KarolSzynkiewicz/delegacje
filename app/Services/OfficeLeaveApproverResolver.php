<?php

namespace App\Services;

use App\Enums\OfficeLeaveApproverRole;
use App\Models\Department;
use App\Models\OfficeLeavePolicy;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class OfficeLeaveApproverResolver
{
    /**
     * Kroki zatwierdzania: każdy krok to lista osób połączonych przez LUB.
     * Kolejne kroki muszą przejść po kolei (I).
     *
     * @return list<list<array{id: int, role: string, department_id: int|null}>>
     */
    public function chainFor(User $requester, ?OfficeLeavePolicy $policy = null): array
    {
        $policy ??= OfficeLeavePolicy::current();
        $steps = [];

        foreach ($policy->steps() as $step) {
            $expanded = $this->expandStep($requester, $step['roles']);
            foreach ($expanded as $people) {
                $steps[] = $people;
            }
        }

        $chain = $this->dedupeChain($steps, (int) $requester->id);

        if ($chain === []) {
            throw ValidationException::withMessages([
                'starts_on' => 'Nie da się wskazać osoby zatwierdzającej. Uzupełnij politykę urlopową, kierownika działu albo CEO w organizacji.',
            ]);
        }

        return $chain;
    }

    /**
     * @param  list<array{type: string, department_id: int|null}>  $roles
     * @return list<list<array{id: int, role: string, department_id: int|null}>>
     */
    private function expandStep(User $requester, array $roles): array
    {
        $orPeople = [];
        $uplineSteps = [];

        foreach ($roles as $role) {
            $type = OfficeLeaveApproverRole::tryFrom($role['type']);
            if ($type === null) {
                continue;
            }

            if ($type === OfficeLeaveApproverRole::Upline && count($roles) === 1) {
                foreach ($this->uplineIds($requester) as $headId) {
                    $uplineSteps[] = [[
                        'id' => $headId,
                        'role' => OfficeLeaveApproverRole::Upline->value,
                        'department_id' => null,
                    ]];
                }

                continue;
            }

            foreach ($this->peopleForRole($requester, $type, $role['department_id'] ?? null) as $userId) {
                $orPeople[] = [
                    'id' => $userId,
                    'role' => $type->value,
                    'department_id' => $type === OfficeLeaveApproverRole::DepartmentHead
                        ? ($role['department_id'] ?? null)
                        : null,
                ];
            }
        }

        if ($uplineSteps !== []) {
            return $uplineSteps;
        }

        $unique = [];
        $seen = [];
        foreach ($orPeople as $actor) {
            if (isset($seen[$actor['id']])) {
                continue;
            }
            $seen[$actor['id']] = true;
            $unique[] = $actor;
        }

        return $unique === [] ? [] : [$unique];
    }

    /**
     * @return list<int>
     */
    private function peopleForRole(User $requester, OfficeLeaveApproverRole $role, ?int $departmentId): array
    {
        return match ($role) {
            OfficeLeaveApproverRole::Manager => array_values(array_filter([$this->firstManagerId($requester)])),
            OfficeLeaveApproverRole::Upline => $this->uplineIds($requester),
            OfficeLeaveApproverRole::Ceo => array_values(array_filter([$this->ceoId()])),
            OfficeLeaveApproverRole::DepartmentHead => array_values(array_filter([$this->departmentHeadId($departmentId)])),
        };
    }

    /**
     * Ta sama osoba nie zatwierdza dwa razy: znika z późniejszych kroków
     * i z powtórzeń wewnątrz kroku LUB. Wnioskodawca nigdy nie jest na liście.
     *
     * @param  list<list<array{id: int, role: string, department_id: int|null}>>  $steps
     * @return list<list<array{id: int, role: string, department_id: int|null}>>
     */
    private function dedupeChain(array $steps, int $requesterId): array
    {
        $seen = [$requesterId => true];
        $chain = [];

        foreach ($steps as $step) {
            $people = [];
            foreach ($step as $actor) {
                $userId = (int) $actor['id'];
                if ($userId < 1 || isset($seen[$userId])) {
                    continue;
                }
                $seen[$userId] = true;
                $people[] = [
                    'id' => $userId,
                    'role' => (string) $actor['role'],
                    'department_id' => $actor['department_id'] ?? null,
                ];
            }
            if ($people !== []) {
                $chain[] = $people;
            }
        }

        return $chain;
    }

    /**
     * @return list<int>
     */
    private function uplineIds(User $requester): array
    {
        $ids = [];
        foreach ($this->departmentWalk($requester) as $department) {
            $headId = $department->head_user_id ? (int) $department->head_user_id : null;
            if ($headId && $headId !== (int) $requester->id && ! in_array($headId, $ids, true)) {
                $ids[] = $headId;
            }
        }

        return $ids;
    }

    private function firstManagerId(User $requester): ?int
    {
        foreach ($this->departmentWalk($requester) as $department) {
            $headId = $department->head_user_id ? (int) $department->head_user_id : null;
            if ($headId && $headId !== (int) $requester->id) {
                return $headId;
            }
        }

        return $this->ceoId() !== (int) $requester->id ? $this->ceoId() : null;
    }

    private function ceoId(): ?int
    {
        $ceoId = Organization::current()->ceo_user_id;

        return $ceoId ? (int) $ceoId : null;
    }

    private function departmentHeadId(?int $departmentId): ?int
    {
        if (! $departmentId) {
            return null;
        }

        $headId = Department::query()->whereKey($departmentId)->value('head_user_id');

        return $headId ? (int) $headId : null;
    }

    /**
     * @return list<Department>
     */
    private function departmentWalk(User $requester): array
    {
        $requester->loadMissing('departments.parent');
        $start = $requester->departments->sortBy('sort_order')->first();
        if (! $start) {
            $headed = $requester->headedDepartments()->orderBy('sort_order')->first();
            $start = $headed?->parent;
        }

        $walk = [];
        $guard = 0;
        $current = $start;
        while ($current && $guard < 20) {
            $walk[] = $current;
            $current = $current->parent_id
                ? Department::query()->find($current->parent_id)
                : null;
            $guard++;
        }

        return $walk;
    }
}
