<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cost_payment_batches', function (Blueprint $table) {
            $table->id();
            $table->string('payment_code', 32)->nullable()->unique();
            $table->string('currency', 3)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('cost_entries', function (Blueprint $table) {
            $table->foreignId('payment_batch_id')
                ->nullable()
                ->after('payment_code')
                ->constrained('cost_payment_batches')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cost_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_batch_id');
        });
        Schema::dropIfExists('cost_payment_batches');
    }
};
