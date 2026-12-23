<?php

use App\Models\BankTransaction;
use App\Models\BankTransactionSplit;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Services\BankConcernSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_transaction_concerns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_transaction_id')->constrained('bank_transactions')->cascadeOnDelete();
            $table->foreignId('bank_transaction_split_id')->nullable()->constrained('bank_transaction_splits')->cascadeOnDelete();
            $table->unsignedBigInteger('scope_split_id')->default(0);
            $table->string('concernable_type', 64);
            $table->unsignedBigInteger('concernable_id');
            $table->timestamps();

            $table->unique(
                ['bank_transaction_id', 'scope_split_id', 'concernable_type', 'concernable_id'],
                'bank_tx_concerns_unique'
            );
            $table->index(['concernable_type', 'concernable_id']);
        });

        $sync = app(BankConcernSync::class);

        BankTransaction::query()
            ->with(['concerns', 'activeCostLinks.costEntry.concerns'])
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($sync) {
                foreach ($rows as $tx) {
                    $sync->seedFromPrimary($tx);
                    if ($tx->concerns()->exists()) {
                        continue;
                    }
                    $entry = $this->confirmedCost($tx->activeCostLinks);
                    if ($entry) {
                        $sync->copyFromCost($tx, $entry);
                    }
                }
            });

        BankTransactionSplit::query()
            ->with(['concerns', 'activeCostLinks.costEntry.concerns'])
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($sync) {
                foreach ($rows as $split) {
                    $sync->seedFromPrimary($split);
                    if ($split->concerns()->exists()) {
                        continue;
                    }
                    $entry = $this->confirmedCost($split->activeCostLinks);
                    if ($entry) {
                        $sync->copyFromCost($split, $entry);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transaction_concerns');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, CostLink>  $links
     */
    private function confirmedCost($links): ?CostEntry
    {
        foreach ($links as $link) {
            if ($link->status === CostLink::STATUS_CONFIRMED && $link->costEntry) {
                return $link->costEntry;
            }
        }

        return null;
    }
};
