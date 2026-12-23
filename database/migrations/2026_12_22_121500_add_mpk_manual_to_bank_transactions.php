<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->boolean('mpk_manual')->default(false)->after('mpk_id');
        });

        Schema::table('bank_transaction_splits', function (Blueprint $table) {
            $table->boolean('mpk_manual')->default(false)->after('mpk_id');
        });
    }

    public function down(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->dropColumn('mpk_manual');
        });

        Schema::table('bank_transaction_splits', function (Blueprint $table) {
            $table->dropColumn('mpk_manual');
        });
    }
};
