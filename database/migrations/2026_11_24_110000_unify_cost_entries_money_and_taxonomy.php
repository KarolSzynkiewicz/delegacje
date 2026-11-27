<?php

use App\Services\CostRegistryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rejestr kosztów staje się wspólną tabelą kwot:
 * amount/currency/date + category + concernable_* na cost_entries.
 * source_type/source_id zostają na czas dual-write ze starych CRUD-ów.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cost_entries', function (Blueprint $table) {
            $table->decimal('amount', 15, 2)->nullable()->after('name');
            $table->char('currency', 3)->nullable()->after('amount');
            $table->date('incurred_date')->nullable()->after('currency');
            $table->string('category', 64)->nullable()->index()->after('incurred_date');
            $table->string('concernable_type', 64)->nullable()->after('category');
            $table->unsignedBigInteger('concernable_id')->nullable()->after('concernable_type');

            $table->index(['concernable_type', 'concernable_id']);
            $table->index(['currency']);
        });

        app(CostRegistryService::class)->hydrateMoneyAndTaxonomy();
    }

    public function down(): void
    {
        Schema::table('cost_entries', function (Blueprint $table) {
            $table->dropIndex(['concernable_type', 'concernable_id']);
            $table->dropIndex(['currency']);
            $table->dropIndex(['category']);
            $table->dropColumn([
                'amount',
                'currency',
                'incurred_date',
                'category',
                'concernable_type',
                'concernable_id',
            ]);
        });
    }
};
