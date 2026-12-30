<?php

use App\Enums\OfficeLeaveApprovalMode;
use App\Enums\OfficeLeaveRequestStatus;
use App\Enums\OfficeLeaveType;
use App\Enums\OfficeWorkLocation;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('office_leave_policies')) {
            Schema::create('office_leave_policies', function (Blueprint $table) {
                $table->id();
                $table->string('approval_mode', 32)->default(OfficeLeaveApprovalMode::Manager->value);
                $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('office_leave_requests')) {
            Schema::create('office_leave_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('office_profile_id')->constrained('office_profiles')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('type', 32)->default(OfficeLeaveType::Annual->value);
                $table->date('starts_on');
                $table->date('ends_on');
                $table->unsignedSmallInteger('days_count');
                $table->string('status', 32)->default(OfficeLeaveRequestStatus::Pending->value);
                $table->unsignedTinyInteger('approval_step')->default(0);
                $table->json('approver_chain')->nullable();
                $table->foreignId('current_approver_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('current_approval_id')->nullable()->constrained('approval_requests')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->text('decision_note')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('imported')->default(false);
                $table->timestamps();

                $table->index(['office_profile_id', 'status'], 'ol_requests_profile_status_idx');
                $table->index(['user_id', 'status'], 'ol_requests_user_status_idx');
                $table->index(['starts_on', 'ends_on'], 'ol_requests_dates_idx');
            });
        }

        if (! Schema::hasTable('office_leave_request_days')) {
            Schema::create('office_leave_request_days', function (Blueprint $table) {
                $table->id();
                $table->foreignId('office_leave_request_id')->constrained('office_leave_requests')->cascadeOnDelete();
                $table->date('work_date');
                $table->boolean('consumes_balance')->default(true);
                $table->timestamps();

                $table->unique(['office_leave_request_id', 'work_date'], 'ol_request_days_request_date_uq');
                $table->index('work_date', 'ol_request_days_work_date_idx');
            });
        }

        if (! Schema::hasTable('office_leave_occupancies')) {
            Schema::create('office_leave_occupancies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('office_profile_id')->constrained('office_profiles')->cascadeOnDelete();
                $table->date('work_date');
                $table->foreignId('office_leave_request_id')->constrained('office_leave_requests')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['office_profile_id', 'work_date'], 'ol_occupancy_profile_date_uq');
            });
        }

        if (! Schema::hasTable('office_leave_request_events')) {
            Schema::create('office_leave_request_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('office_leave_request_id')->constrained('office_leave_requests')->cascadeOnDelete();
                $table->string('from_status', 32)->nullable();
                $table->string('to_status', 32);
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('note')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('approval_requests') && ! Schema::hasColumn('approval_requests', 'office_leave_request_id')) {
            Schema::table('approval_requests', function (Blueprint $table) {
                $table->foreignId('office_leave_request_id')
                    ->nullable()
                    ->after('procedure_run_id')
                    ->constrained('office_leave_requests')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('office_leave_policies') && DB::table('office_leave_policies')->count() === 0) {
            DB::table('office_leave_policies')->insert([
                'approval_mode' => OfficeLeaveApprovalMode::Manager->value,
                'department_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->importExistingGridLeave();
    }

    public function down(): void
    {
        if (Schema::hasTable('approval_requests') && Schema::hasColumn('approval_requests', 'office_leave_request_id')) {
            Schema::table('approval_requests', function (Blueprint $table) {
                $table->dropConstrainedForeignId('office_leave_request_id');
            });
        }

        Schema::dropIfExists('office_leave_request_events');
        Schema::dropIfExists('office_leave_occupancies');
        Schema::dropIfExists('office_leave_request_days');
        Schema::dropIfExists('office_leave_requests');
        Schema::dropIfExists('office_leave_policies');
    }

    private function importExistingGridLeave(): void
    {
        if (! Schema::hasTable('office_work_days') || ! Schema::hasTable('office_leave_requests')) {
            return;
        }

        $rows = DB::table('office_work_days')
            ->join('office_profiles', 'office_profiles.id', '=', 'office_work_days.office_profile_id')
            ->where('office_work_days.location', OfficeWorkLocation::Leave->value)
            ->orderBy('office_work_days.office_profile_id')
            ->orderBy('office_work_days.work_date')
            ->get([
                'office_work_days.office_profile_id',
                'office_work_days.work_date',
                'office_profiles.user_id',
            ]);

        $groups = [];
        foreach ($rows as $row) {
            $profileId = (int) $row->office_profile_id;
            $date = Carbon::parse($row->work_date)->toDateString();
            $userId = (int) $row->user_id;

            if (! isset($groups[$profileId])) {
                $groups[$profileId] = [];
            }

            $lastIndex = count($groups[$profileId]) - 1;
            if ($lastIndex >= 0) {
                $prev = $groups[$profileId][$lastIndex]['dates'][count($groups[$profileId][$lastIndex]['dates']) - 1];
                if (Carbon::parse($prev)->addDay()->toDateString() === $date) {
                    $groups[$profileId][$lastIndex]['dates'][] = $date;

                    continue;
                }
            }

            $groups[$profileId][] = [
                'user_id' => $userId,
                'dates' => [$date],
            ];
        }

        $now = now();
        foreach ($groups as $profileId => $ranges) {
            foreach ($ranges as $range) {
                $dates = $range['dates'];
                $requestId = DB::table('office_leave_requests')->insertGetId([
                    'office_profile_id' => $profileId,
                    'user_id' => $range['user_id'],
                    'type' => OfficeLeaveType::Annual->value,
                    'starts_on' => $dates[0],
                    'ends_on' => $dates[count($dates) - 1],
                    'days_count' => count($dates),
                    'status' => OfficeLeaveRequestStatus::Approved->value,
                    'approval_step' => 0,
                    'approver_chain' => json_encode([]),
                    'current_approver_id' => null,
                    'current_approval_id' => null,
                    'notes' => 'Zaimportowane z siatki godzin',
                    'decision_note' => null,
                    'decided_at' => $now,
                    'decided_by' => null,
                    'imported' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach ($dates as $date) {
                    DB::table('office_leave_request_days')->insert([
                        'office_leave_request_id' => $requestId,
                        'work_date' => $date,
                        'consumes_balance' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    DB::table('office_leave_occupancies')->insert([
                        'office_profile_id' => $profileId,
                        'work_date' => $date,
                        'office_leave_request_id' => $requestId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                DB::table('office_leave_request_events')->insert([
                    'office_leave_request_id' => $requestId,
                    'from_status' => null,
                    'to_status' => OfficeLeaveRequestStatus::Approved->value,
                    'actor_id' => null,
                    'note' => 'Import z siatki godzin',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
};
