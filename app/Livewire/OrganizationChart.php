<?php

namespace App\Livewire;

use App\Models\Department;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationRoster;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class OrganizationChart extends Component
{
    public string $newName = '';

    public string $newParentId = '';

    /** ceo | add | dept:{id} | member:{dept}:{user} | suggest:{slug} */
    public string $selected = 'ceo';

    public function mount(): void
    {
        $this->authorizeView();
    }

    public function hydrate(): void
    {
        $this->authorizeView();
    }

    public function select(string $key): void
    {
        $this->selected = $key;
    }

    public function startAdd(string $parentId = ''): void
    {
        $this->authorizeUpdate();
        $this->newParentId = $parentId;
        $this->newName = '';
        $this->selected = 'add';
    }

    public function setCeo(?string $userId): void
    {
        $this->authorizeUpdate();

        $organization = Organization::current();
        $organization->ceo_user_id = $this->userId($userId);
        $organization->save();
    }

    public function approve(string $slug): void
    {
        $this->authorizeUpdate();

        $preset = collect(Department::PRESETS)->firstWhere('slug', $slug);
        abort_unless(is_array($preset), 404);

        if (Department::query()->where('slug', $slug)->exists()) {
            return;
        }

        $department = Department::query()->create([
            'name' => $preset['name'],
            'slug' => $slug,
            'sort_order' => $this->nextSort(),
        ]);
        $this->selected = 'dept:'.$department->id;
    }

    public function addDepartment(): void
    {
        $this->authorizeUpdate();

        $name = trim($this->newName);
        if ($name === '' || mb_strlen($name) > 120) {
            $this->addError('newName', 'Podaj nazwę działu (do 120 znaków).');

            return;
        }

        $parentId = $this->newParentId === '' ? null : (int) $this->newParentId;
        if ($parentId && ! Department::query()->whereKey($parentId)->exists()) {
            $this->addError('newParentId', 'Wybierz istniejący poziom.');

            return;
        }

        $department = Department::query()->create([
            'name' => $name,
            'parent_id' => $parentId,
            'sort_order' => $this->nextSort(),
        ]);

        $this->newName = '';
        $this->newParentId = '';
        $this->selected = 'dept:'.$department->id;
    }

    public function rename(int $departmentId, string $name): void
    {
        $this->authorizeUpdate();

        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            $this->addError('name', 'Podaj nazwę działu (do 120 znaków).');

            return;
        }

        Department::query()->whereKey($departmentId)->update(['name' => $name]);
    }

    public function setParent(int $departmentId, ?string $parentId): void
    {
        $this->authorizeUpdate();

        $department = Department::query()->findOrFail($departmentId);
        $parent = $parentId !== null && $parentId !== '' ? (int) $parentId : null;

        if ($parent) {
            $all = Department::query()->get();
            $blocked = array_merge(
                [$department->id],
                app(OrganizationRoster::class)->descendantIds($department->id, $all)
            );
            if (! $all->contains('id', $parent) || in_array($parent, $blocked, true)) {
                $this->addError('parent', 'Dział nie może wisieć pod sobą ani pod swoim poddziałem.');

                return;
            }
        }

        $department->parent_id = $parent;
        $department->save();
    }

    public function setHead(int $departmentId, ?string $userId): void
    {
        $this->authorizeUpdate();

        $department = Department::query()->findOrFail($departmentId);
        $headId = $this->userId($userId);
        $department->head_user_id = $headId;
        $department->save();

        if ($headId) {
            $department->members()->detach($headId);
            User::query()->find($headId)?->departments()->detach();
        }
    }

    public function toggleMember(int $departmentId, int $userId): void
    {
        $this->authorizeUpdate();

        $department = Department::query()->findOrFail($departmentId);
        $this->userId((string) $userId);

        if ($department->head_user_id === $userId) {
            return;
        }

        if ($department->members()->where('users.id', $userId)->exists()) {
            $department->members()->detach($userId);
            if ($this->selected === 'member:'.$departmentId.':'.$userId) {
                $this->selected = 'dept:'.$departmentId;
            }

            return;
        }

        if ($this->userIsPlaced($userId)) {
            $this->addError('member', 'Ta osoba ma już dział. Najpierw usuń ją z obecnego miejsca.');

            return;
        }

        $department->members()->attach($userId);
    }

    public function delete(int $departmentId): void
    {
        $this->authorizeUpdate();

        $department = Department::query()->findOrFail($departmentId);

        DB::transaction(function () use ($department) {
            Department::query()
                ->where('parent_id', $department->id)
                ->update(['parent_id' => $department->parent_id]);
            $department->delete();
        });

        if ($this->selected === 'dept:'.$departmentId || str_starts_with($this->selected, 'member:'.$departmentId.':')) {
            $this->selected = 'ceo';
        }
    }

    public function render(): View
    {
        $roster = app(OrganizationRoster::class);
        $organization = Organization::current()->load('ceo');
        $departments = Department::query()
            ->with(['head', 'members'])
            ->get();

        $nodes = $roster->tree($departments);
        $unassigned = $this->unassignedOfficeUsers($departments, $organization->ceo_user_id);
        $available = $this->usersWithoutDepartment($departments, $organization->ceo_user_id);

        return view('livewire.organization-chart', [
            'ceo' => $organization->ceo,
            'nodes' => $nodes,
            'suggestions' => $roster->suggestions($departments),
            'departments' => $departments->sortBy('name')->values(),
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'email', 'image_path']),
            'unassigned' => $unassigned,
            'available' => $available,
            'canUpdate' => (bool) auth()->user()?->hasPermission('organization.update'),
            'hasDepartments' => $departments->isNotEmpty(),
            'selection' => $this->selection($nodes, $departments, $organization->ceo),
        ]);
    }

    /**
     * @param  list<array{department: Department, depth: int, parents: \Illuminate\Support\Collection<int, Department>, children: list<mixed>}>  $nodes
     * @param  \Illuminate\Support\Collection<int, Department>  $departments
     * @return array{kind: string, department: ?Department, member: ?User, parents: \Illuminate\Support\Collection<int, Department>, suggestion: ?array{slug: string, name: string}, supervisor: ?User}
     */
    private function selection(array $nodes, \Illuminate\Support\Collection $departments, ?User $ceo): array
    {
        $empty = [
            'kind' => 'ceo',
            'department' => null,
            'member' => null,
            'parents' => collect(),
            'suggestion' => null,
            'supervisor' => null,
        ];

        if ($this->selected === 'add') {
            return array_merge($empty, ['kind' => 'add']);
        }

        if (str_starts_with($this->selected, 'suggest:')) {
            $slug = substr($this->selected, 8);
            $preset = collect(Department::PRESETS)->firstWhere('slug', $slug);

            return is_array($preset)
                ? array_merge($empty, ['kind' => 'suggest', 'suggestion' => $preset])
                : $empty;
        }

        if (str_starts_with($this->selected, 'dept:')) {
            $node = $this->findNode($nodes, (int) substr($this->selected, 5));

            return $node
                ? $this->departmentSelection($node, $departments, $ceo)
                : $empty;
        }

        if (str_starts_with($this->selected, 'member:')) {
            [, $departmentId, $userId] = array_pad(explode(':', $this->selected), 3, null);
            $node = $this->findNode($nodes, (int) $departmentId);
            $member = $node
                ? $node['department']->members->firstWhere('id', (int) $userId)
                : null;
            if (! $node || ! $member) {
                return $empty;
            }

            $payload = $this->departmentSelection($node, $departments, $ceo);
            $payload['kind'] = 'member';
            $payload['member'] = $member;
            $payload['supervisor'] = $node['department']->head ?? $payload['supervisor'];

            return $payload;
        }

        return $empty;
    }

    /**
     * @param  array{department: Department, parents: \Illuminate\Support\Collection<int, Department>}  $node
     * @param  \Illuminate\Support\Collection<int, Department>  $departments
     * @return array{kind: string, department: Department, member: null, parents: \Illuminate\Support\Collection<int, Department>, suggestion: null, supervisor: ?User}
     */
    private function departmentSelection(array $node, \Illuminate\Support\Collection $departments, ?User $ceo): array
    {
        $department = $node['department'];
        $supervisor = $ceo;
        if ($department->parent_id) {
            $parent = $departments->firstWhere('id', $department->parent_id);
            $supervisor = $parent?->head ?? $ceo;
        }

        return [
            'kind' => 'dept',
            'department' => $department,
            'member' => null,
            'parents' => $node['parents'],
            'suggestion' => null,
            'supervisor' => $supervisor,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Department>  $departments
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function unassignedOfficeUsers(\Illuminate\Support\Collection $departments, mixed $ceoId): \Illuminate\Support\Collection
    {
        $placed = $departments
            ->pluck('head_user_id')
            ->merge($departments->flatMap(fn (Department $department) => $department->members->pluck('id')))
            ->push($ceoId)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        return User::query()
            ->whereHas('officeProfile', fn ($query) => $query->active())
            ->when($placed !== [], fn ($query) => $query->whereNotIn('id', $placed))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'image_path']);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Department>  $departments
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function usersWithoutDepartment(\Illuminate\Support\Collection $departments, mixed $ceoId): \Illuminate\Support\Collection
    {
        $placed = $this->placedUserIds($departments, $ceoId);

        return User::query()
            ->when($placed !== [], fn ($query) => $query->whereNotIn('id', $placed))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'image_path']);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Department>  $departments
     * @return list<int>
     */
    private function placedUserIds(\Illuminate\Support\Collection $departments, mixed $ceoId): array
    {
        return $departments
            ->pluck('head_user_id')
            ->merge($departments->flatMap(fn (Department $department) => $department->members->pluck('id')))
            ->push($ceoId)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function userIsPlaced(int $userId): bool
    {
        $ceoId = Organization::current()->ceo_user_id;
        if ($ceoId && (int) $ceoId === $userId) {
            return true;
        }

        if (Department::query()->where('head_user_id', $userId)->exists()) {
            return true;
        }

        return User::query()->find($userId)?->departments()->exists() ?? false;
    }

    /**
     * @param  list<array{department: Department, children: list<mixed>}>  $nodes
     * @return array{department: Department, parents: \Illuminate\Support\Collection<int, Department>, children: list<mixed>}|null
     */
    private function findNode(array $nodes, int $id): ?array
    {
        foreach ($nodes as $node) {
            if ($node['department']->id === $id) {
                return $node;
            }
            $found = $this->findNode($node['children'], $id);
            if ($found) {
                return $found;
            }
        }

        return null;
    }

    public function countLabel(int $count, string $one, string $few, string $many): string
    {
        $mod10 = $count % 10;
        $mod100 = $count % 100;
        $word = $many;
        if ($mod10 === 1 && $mod100 !== 11) {
            $word = $one;
        } elseif ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
            $word = $few;
        }

        return $count.' '.$word;
    }

    private function authorizeView(): void
    {
        abort_unless(auth()->user()?->hasPermission('organization.view'), 403);
    }

    private function authorizeUpdate(): void
    {
        abort_unless(auth()->user()?->hasPermission('organization.update'), 403);
    }

    private function userId(?string $userId): ?int
    {
        if ($userId === null || $userId === '') {
            return null;
        }

        return User::query()->findOrFail((int) $userId)->id;
    }

    private function nextSort(): int
    {
        return ((int) Department::query()->max('sort_order')) + 1;
    }
}
