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
     * @return array{
     *     chain: list<list<array{id: int, role: string, department_id: int|null}>>,
     *     notices: list<string>,
     *     auto_approve: bool
     * }
     */
    public function resolve(User $requester, ?OfficeLeavePolicy $policy = null): array
    {
        if ($this->isCeo($requester)) {
            return [
                'chain' => [],
                'notices' => ['Wniosek CEO zatwierdza się automatycznie.'],
                'auto_approve' => true,
            ];
        }

        $policy ??= OfficeLeavePolicy::current();
        $steps = [];
        $notices = [];

        foreach ($policy->steps() as $step) {
            $expanded = $this->expandStep($requester, $step['roles'], $notices);
            foreach ($expanded as $people) {
                $steps[] = $people;
            }
        }

        $chain = $this->dedupeChain($steps, (int) $requester->id);

        if ($chain === []) {
            throw ValidationException::withMessages([
                'starts_on' => 'Nie da się wskazać osoby zatwierdzającej. Ustaw CEO albo kierownika działu w konfiguracji systemu.',
            ]);
        }

        return [
            'chain' => $chain,
            'notices' => array_values(array_unique($notices)),
            'auto_approve' => false,
        ];
    }

    /**
     * Kroki zatwierdzania: każdy krok to lista osób połączonych przez LUB.
     * Kolejne kroki muszą przejść po kolei (I).
     *
     * @return list<list<array{id: int, role: string, department_id: int|null}>>
     */
    public function chainFor(User $requester, ?OfficeLeavePolicy $policy = null): array
    {
        $resolved = $this->resolve($requester, $policy);

        return $resolved['chain'];
    }

    /**
     * @param  list<array{type: string, department_id: int|null}>  $roles
     * @param  list<string>  $notices
     * @return list<list<array{id: int, role: string, department_id: int|null}>>
     */
    private function expandStep(User $requester, array $roles, array &$notices): array
    {
        $orPeople = [];
        foreach ($roles as $role) {
            $type = OfficeLeaveApproverRole::tryFrom($role['type']);
            if ($type === OfficeLeaveApproverRole::Upline) {
                $type = OfficeLeaveApproverRole::Manager;
            }
            if ($type === null) {
                continue;
            }

            foreach ($this->peopleForRole($requester, $type, $role['department_id'] ?? null, $notices) as $actor) {
                $orPeople[] = $actor;
            }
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
     * @param  list<string>  $notices
     * @return list<array{id: int, role: string, department_id: int|null}>
     */
    private function peopleForRole(User $requester, OfficeLeaveApproverRole $role, ?int $departmentId, array &$notices): array
    {
        $actor = match ($role) {
            OfficeLeaveApproverRole::Manager, OfficeLeaveApproverRole::Upline => $this->resolveManager($requester, $notices),
            OfficeLeaveApproverRole::Ceo => $this->ceoActor($notices),
            OfficeLeaveApproverRole::DepartmentHead => $this->resolveDepartmentHead($requester, $departmentId, $notices),
        };

        return $actor ? [$actor] : [];
    }

    /**
     * @param  list<string>  $notices
     * @return array{id: int, role: string, department_id: int|null}|null
     */
    private function resolveManager(User $requester, array &$notices): ?array
    {
        $requesterId = (int) $requester->id;
        $memberDepartments = $requester->departments()->orderBy('sort_order')->orderBy('name')->get();

        if ($memberDepartments->isEmpty()) {
            $headed = $requester->headedDepartments()->with('parent')->orderBy('sort_order')->get();
            foreach ($headed as $department) {
                if (! $department->parent) {
                    continue;
                }
                $found = $this->firstHeadInWalk($department->parent, $requesterId);
                if ($found) {
                    $notices[] = 'Składasz wniosek jako kierownik działu '.$department->name.'. Wniosek trafia do kierownika działu nadrzędnego.';

                    return $this->actor($found, OfficeLeaveApproverRole::Manager);
                }
            }

            if ($headed->isNotEmpty()) {
                return $this->ceoActor(
                    $notices,
                    'Składasz wniosek jako kierownik działu bez nadrzędnego kierownika. Wniosek eskalowano do CEO.'
                );
            }

            return $this->ceoActor(
                $notices,
                'Pracownik nie ma przypisanego działu. Wniosek trafia do CEO.'
            );
        }

        $emptyNames = [];
        foreach ($memberDepartments as $department) {
            $found = $this->firstHeadInWalk($department, $requesterId, $skippedSelf);
            if ($found) {
                if ($skippedSelf) {
                    $notices[] = 'Składasz wniosek jako kierownik działu '.$department->name.'. Wniosek trafia do kierownika działu nadrzędnego.';
                }
                if ($emptyNames !== []) {
                    $notices[] = 'W dziale '.implode(', ', $emptyNames).' nie ma kierownika. Wniosek trafia do kierownika działu '.$department->name.'.';
                }

                return $this->actor($found, OfficeLeaveApproverRole::Manager);
            }
            $emptyNames[] = $department->name;
        }

        return $this->ceoActor(
            $notices,
            'W pionie działu nie ma kierownika. Ustaw kierownika. Wniosek trafia do CEO.'
        );
    }

    /**
     * @param  list<string>  $notices
     * @return array{id: int, role: string, department_id: int|null}|null
     */
    private function resolveDepartmentHead(User $requester, ?int $departmentId, array &$notices): ?array
    {
        if (! $departmentId) {
            $notices[] = 'W polityce nie wskazano działu dla roli kierownika. Ustaw dział w konfiguracji systemu.';

            return $this->ceoActor($notices, 'Wniosek eskalowano do CEO.');
        }

        $department = Department::query()->find($departmentId);
        if (! $department) {
            $notices[] = 'Wybrany dział już nie istnieje. Ustaw dział w konfiguracji systemu.';

            return $this->ceoActor($notices, 'Wniosek eskalowano do CEO.');
        }

        $headId = $department->head_user_id ? (int) $department->head_user_id : null;
        if (! $headId) {
            return $this->ceoActor(
                $notices,
                'Dział '.$department->name.' nie ma kierownika. Ustaw kierownika. Wniosek eskalowano do CEO.',
                $department->id
            );
        }

        if ($headId === (int) $requester->id) {
            return $this->ceoActor(
                $notices,
                'Jesteś kierownikiem działu '.$department->name.'. Wniosek eskalowano do CEO.',
                $department->id
            );
        }

        return $this->actor($headId, OfficeLeaveApproverRole::DepartmentHead, $department->id);
    }

    private function firstHeadInWalk(Department $start, int $requesterId, ?bool &$skippedSelf = null): ?int
    {
        $skippedSelf = false;
        foreach ($this->walkFrom($start) as $department) {
            $headId = $department->head_user_id ? (int) $department->head_user_id : null;
            if (! $headId) {
                continue;
            }
            if ($headId === $requesterId) {
                $skippedSelf = true;

                continue;
            }

            return $headId;
        }

        return null;
    }

    /**
     * @return list<Department>
     */
    private function walkFrom(Department $start): array
    {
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
     * @param  list<string>  $notices
     * @return array{id: int, role: string, department_id: int|null}|null
     */
    private function ceoActor(array &$notices, ?string $notice = null, ?int $departmentId = null): ?array
    {
        $ceoId = $this->ceoId();
        if (! $ceoId) {
            $notices[] = ($notice ? $notice.' ' : '').'Brak ustawionego CEO. Ustaw CEO w konfiguracji systemu.';

            return null;
        }

        if ($notice) {
            $notices[] = $notice;
        }

        return $this->actor($ceoId, OfficeLeaveApproverRole::Ceo, $departmentId);
    }

    /**
     * @return array{id: int, role: string, department_id: int|null}
     */
    private function actor(int $userId, OfficeLeaveApproverRole $role, ?int $departmentId = null): array
    {
        return [
            'id' => $userId,
            'role' => $role->value,
            'department_id' => $departmentId,
        ];
    }

    private function isCeo(User $requester): bool
    {
        return $this->ceoId() === (int) $requester->id;
    }

    private function ceoId(): ?int
    {
        $ceoId = Organization::current()->ceo_user_id;

        return $ceoId ? (int) $ceoId : null;
    }
}
