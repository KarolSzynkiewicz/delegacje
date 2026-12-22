<?php

use App\Services\SystemCostRemap;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cost_entry_concerns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cost_entry_id')->constrained('cost_entries')->cascadeOnDelete();
            $table->string('concernable_type', 64);
            $table->unsignedBigInteger('concernable_id');
            $table->timestamps();

            $table->unique(['cost_entry_id', 'concernable_type', 'concernable_id'], 'cost_entry_concerns_unique');
            $table->index(['concernable_type', 'concernable_id']);
        });

        app(SystemCostRemap::class)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_entry_concerns');
    }
};
