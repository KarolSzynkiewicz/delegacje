<?php

namespace App\Livewire;

use App\Models\Department;
use App\Support\CostMpkRules;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class DepartmentCostRules extends Component
{
    public ?string $selectedCategory = null;

    public function mount(): void
    {
        $this->authorizeView();
    }

    public function hydrate(): void
    {
        $this->authorizeView();
    }

    public function selectCategory(?string $category): void
    {
        if ($category === null || $category === '') {
            $this->selectedCategory = null;

            return;
        }

        abort_unless(CostMpkRules::isAssignable($category), 422);
        $this->selectedCategory = $this->selectedCategory === $category ? null : $category;
    }

    public function assign(string $category, string $target): void
    {
        $this->authorizeUpdate();
        CostMpkRules::assign($category, $target);
        $this->selectedCategory = null;
    }

    public function assignSelected(string $target): void
    {
        abort_unless($this->selectedCategory !== null, 422);
        $this->assign($this->selectedCategory, $target);
    }

    public function render(): View
    {
        $departments = Department::query()->orderBy('sort_order')->orderBy('name')->get();
        $assignments = CostMpkRules::assignments();
        $groups = [];

        foreach (CostMpkRules::systemKinds() as $kind) {
            $groups[$kind['group']]['key'] = $kind['group'];
            $groups[$kind['group']]['label'] = $kind['group'];
            $groups[$kind['group']]['tiles'][] = [
                'code' => $kind['code'],
                'label' => $kind['label'],
                'group' => $kind['group'],
                'target' => $assignments[$kind['code']]['target'] ?? CostMpkRules::BASKET,
            ];
        }

        $groups = array_values($groups);

        $basket = [];
        $company = [];
        $byDepartment = [];
        foreach ($groups as $group) {
            foreach ($group['tiles'] as $tile) {
                if ($tile['target'] === CostMpkRules::COMPANY) {
                    $company[] = $tile;
                } elseif (str_starts_with($tile['target'], 'dept:')) {
                    $byDepartment[(int) substr($tile['target'], 5)][] = $tile;
                } else {
                    $basket[] = $tile;
                }
            }
        }

        return view('livewire.department-cost-rules', [
            'groups' => $groups,
            'basket' => $basket,
            'company' => $company,
            'byDepartment' => $byDepartment,
            'departmentRows' => CostMpkRules::departmentRows($departments),
            'canUpdate' => (bool) auth()->user()?->hasPermission('organization.update'),
            'assignedCount' => count($assignments),
            'assignableCount' => count(CostMpkRules::assignableLeaves()),
        ]);
    }

    private function authorizeView(): void
    {
        abort_unless(auth()->user()?->hasPermission('organization.view'), 403);
    }

    private function authorizeUpdate(): void
    {
        abort_unless(auth()->user()?->hasPermission('organization.update'), 403);
    }
}
