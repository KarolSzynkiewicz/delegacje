<?php

use App\Enums\OfficeLeaveApprovalMode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('office_leave_policies')) {
            return;
        }

        if (! Schema::hasColumn('office_leave_policies', 'approval_steps')) {
            Schema::table('office_leave_policies', function (Blueprint $table) {
                $table->json('approval_steps')->nullable()->after('department_id');
            });
        }

        foreach (DB::table('office_leave_policies')->get() as $policy) {
            if (filled($policy->approval_steps)) {
                continue;
            }

            DB::table('office_leave_policies')
                ->where('id', $policy->id)
                ->update([
                    'approval_steps' => json_encode($this->stepsFromLegacy(
                        (string) $policy->approval_mode,
                        $policy->department_id ? (int) $policy->department_id : null,
                    )),
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('office_leave_policies') && Schema::hasColumn('office_leave_policies', 'approval_steps')) {
            Schema::table('office_leave_policies', function (Blueprint $table) {
                $table->dropColumn('approval_steps');
            });
        }
    }

    /**
     * @return list<array{roles: list<array{type: string, department_id: int|null}>}>
     */
    private function stepsFromLegacy(string $mode, ?int $departmentId): array
    {
        return match ($mode) {
            OfficeLeaveApprovalMode::Ceo->value => [
                ['roles' => [['type' => 'ceo', 'department_id' => null]]],
            ],
            OfficeLeaveApprovalMode::Sequential->value => [
                ['roles' => [['type' => 'upline', 'department_id' => null]]],
                ['roles' => [['type' => 'ceo', 'department_id' => null]]],
            ],
            OfficeLeaveApprovalMode::DepartmentHead->value => [
                ['roles' => [['type' => 'department_head', 'department_id' => $departmentId]]],
            ],
            default => [
                ['roles' => [['type' => 'manager', 'department_id' => null]]],
            ],
        };
    }
};
