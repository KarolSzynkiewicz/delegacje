<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transport_costs', function (Blueprint $table) {
            if (! Schema::hasColumn('transport_costs', 'employee_id')) {
                $table->foreignId('employee_id')
                    ->nullable()
                    ->after('transport_id')
                    ->constrained('employees')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('transport_costs', 'segment_index')) {
                $table->unsignedSmallInteger('segment_index')
                    ->nullable()
                    ->after('employee_id');
            }
        });

        Schema::table('transport_costs', function (Blueprint $table) {
            $table->unique(
                ['logistics_event_id', 'employee_id', 'cost_type', 'segment_index'],
                'transport_costs_ticket_identity_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('transport_costs', function (Blueprint $table) {
            $table->dropUnique('transport_costs_ticket_identity_unique');
        });

        Schema::table('transport_costs', function (Blueprint $table) {
            if (Schema::hasColumn('transport_costs', 'employee_id')) {
                $table->dropConstrainedForeignId('employee_id');
            }
            if (Schema::hasColumn('transport_costs', 'segment_index')) {
                $table->dropColumn('segment_index');
            }
        });
    }
};
