<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faktura siedzi na otoczce rejestru, nie na koszcie źródłowym —
 * ten sam rachunek da się podpiąć do ogólnofirmowego, projektowego,
 * transportu i serwisu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cost_entries', function (Blueprint $table) {
            $table->string('invoice_path')->nullable()->after('comment');
            $table->string('invoice_original_name')->nullable()->after('invoice_path');
        });
    }

    public function down(): void
    {
        Schema::table('cost_entries', function (Blueprint $table) {
            $table->dropColumn(['invoice_path', 'invoice_original_name']);
        });
    }
};
