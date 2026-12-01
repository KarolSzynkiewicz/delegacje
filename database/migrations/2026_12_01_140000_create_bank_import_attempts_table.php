<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dziennik pokrycia miesiąca na rachunku: realny import, próba bez nowych
 * operacji albo ręczne „sprawdzone, nic nie było”. Wiersze się dopisują —
 * ostatni mówi, kto i kiedy ostatnio ruszał ten miesiąc.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_import_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_account_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->string('outcome', 16);
            $table->foreignId('bank_statement_import_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('attempted_at');
            $table->timestamps();

            $table->index(['bank_account_id', 'period_year', 'period_month', 'attempted_at'], 'bank_import_attempts_account_period_idx');
            $table->index(['company_id', 'period_year', 'period_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_import_attempts');
    }
};
