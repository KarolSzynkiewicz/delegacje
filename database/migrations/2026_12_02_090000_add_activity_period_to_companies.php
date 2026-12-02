<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->date('active_from')->nullable()->after('founded_at');
            $table->date('active_until')->nullable()->after('active_from');
        });

        DB::table('companies')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $from = $row->founded_at ?: ($row->created_at ? substr((string) $row->created_at, 0, 10) : null);
                if ($from) {
                    DB::table('companies')->where('id', $row->id)->update(['active_from' => $from]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['active_from', 'active_until']);
        });
    }
};
