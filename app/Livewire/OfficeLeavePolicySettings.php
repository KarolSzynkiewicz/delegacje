<?php

namespace App\Livewire;

use App\Enums\OfficeLeaveApprovalMode;
use App\Enums\OfficeLeaveApproverRole;
use App\Models\Department;
use App\Models\OfficeLeavePolicy;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class OfficeLeavePolicySettings extends Component
{
    /** @var list<array{roles: list<array{type: string, department_id: int|string|null}>}> */
    public array $steps = [];

    public string $policyFlash = '';

    public ?string $openMenu = null;

    public bool $showDocs = false;

    public function mount(): void
    {
        abort_unless($this->canManage(), 403);

        $this->steps = OfficeLeavePolicy::current()->steps();
    }

    public function addStep(): void
    {
        abort_unless($this->canManage(), 403);

        $this->steps[] = [
            'roles' => [['type' => OfficeLeaveApproverRole::Ceo->value, 'department_id' => null]],
        ];
        $this->policyFlash = '';
        $this->openMenu = null;
    }

    public function removeStep(int $stepIndex): void
    {
        abort_unless($this->canManage(), 403);

        if (count($this->steps) <= 1 || ! isset($this->steps[$stepIndex])) {
            return;
        }

        unset($this->steps[$stepIndex]);
        $this->steps = array_values($this->steps);
        $this->policyFlash = '';
        $this->openMenu = null;
    }

    public function addAlternative(int $stepIndex): void
    {
        abort_unless($this->canManage(), 403);

        if (! isset($this->steps[$stepIndex])) {
            return;
        }

        $used = collect($this->steps[$stepIndex]['roles'])->pluck('type');
        $this->steps[$stepIndex]['roles'][] = [
            'type' => $used->contains(OfficeLeaveApproverRole::Ceo->value)
                ? OfficeLeaveApproverRole::Manager->value
                : OfficeLeaveApproverRole::Ceo->value,
            'department_id' => null,
        ];
        $this->policyFlash = '';
        $this->openMenu = null;
    }

    public function removeAlternative(int $stepIndex, int $roleIndex): void
    {
        abort_unless($this->canManage(), 403);

        if (! isset($this->steps[$stepIndex]['roles'][$roleIndex]) || count($this->steps[$stepIndex]['roles']) <= 1) {
            return;
        }

        unset($this->steps[$stepIndex]['roles'][$roleIndex]);
        $this->steps[$stepIndex]['roles'] = array_values($this->steps[$stepIndex]['roles']);
        $this->policyFlash = '';
        $this->openMenu = null;
    }

    public function toggleMenu(int $stepIndex, int $roleIndex): void
    {
        abort_unless($this->canManage(), 403);

        $key = $stepIndex.'-'.$roleIndex;
        $this->openMenu = $this->openMenu === $key ? null : $key;
    }

    public function closeMenu(): void
    {
        $this->openMenu = null;
    }

    public function chooseRole(int $stepIndex, int $roleIndex, string $type): void
    {
        abort_unless($this->canManage(), 403);

        if (! isset($this->steps[$stepIndex]['roles'][$roleIndex]) || OfficeLeaveApproverRole::tryFrom($type) === null) {
            return;
        }

        $this->steps[$stepIndex]['roles'][$roleIndex]['type'] = $type;
        if ($type !== OfficeLeaveApproverRole::DepartmentHead->value) {
            $this->steps[$stepIndex]['roles'][$roleIndex]['department_id'] = null;
        }
        $this->openMenu = null;
        $this->policyFlash = '';
        $this->resetErrorBag("steps.{$stepIndex}.roles.{$roleIndex}.department_id");
    }

    public function savePolicy(): void
    {
        abort_unless($this->canManage(), 403);

        $policy = OfficeLeavePolicy::current();
        $steps = $policy->normalizeSteps($this->steps);

        $departments = Department::query()->get(['id', 'name', 'head_user_id'])->keyBy('id');
        $ceoId = \App\Models\Organization::current()->ceo_user_id;
        $usesCeo = false;

        foreach ($steps as $stepIndex => $step) {
            $types = collect($step['roles'])->pluck('type');
            if ($types->contains(OfficeLeaveApproverRole::Upline->value) && count($step['roles']) > 1) {
                $this->addError(
                    'steps',
                    'Rola „Kierownicy w górę hierarchii” musi być jedyną rolą w kroku. Nie łącz jej przez LUB.'
                );

                return;
            }

            foreach ($step['roles'] as $roleIndex => $role) {
                if ($role['type'] === OfficeLeaveApproverRole::Ceo->value) {
                    $usesCeo = true;
                }

                if ($role['type'] !== OfficeLeaveApproverRole::DepartmentHead->value) {
                    continue;
                }

                if (! $role['department_id']) {
                    $this->addError(
                        "steps.{$stepIndex}.roles.{$roleIndex}.department_id",
                        'Wybierz dział, którego kierownik zatwierdza urlopy.'
                    );

                    return;
                }

                $department = $departments->get((int) $role['department_id']);
                if (! $department || ! $department->head_user_id) {
                    $this->addError(
                        "steps.{$stepIndex}.roles.{$roleIndex}.department_id",
                        'Dział '.($department->name ?? '').' nie ma kierownika. Ustaw kierownika w konfiguratorze działów.'
                    );

                    return;
                }
            }
        }

        if ($usesCeo && ! $ceoId) {
            $this->addError('steps', 'Polityka wskazuje CEO, ale CEO nie jest ustawiony. Ustaw CEO w konfiguratorze działów.');

            return;
        }

        $policy->update([
            'approval_steps' => $steps,
            'approval_mode' => $this->legacyMode($steps),
            'department_id' => $this->legacyDepartmentId($steps),
        ]);

        $this->steps = $steps;
        $this->policyFlash = 'Zapisano politykę zatwierdzania urlopów.';
    }

    public function toggleDocs(): void
    {
        abort_unless($this->canManage(), 403);

        $this->showDocs = ! $this->showDocs;
    }

    public function render()
    {
        $departments = Department::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'head_user_id']);
        $ceoId = \App\Models\Organization::current()->ceo_user_id;

        return view('livewire.office-leave-policy-settings', [
            'roleGroups' => OfficeLeaveApproverRole::grouped(),
            'departments' => $departments,
            'preview' => $this->preview($departments),
            'orgWarnings' => array_values(array_filter([
                ! $ceoId ? 'Nie ustawiono CEO. Wnioski bez kierownika nie będą miały dokąd eskalować.' : null,
            ])),
        ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Department>  $departments
     * @return array{steps: list<array{title: string, people: list<string>, note: ?string}>, summary: string}
     */
    private function preview($departments): array
    {
        $names = $departments->pluck('name', 'id');
        $steps = [];
        $cards = 0;
        $unknownCards = false;

        foreach ($this->steps as $index => $step) {
            $roles = $step['roles'] ?? [];
            $people = [];
            $soleUpline = count($roles) === 1 && ($roles[0]['type'] ?? '') === OfficeLeaveApproverRole::Upline->value;

            foreach ($roles as $role) {
                $type = OfficeLeaveApproverRole::tryFrom((string) ($role['type'] ?? ''));
                if ($type === null) {
                    continue;
                }
                $label = $type->label();
                if ($type === OfficeLeaveApproverRole::DepartmentHead) {
                    $departmentId = (int) ($role['department_id'] ?? 0);
                    $department = $departments->firstWhere('id', $departmentId);
                    $label .= $departmentId && $names->has($departmentId)
                        ? ' · '.$names[$departmentId]
                        : ' · wybierz dział';
                    if ($department && ! $department->head_user_id) {
                        $label .= ' · brak kierownika';
                    }
                }
                $people[] = $label;
            }

            if ($soleUpline) {
                $unknownCards = true;
                $title = 'Krok '.($index + 1).' · karty kierowników w górę hierarchii';
                $note = $index === 0
                    ? 'I: każdy kolejny kierownik rusza po poprzednim'
                    : 'I: rusza dopiero po kroku '.$index;
            } elseif (count($people) > 1) {
                $cards += count($people);
                $title = 'Krok '.($index + 1).' · wysyła '.count($people).' '.$this->cardWord(count($people)).' naraz';
                $note = 'LUB: wystarczy 1 akceptacja, pozostałe karty się zamykają';
            } else {
                $cards += count($people);
                $title = 'Krok '.($index + 1).' · wysyła '.count($people).' '.$this->cardWord(count($people));
                $note = $index === 0 ? null : 'I: rusza dopiero po kroku '.$index;
            }

            $steps[] = [
                'title' => $title,
                'people' => $people,
                'note' => $note,
            ];
        }

        $acceptances = count($steps);
        $summary = $unknownCards
            ? 'Liczba kart zależy od hierarchii · urlop zatwierdzony po '.$acceptances.' '.$this->acceptanceWord($acceptances)
            : 'Razem '.$cards.' '.$this->cardWord($cards).' · urlop zatwierdzony po '.$acceptances.' '.$this->acceptanceWord($acceptances);

        return [
            'steps' => $steps,
            'summary' => $summary,
        ];
    }

    private function cardWord(int $count): string
    {
        return match (true) {
            $count === 1 => 'kartę',
            $count >= 2 && $count <= 4 => 'karty',
            default => 'kart',
        };
    }

    private function acceptanceWord(int $count): string
    {
        return match (true) {
            $count === 1 => 'akceptacji',
            default => 'akceptacjach',
        };
    }

    /**
     * @param  list<array{roles: list<array{type: string, department_id: int|null}>}>  $steps
     */
    private function legacyMode(array $steps): string
    {
        if (count($steps) === 1 && count($steps[0]['roles']) === 1) {
            return match ($steps[0]['roles'][0]['type']) {
                OfficeLeaveApproverRole::Ceo->value => OfficeLeaveApprovalMode::Ceo->value,
                OfficeLeaveApproverRole::DepartmentHead->value => OfficeLeaveApprovalMode::DepartmentHead->value,
                OfficeLeaveApproverRole::Upline->value => OfficeLeaveApprovalMode::Sequential->value,
                default => OfficeLeaveApprovalMode::Manager->value,
            };
        }

        return OfficeLeaveApprovalMode::Sequential->value;
    }

    /**
     * @param  list<array{roles: list<array{type: string, department_id: int|null}>}>  $steps
     */
    private function legacyDepartmentId(array $steps): ?int
    {
        foreach ($steps as $step) {
            foreach ($step['roles'] as $role) {
                if ($role['type'] === OfficeLeaveApproverRole::DepartmentHead->value && $role['department_id']) {
                    return (int) $role['department_id'];
                }
            }
        }

        return null;
    }

    private function canManage(): bool
    {
        $user = Auth::user();

        return $user && (
            $user->isAdmin()
            || $user->hasPermission('office-leave.update')
            || $user->hasPermission('office-leave.create')
            || $user->hasPermission('office-profiles.update')
            || $user->hasPermission('system-actions.view')
        );
    }
}
