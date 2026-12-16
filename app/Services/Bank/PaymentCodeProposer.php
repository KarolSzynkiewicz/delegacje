<?php

namespace App\Services\Bank;

use App\Models\BankTransaction;
use App\Models\BankTransactionSplit;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\KsefInvoice;
use App\Models\User;
use App\Services\CostMatchingService;
use App\Support\PaymentHaystackNormalizer;
use App\Support\PaymentReference;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Z tytułu wyciągu (po normalizacji) proponuje koszt ZZ/ZX i fakturę KSeF.
 * ZX dzieli na pozycje kosztów. Nowe powiązania zatwierdza człowiek na liście.
 */
class PaymentCodeProposer
{
    public const METHOD_ZZ = 'zz';

    public const METHOD_ZX = 'zx';

    public const METHOD_KSEF = 'ksef';

    /** @var list<string> */
    public const METHODS = [self::METHOD_ZZ, self::METHOD_ZX, self::METHOD_KSEF];

    public function __construct(
        private readonly CostMatchingService $matching,
        private readonly PaymentBatchSplitter $splitter,
    ) {}

    /**
     * @param  Collection<int, BankTransaction>  $transactions
     */
    public function proposeForPage(Collection $transactions, User $actor): bool
    {
        $changed = $this->separateProposedDocuments($transactions, $actor);

        $candidates = $transactions
            ->filter(fn (BankTransaction $tx) => $tx->isDebit() && ! $tx->isSplit())
            ->values();
        if ($candidates->isEmpty()) {
            return $changed;
        }

        $parsed = [];
        $costIds = [];
        foreach ($candidates as $index => $tx) {
            $haystack = PaymentHaystackNormalizer::fromTransaction($tx);
            $zx = PaymentReference::extractBatchIds($haystack);
            // Najpierw całe paczki, żeby późniejszy ZZ nie zajął ponownie tego samego kosztu.
            if (count($zx) === 1 && $this->splitter->split($tx, $zx[0], $actor)) {
                $changed = true;
                $candidates->forget($index);

                continue;
            }

            $parsed[$tx->id] = [
                'haystack' => $haystack,
                'zz' => PaymentReference::extractCostIds($haystack),
                'zx' => $zx,
                'ksef' => PaymentHaystackNormalizer::extractKsefNumbers($haystack),
                'invoices' => PaymentHaystackNormalizer::extractInvoiceTokens($haystack),
            ];
            foreach ($parsed[$tx->id]['zz'] as $id) {
                $costIds[$id] = $id;
            }
        }
        if ($candidates->isEmpty()) {
            return $changed;
        }

        $costs = $costIds === []
            ? collect()
            : CostEntry::query()->whereIn('id', array_values($costIds))->get()->keyBy('id');

        $invoices = $this->invoicesFor($candidates, $parsed);

        $txIds = $candidates->pluck('id')->all();
        $linksByTx = CostLink::query()
            ->whereIn('bank_transaction_id', $txIds)
            ->get()
            ->groupBy('bank_transaction_id');

        $busyCosts = $costIds === []
            ? collect()
            : CostLink::query()
                ->whereIn('cost_entry_id', array_values($costIds))
                ->whereNotNull('bank_transaction_id')
                ->where('status', '!=', CostLink::STATUS_REJECTED)
                ->get(['id', 'cost_entry_id', 'bank_transaction_id'])
                ->groupBy('cost_entry_id');

        foreach ($candidates as $tx) {
            $row = $parsed[$tx->id];
            $txLinks = $linksByTx->get($tx->id, collect());
            $created = $this->proposeCosts($tx, $row, $costs, $txLinks, $busyCosts, $actor);
            if ($created->isNotEmpty()) {
                $changed = true;
                $txLinks = $txLinks->concat($created);
            }
            if ($this->proposeInvoice($tx, $row, $invoices, $txLinks, $actor)) {
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * @param  array{haystack: string, zz: list<int>, zx: list<int>, ksef: list<string>, invoices: list<string>}  $row
     * @param  Collection<int, CostEntry>  $costs
     * @param  Collection<int, CostLink>  $txLinks
     * @param  Collection<int|string, Collection<int, CostLink>>  $busyCosts
     * @return Collection<int, CostLink>
     */
    private function proposeCosts(
        BankTransaction $tx,
        array $row,
        Collection $costs,
        Collection $txLinks,
        Collection $busyCosts,
        User $actor,
    ): Collection {
        if ($row['zx'] !== [] || count($row['zz']) !== 1 || $this->hasActiveCost($txLinks)) {
            return collect();
        }

        $entry = $costs->get($row['zz'][0]);
        if (! $entry instanceof CostEntry || ! $this->costIsFree($entry, $tx, $txLinks, $busyCosts)) {
            return collect();
        }

        $amount = $entry->amount();
        if ($amount === null || ! $this->moneyMatches($amount, (float) $tx->amount) || ! $this->sameCurrency($entry->currency(), $tx->currency)) {
            return collect();
        }
        if ($entry->company_id && (int) $entry->company_id !== (int) $tx->company_id) {
            return collect();
        }

        $link = $this->tryLink($tx, null, $entry, $amount, self::METHOD_ZZ, $actor);

        return $link ? collect([$link]) : collect();
    }

    /**
     * @param  array{haystack: string, zz: list<int>, zx: list<int>, ksef: list<string>, invoices: list<string>}  $row
     * @param  Collection<int, KsefInvoice>  $invoices
     * @param  Collection<int, CostLink>  $txLinks
     */
    private function proposeInvoice(
        BankTransaction $tx,
        array $row,
        Collection $invoices,
        Collection $txLinks,
        User $actor,
    ): bool {
        if ($row['ksef'] === [] && $row['invoices'] === []) {
            return false;
        }
        if ($txLinks->contains(fn (CostLink $link) => $link->status !== CostLink::STATUS_REJECTED && $link->ksef_invoice_id)) {
            return false;
        }

        $rejectedInvoiceIds = $txLinks
            ->where('status', CostLink::STATUS_REJECTED)
            ->pluck('ksef_invoice_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        $matches = $invoices->filter(function (KsefInvoice $invoice) use ($tx, $row, $rejectedInvoiceIds) {
            if ((int) $invoice->company_id !== (int) $tx->company_id) {
                return false;
            }
            if (in_array((int) $invoice->id, $rejectedInvoiceIds, true)) {
                return false;
            }
            if (! $this->sameCurrency($invoice->currency, $tx->currency)) {
                return false;
            }
            if (! $this->moneyMatches((float) $invoice->gross_amount, (float) $tx->amount)) {
                return false;
            }

            $number = mb_strtoupper((string) $invoice->ksef_number);
            $invoiceNo = mb_strtoupper(trim((string) $invoice->invoice_number));

            return ($number !== '' && in_array($number, $row['ksef'], true))
                || ($invoiceNo !== '' && in_array($invoiceNo, $row['invoices'], true));
        })->values();

        if ($matches->isEmpty()) {
            return false;
        }

        if ($matches->count() > 1) {
            $buyers = $matches->where('subject_role', KsefInvoice::ROLE_BUYER)->values();
            if ($buyers->count() !== 1) {
                return false;
            }
            $matches = $buyers;
        }

        /** @var KsefInvoice $invoice */
        $invoice = $matches->first();
        // Dokument nie dokleja się do kosztu: każda oś ma własne zatwierdzenie.
        // Części faktur z paczki ZX nie pasują do kwoty całego przelewu.
        if (! $this->moneyMatches((float) $invoice->gross_amount, (float) $tx->amount)) {
            return false;
        }

        return $this->tryLink($tx, $invoice, null, (float) $invoice->gross_amount, self::METHOD_KSEF, $actor) !== null;
    }

    /**
     * Propozycja z kosztem i fakturą na jednym wierszu rozpina dokument,
     * żeby odrzucenie jednej osi nie ruszało drugiej.
     */
    public function separateDocument(CostLink $link, User $actor): ?CostLink
    {
        if ($link->status !== CostLink::STATUS_PROPOSED || ! $link->cost_entry_id || ! $link->ksef_invoice_id) {
            return null;
        }

        return DB::transaction(function () use ($link, $actor) {
            $link->refresh();
            if (! $link->cost_entry_id || ! $link->ksef_invoice_id) {
                return null;
            }

            $invoice = KsefInvoice::query()->find($link->ksef_invoice_id);
            $tx = BankTransaction::query()->find($link->bank_transaction_id);
            if (! $invoice || ! $tx) {
                return null;
            }
            $split = $link->bank_transaction_split_id
                ? BankTransactionSplit::query()->find($link->bank_transaction_split_id)
                : null;

            $amount = (float) $link->amount;
            $link->forceFill(['ksef_invoice_id' => null])->save();

            return $this->matching->link(
                $tx, $invoice, null, $amount, $actor, self::METHOD_KSEF, confirm: false, split: $split,
            );
        });
    }

    /**
     * @param  Collection<int, BankTransaction>  $transactions
     */
    private function separateProposedDocuments(Collection $transactions, User $actor): bool
    {
        $ids = $transactions->pluck('id')->filter()->all();
        if ($ids === []) {
            return false;
        }

        $changed = false;
        CostLink::query()
            ->whereIn('bank_transaction_id', $ids)
            ->where('status', CostLink::STATUS_PROPOSED)
            ->whereNotNull('cost_entry_id')
            ->whereNotNull('ksef_invoice_id')
            ->get()
            ->each(function (CostLink $link) use ($actor, &$changed) {
                try {
                    if ($this->separateDocument($link, $actor) !== null) {
                        $changed = true;
                    }
                } catch (ValidationException) {
                    // Zostaje wspólna propozycja; decyzja i tak rozpina osie.
                }
            });

        return $changed;
    }

    /**
     * @param  Collection<int, BankTransaction>  $transactions
     * @param  array<int, array{haystack: string, zz: list<int>, zx: list<int>, ksef: list<string>, invoices: list<string>}>  $parsed
     * @return Collection<int, KsefInvoice>
     */
    private function invoicesFor(Collection $transactions, array $parsed): Collection
    {
        $ksefNumbers = [];
        $invoiceTokens = [];
        foreach ($parsed as $row) {
            foreach ($row['ksef'] as $number) {
                $ksefNumbers[$number] = $number;
            }
            foreach ($row['invoices'] as $token) {
                $invoiceTokens[$token] = $token;
            }
        }
        if ($ksefNumbers === [] && $invoiceTokens === []) {
            return collect();
        }

        return KsefInvoice::query()
            ->whereIn('company_id', $transactions->pluck('company_id')->unique()->filter()->all())
            ->where(function ($query) use ($ksefNumbers, $invoiceTokens) {
                $started = false;
                if ($ksefNumbers !== []) {
                    $query->whereIn('ksef_number', array_values($ksefNumbers));
                    $started = true;
                }
                if ($invoiceTokens !== []) {
                    $method = $started ? 'orWhereIn' : 'whereIn';
                    $query->{$method}(DB::raw('UPPER(invoice_number)'), array_values($invoiceTokens));
                }
            })
            ->get();
    }

    /**
     * @param  Collection<int, CostLink>  $txLinks
     */
    private function hasActiveCost(Collection $txLinks): bool
    {
        return $txLinks->contains(
            fn (CostLink $link) => $link->status !== CostLink::STATUS_REJECTED && $link->cost_entry_id
        );
    }

    /**
     * @param  Collection<int, CostLink>  $txLinks
     * @param  Collection<int|string, Collection<int, CostLink>>  $busyCosts
     */
    private function costIsFree(CostEntry $entry, BankTransaction $tx, Collection $txLinks, Collection $busyCosts): bool
    {
        $rejectedHere = $txLinks->contains(
            fn (CostLink $link) => $link->status === CostLink::STATUS_REJECTED
                && (int) $link->cost_entry_id === (int) $entry->id
        );
        if ($rejectedHere) {
            return false;
        }

        $elsewhere = $busyCosts->get($entry->id, collect())->contains(
            fn (CostLink $link) => (int) $link->bank_transaction_id !== (int) $tx->id
        );

        return ! $elsewhere;
    }

    private function tryLink(
        BankTransaction $tx,
        ?KsefInvoice $invoice,
        ?CostEntry $entry,
        float $amount,
        string $method,
        User $actor,
    ): ?CostLink {
        try {
            return $this->matching->link(
                $tx,
                $invoice,
                $entry,
                round($amount, 2),
                $actor,
                $method,
                null,
                false,
            );
        } catch (ValidationException) {
            return null;
        }
    }

    private function moneyMatches(float $left, float $right): bool
    {
        return abs(round($left, 2) - round($right, 2)) <= 0.009;
    }

    private function sameCurrency(?string $left, ?string $right): bool
    {
        if ($left === null || trim($left) === '' || $right === null || trim($right) === '') {
            return true;
        }

        return strtoupper($left) === strtoupper($right);
    }
}
