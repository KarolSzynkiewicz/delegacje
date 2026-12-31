<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('office_leave_policies') || ! Schema::hasColumn('office_leave_policies', 'approval_steps')) {
            return;
        }

        foreach (DB::table('office_leave_policies')->get() as $policy) {
            $steps = json_decode((string) $policy->approval_steps, true);
            if (! is_array($steps)) {
                continue;
            }

            $changed = false;
            foreach ($steps as $stepIndex => $step) {
                foreach ($step['roles'] ?? [] as $roleIndex => $role) {
                    if (($role['type'] ?? '') !== 'upline') {
                        continue;
                    }
                    $steps[$stepIndex]['roles'][$roleIndex]['type'] = 'manager';
                    $steps[$stepIndex]['roles'][$roleIndex]['department_id'] = null;
                    $changed = true;
                }
            }

            if (! $changed) {
                continue;
            }

            DB::table('office_leave_policies')
                ->where('id', $policy->id)
                ->update(['approval_steps' => json_encode($steps)]);
        }
    }

    public function down(): void
    {
        //
    }
};
