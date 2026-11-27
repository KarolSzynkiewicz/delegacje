<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ręczna klasyfikacja (kategoria / dotyczy) nie jest nadpisywana syncem ze źródła.
 * Nullable source_* = koszty dodane bezpośrednio w rejestrze (bez legacy CRUD).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cost_entries', function (Blueprint $table) {
            $table->boolean('classification_manual')->default(false)->after('concernable_id');
        });

        Schema::table('cost_entries', function (Blueprint $table) {
            $table->dropUnique(['source_type', 'source_id']);
        });

        Schema::table('cost_entries', function (Blueprint $table) {
            $table->string('source_type', 64)->nullable()->change();
            $table->unsignedBigInteger('source_id')->nullable()->change();
            $table->unique(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::table('cost_entries', function (Blueprint $table) {
            $table->dropUnique(['source_type', 'source_id']);
            $table->dropColumn('classification_manual');
        });

        Schema::table('cost_entries', function (Blueprint $table) {
            $table->string('source_type', 64)->nullable(false)->change();
            $table->unsignedBigInteger('source_id')->nullable(false)->change();
            $table->unique(['source_type', 'source_id']);
        });
    }
};
