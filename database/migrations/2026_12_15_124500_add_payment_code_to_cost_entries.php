<?php

use App\Support\PaymentReference;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cost_entries', function (Blueprint $table) {
            $table->string('payment_code', 32)->nullable()->after('id');
        });

        DB::table('cost_entries')
            ->orderBy('id')
            ->select(['id'])
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('cost_entries')
                        ->where('id', $row->id)
                        ->update(['payment_code' => PaymentReference::codeFor((int) $row->id)]);
                }
            });

        Schema::table('cost_entries', function (Blueprint $table) {
            $table->unique('payment_code');
        });
    }

    public function down(): void
    {
        Schema::table('cost_entries', function (Blueprint $table) {
            $table->dropUnique(['payment_code']);
            $table->dropColumn('payment_code');
        });
    }
};
