<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            // MT940: 4–8 znaków; CSV BPN: „Prelevement SDD”, „Frais et extournes”…
            $table->string('transaction_type', 64)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->string('transaction_type', 8)->nullable()->change();
        });
    }
};
