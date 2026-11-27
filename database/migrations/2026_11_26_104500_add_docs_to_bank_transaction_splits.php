<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Część podziału = osobny rekord P&L + dokumenty (plik FV, link KSeF przez cost_links).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transaction_splits', function (Blueprint $table) {
            $table->string('invoice_path')->nullable()->after('notes');
            $table->string('invoice_original_name')->nullable()->after('invoice_path');
        });

        Schema::table('cost_links', function (Blueprint $table) {
            $table->foreignId('bank_transaction_split_id')
                ->nullable()
                ->after('bank_transaction_id')
                ->constrained('bank_transaction_splits')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cost_links', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bank_transaction_split_id');
        });

        Schema::table('bank_transaction_splits', function (Blueprint $table) {
            $table->dropColumn(['invoice_path', 'invoice_original_name']);
        });
    }
};
