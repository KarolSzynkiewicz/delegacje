<?php

namespace App\Models;

use App\Enums\OfficeLeaveApproverRole;
use App\Enums\OfficeLeaveRequestStatus;
use App\Enums\OfficeLeaveType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfficeLeaveRequest extends Model
{
    protected $fillable = [
        'office_profile_id',
        'user_id',
        'type',
        'starts_on',
        'ends_on',
        'days_count',
        'status',
        'approval_step',
        'approver_chain',
        'current_approver_id',
        'current_approval_id',
        'notes',
        'decision_note',
        'decided_at',
        'decided_by',
        'imported',
    ];

    protected $casts = [
        'type' => OfficeLeaveType::class,
        'starts_on' => 'date',
        'ends_on' => 'date',
        'days_count' => 'integer',
        'status' => OfficeLeaveRequestStatus::class,
        'approval_step' => 'integer',
        'approver_chain' => 'array',
        'decided_at' => 'datetime',
        'imported' => 'boolean',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(OfficeProfile::class, 'office_profile_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currentApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_approver_id');
    }

    /**
     * @return list<list<int>>
     */
    public function approvalSteps(): array
    {
        return array_map(
            fn (array $step) => array_map(fn (array $actor) => $actor['id'], $step),
            $this->approvalActors()
        );
    }

    /**
     * @return list<list<array{id: int, role: ?string, department_id: int|null}>>
     */
    public function approvalActors(): array
    {
        $chain = $this->approver_chain ?? [];
        if ($chain === []) {
            return [];
        }

        if ($this->chainHasRoles($chain)) {
            return array_values(array_map(function ($step) {
                return array_values(array_map(fn ($actor) => [
                    'id' => (int) $actor['id'],
                    'role' => isset($actor['role']) ? (string) $actor['role'] : null,
                    'department_id' => isset($actor['department_id']) && $actor['department_id'] !== null
                        ? (int) $actor['department_id']
                        : null,
                ], $step));
            }, $chain));
        }

        $steps = isset($chain[0]) && is_array($chain[0])
            ? array_values(array_map(
                fn ($step) => array_values(array_map('intval', $step)),
                $chain
            ))
            : array_map(fn ($id) => [(int) $id], $chain);

        return $this->actorsFromLegacySteps($steps);
    }

    /**
     * @param  list<mixed>  $chain
     */
    private function chainHasRoles(array $chain): bool
    {
        $first = $chain[0][0] ?? null;

        return is_array($first) && isset($first['id']);
    }

    /**
     * @param  list<list<int>>  $steps
     * @return list<list<array{id: int, role: ?string, department_id: int|null}>>
     */
    private function actorsFromLegacySteps(array $steps): array
    {
        $resolved = [];
        $this->loadMissing('user');
        if ($this->user) {
            try {
                $resolved = app(\App\Services\OfficeLeaveApproverResolver::class)->chainFor($this->user);
            } catch (\Illuminate\Validation\ValidationException) {
                $resolved = [];
            }
        }

        $resolvedIds = array_map(
            fn (array $step) => array_map(fn (array $actor) => $actor['id'], $step),
            $resolved
        );

        if ($resolvedIds === $steps) {
            return $resolved;
        }

        return array_map(function (array $step) {
            return array_map(fn (int $id) => [
                'id' => $id,
                'role' => $this->inferRoleFor($id),
                'department_id' => null,
            ], $step);
        }, $steps);
    }

    private function inferRoleFor(int $userId): ?string
    {
        if ((int) Organization::current()->ceo_user_id === $userId) {
            return OfficeLeaveApproverRole::Ceo->value;
        }

        $this->loadMissing('user.departments');
        $department = $this->user?->departments->sortBy('sort_order')->first();
        if ($department && (int) $department->head_user_id === $userId) {
            return OfficeLeaveApproverRole::Manager->value;
        }

        if (Department::query()->where('head_user_id', $userId)->exists()) {
            return OfficeLeaveApproverRole::DepartmentHead->value;
        }

        return null;
    }

    /**
     * @return list<int>
     */
    public function currentStepApproverIds(): array
    {
        return $this->approvalSteps()[$this->approval_step] ?? [];
    }

    /**
     * @return list<string>
     */
    public function routingNotices(): array
    {
        $this->loadMissing('events');

        return $this->events
            ->pluck('note')
            ->filter(fn ($note) => is_string($note) && str_starts_with($note, 'Ścieżka: '))
            ->map(fn (string $note) => substr($note, strlen('Ścieżka: ')))
            ->values()
            ->all();
    }

    public function currentApproverNames(): string
    {
        $ids = $this->currentStepApproverIds();
        if ($ids === []) {
            return $this->currentApprover?->name ?? '—';
        }

        $names = User::query()->whereIn('id', $ids)->orderBy('name')->pluck('name')->all();

        return $names === [] ? '—' : implode(' lub ', $names);
    }

    public function currentApproval(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class, 'current_approval_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function days(): HasMany
    {
        return $this->hasMany(OfficeLeaveRequestDay::class)->orderBy('work_date');
    }

    public function occupancies(): HasMany
    {
        return $this->hasMany(OfficeLeaveOccupancy::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OfficeLeaveRequestEvent::class)->orderBy('id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(ApprovalRequest::class, 'office_leave_request_id')->orderBy('id');
    }

    public function isPending(): bool
    {
        return $this->status === OfficeLeaveRequestStatus::Pending;
    }

    public function isOwner(?User $user): bool
    {
        return $user !== null && (int) $user->id === (int) $this->user_id;
    }

    public function rangeLabel(): string
    {
        $start = $this->starts_on?->format('d.m.Y') ?? '—';
        $end = $this->ends_on?->format('d.m.Y') ?? '—';

        return $this->starts_on?->equalTo($this->ends_on) ? $start : $start.' – '.$end;
    }

    public function cardRangeLabel(): string
    {
        if (! $this->starts_on || ! $this->ends_on) {
            return '—';
        }

        if ($this->starts_on->equalTo($this->ends_on)) {
            return $this->starts_on->format('d.m.Y');
        }

        if ($this->starts_on->year === $this->ends_on->year) {
            return $this->starts_on->format('d.m').' – '.$this->ends_on->format('d.m.Y');
        }

        return $this->rangeLabel();
    }

    public function daysLabel(): string
    {
        $count = (int) $this->days_count;

        return $count.' '.match (true) {
            $count === 1 => 'dzień',
            $count >= 2 && $count <= 4 => 'dni',
            default => 'dni',
        };
    }

    public function cardTitle(): string
    {
        $type = $this->type?->label() ?? 'Urlop';
        $name = $this->user?->name ?? 'pracownik';

        return 'Urlop '.mb_strtolower($type).' · '.$name;
    }

    public function requesterInitials(): string
    {
        $name = trim((string) ($this->user?->name ?? ''));
        if ($name === '') {
            return '?';
        }

        if (preg_match('/(\d+)$/u', $name, $match) === 1) {
            return mb_strtoupper(mb_substr($name, 0, 1)).$match[1];
        }

        return mb_substr($this->user?->initials ?? mb_strtoupper(mb_substr($name, 0, 1)), 0, 2);
    }

    /**
     * @return list<array{state: string, title: string, detail: string, people: list<array{name: string, role: ?string, code: ?string, tone: string, decided?: bool}>}>
     */
    public function approvalPath(): array
    {
        $this->loadMissing(['user', 'approvals.decidedBy']);

        $actors = $this->approvalActors();
        $ids = collect($actors)->flatten(1)->pluck('id')->unique()->filter()->all();
        $names = $ids === []
            ? collect()
            : User::query()->whereIn('id', $ids)->pluck('name', 'id');
        $departments = Department::query()
            ->whereIn('id', collect($actors)->flatten(1)->pluck('department_id')->filter()->unique()->all())
            ->pluck('name', 'id');

        $nodes = [[
            'state' => 'done',
            'title' => 'Złożony przez '.($this->user?->name ?? 'pracownika'),
            'detail' => 'Wniosek złożony',
            'people' => [],
        ]];

        foreach ($actors as $index => $step) {
            $stepIds = array_map(fn (array $actor) => $actor['id'], $step);
            $people = [];
            foreach ($step as $actor) {
                $role = OfficeLeaveApproverRole::tryFrom((string) ($actor['role'] ?? ''));
                $roleLabel = $role?->label();
                if ($role === OfficeLeaveApproverRole::DepartmentHead && ! empty($actor['department_id'])) {
                    $departmentName = $departments[$actor['department_id']] ?? null;
                    $roleLabel = $departmentName ? 'Kierownik działu · '.$departmentName : $roleLabel;
                }
                $people[] = [
                    'name' => $names[$actor['id']] ?? '—',
                    'role' => $roleLabel,
                    'code' => $role?->code(),
                    'tone' => $role?->tone() ?? 'blue',
                ];
            }

            $title = collect($people)->pluck('name')->implode(' lub ');
            $stepApprovals = $this->approvals->filter(
                fn (ApprovalRequest $approval) => in_array((int) $approval->approver_id, $stepIds, true)
            );
            $decision = $stepApprovals->first(fn (ApprovalRequest $approval) => $approval->decision !== null);
            $deciderId = $decision?->decided_by ? (int) $decision->decided_by : null;
            $deciderName = $decision?->decidedBy?->name;
            foreach ($people as $personIndex => $person) {
                $people[$personIndex]['decided'] = $deciderId !== null
                    && (int) $step[$personIndex]['id'] === $deciderId;
            }

            if ($this->status === OfficeLeaveRequestStatus::Rejected && $index === (int) $this->approval_step) {
                $nodes[] = [
                    'state' => 'rejected',
                    'title' => $deciderName ?: ($title !== '' ? $title : 'Zatwierdzający'),
                    'detail' => 'Odrzucił',
                    'people' => $people,
                ];

                continue;
            }

            $passed = $index < (int) $this->approval_step
                || $this->status === OfficeLeaveRequestStatus::Approved;

            if ($passed) {
                $nodes[] = [
                    'state' => 'done',
                    'title' => $deciderName ?: ($title !== '' ? $title : 'Zatwierdzający'),
                    'detail' => 'Zatwierdził',
                    'people' => $people,
                ];

                continue;
            }

            if ($this->isPending() && $index === (int) $this->approval_step) {
                $nodes[] = [
                    'state' => 'current',
                    'title' => $title !== '' ? $title : 'Zatwierdzający',
                    'detail' => count($people) > 1 ? 'Czeka na jedną z decyzji' : 'Czeka na decyzję',
                    'people' => $people,
                ];

                continue;
            }

            $nodes[] = [
                'state' => 'todo',
                'title' => $title !== '' ? $title : 'Zatwierdzający',
                'detail' => 'Czeka na poprzedni krok',
                'people' => $people,
            ];
        }

        $nodes[] = match ($this->status) {
            OfficeLeaveRequestStatus::Approved => [
                'state' => 'done',
                'title' => 'Urlop zatwierdzony',
                'detail' => 'Po akceptacji',
                'people' => [],
            ],
            OfficeLeaveRequestStatus::Rejected => [
                'state' => 'rejected',
                'title' => 'Urlop odrzucony',
                'detail' => 'Wniosek zamknięty',
                'people' => [],
            ],
            default => [
                'state' => 'todo',
                'title' => 'Urlop zatwierdzony',
                'detail' => 'Po akceptacji',
                'people' => [],
            ],
        };

        return $nodes;
    }

    public function approvalTitle(): string
    {
        $name = $this->user?->name ?? 'pracownik';

        return 'Urlop: '.$name.' · '.$this->rangeLabel();
    }
}
