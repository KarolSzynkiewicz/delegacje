<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paczka ZX, w odróżnieniu od ręcznego podziału, może mieć ponad 256 kosztów.
        Schema::table('bank_transaction_splits', function (Blueprint $table) {
            $table->unsignedInteger('position')->default(0)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('bank_transaction_splits')->where('position', '>', 255)->exists()) {
            throw new RuntimeException('Nie można zawęzić numeracji: istnieje podział z ponad 256 pozycjami.');
        }

        Schema::table('bank_transaction_splits', function (Blueprint $table) {
            $table->unsignedTinyInteger('position')->default(0)->change();
        });
    }
};
