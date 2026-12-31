<?php

namespace App\Models;

use App\Enums\OfficeLeaveApprovalMode;
use App\Enums\OfficeLeaveApproverRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfficeLeavePolicy extends Model
{
    protected $fillable = [
        'approval_mode',
        'department_id',
        'approval_steps',
    ];

    protected $casts = [
        'approval_mode' => OfficeLeaveApprovalMode::class,
        'approval_steps' => 'array',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::query()->create([
            'approval_mode' => OfficeLeaveApprovalMode::Manager,
            'department_id' => null,
            'approval_steps' => self::defaultSteps(),
        ]);
    }

    /**
     * @return list<array{roles: list<array{type: string, department_id: int|null}>}>
     */
    public static function defaultSteps(): array
    {
        return [
            ['roles' => [['type' => OfficeLeaveApproverRole::Manager->value, 'department_id' => null]]],
        ];
    }

    /**
     * @return list<array{roles: list<array{type: string, department_id: int|null}>}>
     */
    public function steps(): array
    {
        $steps = $this->approval_steps;
        if (is_array($steps) && $steps !== []) {
            return $this->normalizeSteps($steps);
        }

        return $this->normalizeSteps($this->stepsFromLegacy());
    }

    /**
     * @param  list<array{roles?: list<array{type?: string, department_id?: int|null}>}>  $steps
     * @return list<array{roles: list<array{type: string, department_id: int|null}>}>
     */
    public function normalizeSteps(array $steps): array
    {
        $normalized = [];
        foreach ($steps as $step) {
            $roles = [];
            foreach ($step['roles'] ?? [] as $role) {
                $type = (string) ($role['type'] ?? '');
                if ($type === OfficeLeaveApproverRole::Upline->value) {
                    $type = OfficeLeaveApproverRole::Manager->value;
                }
                if (OfficeLeaveApproverRole::tryFrom($type) === null) {
                    continue;
                }
                $departmentId = isset($role['department_id']) && $role['department_id'] !== '' && $role['department_id'] !== null
                    ? (int) $role['department_id']
                    : null;
                $roles[] = [
                    'type' => $type,
                    'department_id' => $type === OfficeLeaveApproverRole::DepartmentHead->value ? $departmentId : null,
                ];
            }
            $unique = [];
            $seen = [];
            foreach ($roles as $role) {
                $key = $role['type'].':'.($role['department_id'] ?? '');
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $unique[] = $role;
            }
            if ($unique !== []) {
                $normalized[] = ['roles' => $unique];
            }
        }

        return $normalized !== [] ? $normalized : self::defaultSteps();
    }

    /**
     * @return list<array{roles: list<array{type: string, department_id: int|null}>}>
     */
    private function stepsFromLegacy(): array
    {
        $mode = $this->approval_mode ?? OfficeLeaveApprovalMode::Manager;

        return match ($mode) {
            OfficeLeaveApprovalMode::Ceo => [
                ['roles' => [['type' => OfficeLeaveApproverRole::Ceo->value, 'department_id' => null]]],
            ],
            OfficeLeaveApprovalMode::Sequential => [
                ['roles' => [['type' => OfficeLeaveApproverRole::Manager->value, 'department_id' => null]]],
                ['roles' => [['type' => OfficeLeaveApproverRole::Ceo->value, 'department_id' => null]]],
            ],
            OfficeLeaveApprovalMode::DepartmentHead => [
                ['roles' => [[
                    'type' => OfficeLeaveApproverRole::DepartmentHead->value,
                    'department_id' => $this->department_id,
                ]]],
            ],
            default => self::defaultSteps(),
        };
    }
}
