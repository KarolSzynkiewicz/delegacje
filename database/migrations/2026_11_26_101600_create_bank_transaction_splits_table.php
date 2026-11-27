<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Podział jednej operacji bankowej na kilka alokacji P&L
 * (różna kategoria / dotyczy / miesiąc rozliczeniowy / kwota).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_transaction_splits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_transaction_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('category', 64)->nullable()->index();
            $table->string('concernable_type', 64)->nullable();
            $table->unsignedBigInteger('concernable_id')->nullable();
            $table->unsignedSmallInteger('period_year')->nullable();
            $table->unsignedTinyInteger('period_month')->nullable();
            $table->string('notes', 500)->nullable();
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();

            $table->index(['bank_transaction_id', 'position']);
            $table->index(['concernable_type', 'concernable_id']);
            $table->index(['period_year', 'period_month'], 'bank_tx_splits_period_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transaction_splits');
    }
};
