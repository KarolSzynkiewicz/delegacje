<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->unsignedSmallInteger('period_year')->nullable()->after('notes');
            $table->unsignedTinyInteger('period_month')->nullable()->after('period_year');
            $table->index(['period_year', 'period_month'], 'bank_transactions_period_index');
        });

        DB::table('bank_transactions')
            ->whereNull('period_year')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    if (! $row->value_date) {
                        continue;
                    }
                    $date = \Carbon\Carbon::parse($row->value_date);
                    DB::table('bank_transactions')
                        ->where('id', $row->id)
                        ->update([
                            'period_year' => (int) $date->format('Y'),
                            'period_month' => (int) $date->format('n'),
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->dropIndex('bank_transactions_period_index');
            $table->dropColumn(['period_year', 'period_month']);
        });
    }
};
