<?php

use App\Support\CostMpk;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->string('mpk_type', 16)->nullable()->after('concernable_id');
            $table->unsignedBigInteger('mpk_id')->nullable()->after('mpk_type');
            $table->index(['mpk_type', 'mpk_id']);
        });

        Schema::table('bank_transaction_splits', function (Blueprint $table) {
            $table->string('mpk_type', 16)->nullable()->after('concernable_id');
            $table->unsignedBigInteger('mpk_id')->nullable()->after('mpk_type');
            $table->index(['mpk_type', 'mpk_id']);
        });

        CostMpk::backfill();
    }

    public function down(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->dropIndex(['mpk_type', 'mpk_id']);
            $table->dropColumn(['mpk_type', 'mpk_id']);
        });

        Schema::table('bank_transaction_splits', function (Blueprint $table) {
            $table->dropIndex(['mpk_type', 'mpk_id']);
            $table->dropColumn(['mpk_type', 'mpk_id']);
        });
    }
};
