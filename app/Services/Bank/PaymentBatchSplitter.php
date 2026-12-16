<?php

namespace App\Services\Bank;

use App\Models\BankTransaction;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\CostPaymentBatch;
use App\Models\User;
use App\Services\CostMatchingService;
use App\Support\CostTaxonomy;
use App\Support\PaymentHaystackNormalizer;
use App\Support\PaymentReference;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Jeden przelew ZX, po jednej linii P&L i jednym powiązaniu na koszt ZZ. */
final class PaymentBatchSplitter
{
    public function __construct(private readonly CostMatchingService $matching) {}

    public function split(BankTransaction $transaction, int $batchId, User $actor): bool
    {
        if ($transaction->classification_manual || $transaction->hasInvoice()) {
            return false;
        }

        try {
            $result = DB::transaction(function () use ($transaction, $batchId, $actor) {
                $tx = BankTransaction::query()->lockForUpdate()->find($transaction->id);
                if (! $tx || ! $tx->isDebit() || $tx->classification_manual || $tx->hasInvoice()
                    || $tx->splits()->exists()
                    || PaymentReference::extractBatchIds(PaymentHaystackNormalizer::fromTransaction($tx)) !== [$batchId]) {
                    return null;
                }

                $batch = CostPaymentBatch::query()->lockForUpdate()->find($batchId);
                if (! $batch || strtoupper($batch->currency) !== strtoupper($tx->currency)) {
                    return null;
                }

                $entries = $batch->entries()->lockForUpdate()->get();
                $links = $tx->costLinks()->lockForUpdate()->get();
                $active = $links->where('status', '!=', CostLink::STATUS_REJECTED);
                $byCost = $active->keyBy('cost_entry_id');
                $lines = $this->lines($tx, $entries, $byCost);
                if (! $lines || $active->count() !== $byCost->count()) {
                    return null;
                }

                $ids = $entries->modelKeys();
                if ($links->where('status', CostLink::STATUS_REJECTED)->whereIn('cost_entry_id', $ids)->isNotEmpty()
                    || CostLink::query()->whereIn('cost_entry_id', $ids)
                        ->where('bank_transaction_id', '!=', $tx->id)
                        ->where('status', '!=', CostLink::STATUS_REJECTED)
                        ->lockForUpdate()->first()) {
                    return null;
                }

                $tx->replaceSplits($lines);
                $tx->load('splits');
                foreach ($entries as $position => $entry) {
                    $split = $tx->splits[$position];
                    $link = $byCost->get($entry->id);
                    if ($link) {
                        // Dawne ZX na rodzicu: zachowaj identyfikator, dokument i decyzję użytkownika.
                        $link->update(['bank_transaction_split_id' => $split->id]);
                        $link->setRelation('bankTransactionSplit', $split)->setRelation('costEntry', $entry);
                        $this->matching->inheritClassification($link);
                    } else {
                        $this->matching->link(
                            $tx, null, $entry, (float) $split->amount, $actor,
                            PaymentCodeProposer::METHOD_ZX, confirm: false, split: $split,
                        );
                    }
                }

                return $tx;
            });
        } catch (ValidationException) {
            // Błąd jednej alokacji wycofuje również cały podział.
            return false;
        }

        if (! $result) {
            return false;
        }

        $transaction->setRawAttributes($result->getAttributes(), true)
            ->setRelation('splits', $result->splits)
            ->unsetRelation('activeCostLinks')
            ->unsetRelation('costLinks')
            ->unsetRelation('concernable');

        return true;
    }

    /**
     * Dopuszczamy tylko pustą operację albo kompletny zestaw dawnych powiązań ZX.
     *
     * @param  Collection<int, CostEntry>  $entries
     * @param  Collection<int, CostLink>  $byCost
     * @return list<array{amount: string, name: string, period: string}>
     */
    private function lines(BankTransaction $tx, Collection $entries, Collection $byCost): array
    {
        if ($entries->count() < 2 || ($byCost->isNotEmpty() && $byCost->count() !== $entries->count())) {
            return [];
        }

        $lines = [];
        $sum = '0.00';
        $categoryAccountedFor = ! $tx->category;
        $contextAccountedFor = ! $tx->concernable_type && ! $tx->concernable_id;
        foreach ($entries as $entry) {
            $amount = number_format((float) $entry->amount(), 2, '.', '');
            if (bccomp($amount, '0.00', 2) <= 0 || $entry->currency() !== strtoupper($tx->currency)
                || ($entry->company_id && (int) $entry->company_id !== (int) $tx->company_id)) {
                return [];
            }

            if ($byCost->isNotEmpty()) {
                $link = $byCost->get($entry->id);
                if (! $link || $link->match_method !== PaymentCodeProposer::METHOD_ZX
                    || $link->bank_transaction_split_id || $link->currency !== $tx->currency
                    || bccomp($link->amount, $amount, 2) !== 0) {
                    return [];
                }
                if ($link->status === CostLink::STATUS_CONFIRMED) {
                    $categoryAccountedFor = $categoryAccountedFor || $tx->category === CostTaxonomy::normalizeLeaf($entry->category);
                    $contextAccountedFor = $contextAccountedFor || ($tx->concernable_type === $entry->concernable_type
                        && $tx->concernable_id === $entry->concernable_id);
                }
            }

            $sum = bcadd($sum, $amount, 2);
            $lines[] = [
                'amount' => $amount,
                'name' => $entry->name ?: $entry->paymentCode(),
                'period' => $entry->period_year && $entry->period_month
                    ? sprintf('%04d-%02d', $entry->period_year, $entry->period_month)
                    : ($tx->periodKey() ?? $tx->value_date->format('Y-m')),
            ];
        }

        return $categoryAccountedFor && $contextAccountedFor && bccomp($sum, $tx->amount, 2) === 0 ? $lines : [];
    }
}
