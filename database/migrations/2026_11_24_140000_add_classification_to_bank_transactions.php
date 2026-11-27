<?php

use App\Models\CostLink;
use App\Support\CostTaxonomy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Klasyfikacja wydatków cash siedzi na przelewie (istotność, kategoria, dotyczy, plik FV).
 * Backfill z powiązanego CostEntry, gdy przelew jeszcze nie ma klasyfikacji.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->boolean('financially_irrelevant')->default(false)->after('raw_86');
            $table->string('category', 64)->nullable()->index()->after('financially_irrelevant');
            $table->string('concernable_type', 64)->nullable()->after('category');
            $table->unsignedBigInteger('concernable_id')->nullable()->after('concernable_type');
            $table->boolean('classification_manual')->default(false)->after('concernable_id');
            $table->string('invoice_path')->nullable()->after('classification_manual');
            $table->string('invoice_original_name')->nullable()->after('invoice_path');

            $table->index(['concernable_type', 'concernable_id']);
            $table->index('financially_irrelevant');
        });

        // Taxonomy cleanup: parking→other, leasing→fleet
        $this->remapTaxonomyLeaves();

        $this->backfillFromCostEntries();
    }

    public function down(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->dropColumn([
                'financially_irrelevant',
                'category',
                'concernable_type',
                'concernable_id',
                'classification_manual',
                'invoice_path',
                'invoice_original_name',
            ]);
        });
    }

    private function remapTaxonomyLeaves(): void
    {
        if (! Schema::hasColumn('cost_entries', 'category')) {
            return;
        }

        DB::table('cost_entries')->where('category', 'transport.parking')->update(['category' => 'transport.other']);
        DB::table('cost_entries')->where('category', 'transport.leasing')->update(['category' => 'fleet.leasing']);
    }

    private function backfillFromCostEntries(): void
    {
        CostLink::query()
            ->whereNotNull('bank_transaction_id')
            ->whereNotNull('cost_entry_id')
            ->where('status', '!=', CostLink::STATUS_REJECTED)
            ->with(['costEntry', 'bankTransaction'])
            ->orderBy('id')
            ->chunkById(100, function ($links) {
                foreach ($links as $link) {
                    $tx = $link->bankTransaction;
                    $entry = $link->costEntry;
                    if (! $tx || ! $entry) {
                        continue;
                    }

                    $tx->absorbClassificationFrom($entry);
                }
            });
    }
};
