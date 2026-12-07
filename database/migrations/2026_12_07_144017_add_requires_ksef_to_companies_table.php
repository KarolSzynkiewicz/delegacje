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
            $table->boolean('requires_ksef')
                ->default(true)
                ->after('country')
                ->comment('Czy spółka podlega KSeF (PL). Zagraniczne = false.');
        });

        DB::table('companies')
            ->whereNotNull('country')
            ->where('country', '!=', 'PL')
            ->update(['requires_ksef' => false]);
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('requires_ksef');
        });
    }
};
