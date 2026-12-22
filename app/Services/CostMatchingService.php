<?php

namespace App\Services;

use App\Models\BankTransaction;
use App\Models\BankTransactionSplit;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\KsefInvoice;
use App\Models\User;
use App\Support\AmountSearch;
use App\Support\CostTaxonomy;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Ręczne i półautomatyczne powiązania bank ↔ KSeF ↔ rejestr kosztów.
 *
 * Hub = operacja bankowa. Klasyfikacja P&L (kategoria / istotność) siedzi na banku.
 * Zatwierdzony link do rejestru uzupełnia puste pola klasyfikacji z kosztu
 * (CostInheritanceRules); ręczna klasyfikacja na banku wygrywa.
 */
class CostMatchingService
{
    public function linkedAmount(BankTransaction $transaction, bool $onlyConfirmed = false): float
    {
        if ($transaction->relationLoaded('costLinks')) {
            $links = $transaction->costLinks->where('status', '!=', CostLink::STATUS_REJECTED);
            if ($onlyConfirmed) {
                $links = $links->where('status', CostLink::STATUS_CONFIRMED);
            }

            return round(min((float) $transaction->amount, (float) $links->sum('amount')), 2);
        }

        $query = $transaction->costLinks()->where('status', '!=', CostLink::STATUS_REJECTED);
        if ($onlyConfirmed) {
            $query->where('status', CostLink::STATUS_CONFIRMED);
        }

        return round(min((float) $transaction->amount, (float) $query->sum('amount')), 2);
    }

    public function remainingAmount(BankTransaction $transaction): float
    {
        return round(max(0, (float) $transaction->amount - $this->linkedAmount($transaction)), 2);
    }

    public function linkedAmountForSplit(BankTransactionSplit $split, bool $onlyConfirmed = false): float
    {
        if ($split->relationLoaded('costLinks')) {
            $links = $split->costLinks->where('status', '!=', CostLink::STATUS_REJECTED);
            if ($onlyConfirmed) {
                $links = $links->where('status', CostLink::STATUS_CONFIRMED);
            }

            return round(min((float) $split->amount, (float) $links->sum('amount')), 2);
        }

        $query = $split->costLinks()->where('status', '!=', CostLink::STATUS_REJECTED);
        if ($onlyConfirmed) {
            $query->where('status', CostLink::STATUS_CONFIRMED);
        }

        return round(min((float) $split->amount, (float) $query->sum('amount')), 2);
    }

    public function remainingAmountForSplit(BankTransactionSplit $split): float
    {
        return round(max(0, (float) $split->amount - $this->linkedAmountForSplit($split)), 2);
    }

    /**
     * unmatched | partial | matched
     */
    public function coverage(BankTransaction $transaction): string
    {
        $linked = $this->linkedAmount($transaction);
        if ($linked <= 0.009) {
            return 'unmatched';
        }
        if ($linked + 0.009 < (float) $transaction->amount) {
            return 'partial';
        }

        return 'matched';
    }

    public function link(
        BankTransaction $transaction,
        ?KsefInvoice $invoice,
        ?CostEntry $costEntry,
        ?float $amount,
        User $actor,
        string $method = 'manual',
        ?string $notes = null,
        bool $confirm = false,
        ?BankTransactionSplit $split = null,
    ): CostLink {
        if ($invoice === null && $costEntry === null) {
            throw ValidationException::withMessages([
                'link' => 'Wybierz fakturę KSeF albo pozycję z rejestru kosztów.',
            ]);
        }

        if ($invoice && (int) $invoice->company_id !== (int) $transaction->company_id) {
            throw ValidationException::withMessages(['ksef' => 'Faktura KSeF należy do innej spółki.']);
        }

        if ($costEntry && $costEntry->company_id && (int) $costEntry->company_id !== (int) $transaction->company_id) {
            throw ValidationException::withMessages(['cost' => 'Koszt należy do innej spółki.']);
        }

        if ($split !== null && (int) $split->bank_transaction_id !== (int) $transaction->id) {
            throw ValidationException::withMessages(['split' => 'Podpozycja nie należy do tej operacji bankowej.']);
        }

        // Koszt i dokument rozliczają tę samą wpłatę, ale osobno:
        // pełny koszt nie blokuje faktury KSeF ani odwrotnie.
        $remaining = $this->axisRemaining($transaction, $split, $invoice, $costEntry);

        if ($amount === null) {
            $amount = $this->defaultAmount($transaction, $invoice, $costEntry, $split);
        }
        $amount = round((float) $amount, 2);

        if ($amount <= 0) {
            if ($remaining <= 0.009) {
                throw ValidationException::withMessages([
                    'amount' => 'Operacja jest już w pełni powiązana — brak wolnej kwoty.',
                ]);
            }
            if ($split !== null && (float) $split->amount <= 0.009) {
                throw ValidationException::withMessages([
                    'amount' => 'Podpozycja ma kwotę 0 — uzupełnij kwotę albo powiąż KSeF na całej operacji.',
                ]);
            }
            throw ValidationException::withMessages(['amount' => 'Kwota powiązania musi być większa od zera.']);
        }

        if ($amount > $remaining + 0.009) {
            throw ValidationException::withMessages([
                'amount' => 'Kwota przekracza pozostałą do dopasowania ('.number_format($remaining, 2, ',', ' ').' '.$transaction->currency.').',
            ]);
        }

        $link = CostLink::create([
            'company_id' => $transaction->company_id,
            'bank_transaction_id' => $transaction->id,
            'bank_transaction_split_id' => $split?->id,
            'ksef_invoice_id' => $invoice?->id,
            'cost_entry_id' => $costEntry?->id,
            'amount' => $amount,
            'currency' => $transaction->currency,
            'status' => $confirm ? CostLink::STATUS_CONFIRMED : CostLink::STATUS_PROPOSED,
            'match_method' => $method,
            'notes' => $notes,
            'created_by' => $actor->id,
            'confirmed_by' => $confirm ? $actor->id : null,
            'confirmed_at' => $confirm ? now() : null,
        ]);

        $this->inheritClassification($link);

        return $link;
    }

    /**
     * Faktura KSeF dopięta do kosztu, zanim istnieje przelew.
     */
    public function linkCostToInvoice(CostEntry $costEntry, KsefInvoice $invoice, User $actor): CostLink
    {
        if ($costEntry->company_id && (int) $costEntry->company_id !== (int) $invoice->company_id) {
            throw ValidationException::withMessages(['ksef' => 'Faktura KSeF należy do innej spółki.']);
        }

        $exists = CostLink::query()
            ->where('cost_entry_id', $costEntry->id)
            ->where('ksef_invoice_id', $invoice->id)
            ->where('status', '!=', CostLink::STATUS_REJECTED)
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['ksef' => 'Ta faktura jest już powiązana z tym kosztem.']);
        }

        $amount = $costEntry->amount();
        if ($amount === null || (float) $amount <= 0.009) {
            $amount = (float) $invoice->gross_amount;
        }
        $amount = round((float) $amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Kwota powiązania musi być większa od zera.']);
        }

        return CostLink::create([
            'company_id' => $costEntry->company_id ?: $invoice->company_id,
            'bank_transaction_id' => null,
            'bank_transaction_split_id' => null,
            'ksef_invoice_id' => $invoice->id,
            'cost_entry_id' => $costEntry->id,
            'amount' => $amount,
            'currency' => $costEntry->currency() ?: ($invoice->currency ?: 'PLN'),
            'status' => CostLink::STATUS_CONFIRMED,
            'match_method' => 'manual',
            'created_by' => $actor->id,
            'confirmed_by' => $actor->id,
            'confirmed_at' => now(),
        ]);
    }

    public function confirm(CostLink $link, User $actor): CostLink
    {
        $link->forceFill([
            'status' => CostLink::STATUS_CONFIRMED,
            'confirmed_by' => $actor->id,
            'confirmed_at' => now(),
        ])->save();

        $this->inheritClassification($link);

        return $link;
    }

    public function reject(CostLink $link, User $actor): CostLink
    {
        $link->forceFill([
            'status' => CostLink::STATUS_REJECTED,
            'confirmed_by' => $actor->id,
            'confirmed_at' => now(),
        ])->save();

        return $link;
    }

    public function delete(CostLink $link): void
    {
        $link->delete();
    }

    /**
     * Uzupełnia brakującą stronę na istniejącym powiązaniu (FV albo koszt).
     */
    public function attachMissing(
        CostLink $link,
        ?KsefInvoice $invoice = null,
        ?CostEntry $costEntry = null,
    ): CostLink {
        if ($invoice === null && $costEntry === null) {
            throw ValidationException::withMessages([
                'link' => 'Wybierz fakturę KSeF albo pozycję z rejestru kosztów.',
            ]);
        }

        if ($invoice) {
            if ($link->ksef_invoice_id) {
                throw ValidationException::withMessages(['ksef' => 'To powiązanie ma już fakturę KSeF.']);
            }
            if ((int) $invoice->company_id !== (int) $link->company_id) {
                throw ValidationException::withMessages(['ksef' => 'Faktura KSeF należy do innej spółki.']);
            }
            $link->ksef_invoice_id = $invoice->id;
        }

        if ($costEntry) {
            if ($link->cost_entry_id) {
                throw ValidationException::withMessages(['cost' => 'To powiązanie ma już koszt z rejestru.']);
            }
            if ($costEntry->company_id && (int) $costEntry->company_id !== (int) $link->company_id) {
                throw ValidationException::withMessages(['cost' => 'Koszt należy do innej spółki.']);
            }
            $link->cost_entry_id = $costEntry->id;
        }

        $link->save();

        return $link;
    }

    /**
     * Propozycje FV KSeF: ta sama spółka, zbliżona kwota i data, opcjonalnie NIP w opisie.
     *
     * @return Collection<int, KsefInvoice>
     */
    public function suggestInvoices(BankTransaction $transaction, int $limit = 8): Collection
    {
        $amount = (float) $transaction->amount;
        $from = $transaction->value_date->copy()->subDays(21);
        $to = $transaction->value_date->copy()->addDays(7);
        $haystack = strtoupper((string) $transaction->information.' '.$transaction->counterparty_iban.' '.$transaction->counterparty_name);

        return KsefInvoice::query()
            ->where('company_id', $transaction->company_id)
            ->whereBetween('issue_date', [$from->toDateString(), $to->toDateString()])
            ->where('currency', $transaction->currency)
            ->whereBetween('gross_amount', [max(0, $amount - max(1, $amount * 0.02)), $amount + max(1, $amount * 0.02)])
            ->whereDoesntHave('costLinks', fn ($q) => $q->where('status', CostLink::STATUS_CONFIRMED))
            ->orderByDesc('issue_date')
            ->limit(40)
            ->get()
            ->sortByDesc(function (KsefInvoice $invoice) use ($amount, $haystack) {
                $score = 0;
                if (abs((float) $invoice->gross_amount - $amount) < 0.02) {
                    $score += 50;
                }
                if ($invoice->seller_nip && str_contains($haystack, $invoice->seller_nip)) {
                    $score += 40;
                }
                if ($invoice->seller_name && str_contains($haystack, strtoupper($invoice->seller_name))) {
                    $score += 20;
                }

                return $score;
            })
            ->take($limit)
            ->values();
    }

    /**
     * @return Collection<int, CostEntry>
     */
    public function suggestCosts(BankTransaction $transaction, int $limit = 8): Collection
    {
        $amount = (float) $transaction->amount;
        $year = (int) $transaction->value_date->format('Y');
        $month = (int) $transaction->value_date->format('n');
        $haystack = strtoupper((string) $transaction->information.' '.$transaction->counterparty_name);
        $bankCategory = $transaction->category;

        $counterpartyAccount = strtoupper(preg_replace('/\s+/', '', (string) ($transaction->counterparty_iban ?: $transaction->counterparty_account)) ?? '');

        $query = CostEntry::query()
            ->with([
                'source',
                'concernable' => fn ($morphTo) => $morphTo->morphWith([
                    \App\Models\Employee::class => ['bankAccounts'],
                ]),
            ])
            ->where(function ($q) use ($transaction) {
                $q->where('company_id', $transaction->company_id)
                    ->orWhereNull('company_id');
            })
            ->where('period_year', $year)
            ->whereBetween('period_month', [max(1, $month - 1), min(12, $month + 1)])
            ->where('financially_irrelevant', false);

        // Kategoria na banku = filtr podpowiedzi (np. bilet → bilety z systemu).
        if (filled($bankCategory)) {
            $query->where('category', $bankCategory);
        }

        return $query
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->filter(function (CostEntry $entry) use ($amount, $transaction) {
                $entryAmount = $entry->amount();
                if ($entryAmount === null) {
                    return false;
                }
                $currency = $entry->currency() ?: 'PLN';
                if ($currency !== $transaction->currency) {
                    return false;
                }

                return abs($entryAmount - $amount) <= max(1, $amount * 0.05);
            })
            ->sortByDesc(fn (CostEntry $entry) => $this->scoreCostMatch($transaction, $entry)['score'])
            ->take($limit)
            ->values();
    }

    /**
     * Punkty i powody dopasowania operacji do kosztu (te same sygnały co sortowanie propozycji).
     *
     * @return array{score: int, confidence: int, reasons: list<array{key: string, label: string}>}
     */
    public function scoreCostMatch(BankTransaction $transaction, CostEntry $entry): array
    {
        $amount = (float) $transaction->amount;
        $haystack = mb_strtoupper((string) $transaction->information.' '.$transaction->title.' '.$transaction->counterparty_name);
        $counterpartyAccount = strtoupper(preg_replace('/\s+/', '', (string) ($transaction->counterparty_iban ?: $transaction->counterparty_account)) ?? '');
        $score = 0;
        $reasons = [];

        $entryAmount = (float) $entry->amount();
        if (abs($entryAmount - $amount) < 0.02) {
            $score += 50;
            $reasons[] = ['key' => 'amount', 'label' => 'Kwota co do grosza'];
        } elseif ($amount > 0) {
            $reasons[] = ['key' => 'amount-near', 'label' => 'Kwota w granicy '.max(1, (int) ceil(abs($entryAmount - $amount) * 100 / $amount)).'%'];
        }
        $counterparty = mb_strtoupper(trim((string) $transaction->counterparty_name));
        if ($entry->name && str_contains($haystack, mb_strtoupper($entry->name))) {
            $score += 30;
            $reasons[] = ['key' => 'name', 'label' => 'Nazwa kosztu w opisie przelewu'];
        } elseif ($entry->name && mb_strlen($counterparty) >= 4 && str_contains(mb_strtoupper($entry->name), $counterparty)) {
            $score += 30;
            $reasons[] = ['key' => 'name', 'label' => 'Kontrahent w nazwie kosztu'];
        }
        if ($transaction->category && $entry->category === $transaction->category) {
            $score += 40;
            $reasons[] = ['key' => 'category', 'label' => 'Ta sama kategoria'];
        }

        $concernable = $entry->concernable;
        if ($concernable instanceof \App\Models\Employee) {
            $fullName = mb_strtoupper((string) $concernable->full_name);
            if ($fullName !== '' && str_contains($haystack, $fullName)) {
                $score += 45;
                $reasons[] = ['key' => 'person', 'label' => 'Imię i nazwisko w przelewie'];
            } else {
                foreach (preg_split('/\s+/', $fullName) ?: [] as $part) {
                    if (mb_strlen($part) >= 3 && str_contains($haystack, $part)) {
                        $score += 15;
                        $reasons[] = ['key' => 'person', 'label' => 'Nazwisko w przelewie'];
                        break;
                    }
                }
            }

            if ($counterpartyAccount !== '') {
                foreach ($concernable->bankAccounts ?? [] as $account) {
                    $normalized = \App\Models\EmployeeBankAccount::normalizeAccountNumber((string) $account->account_number);
                    if ($normalized !== '' && (
                        $normalized === $counterpartyAccount
                        || str_ends_with($counterpartyAccount, $normalized)
                        || str_ends_with($normalized, $counterpartyAccount)
                    )) {
                        $score += 60;
                        $reasons[] = ['key' => 'iban', 'label' => 'Rachunek pracownika z kartoteki'];
                        break;
                    }
                }
            }
        }

        $date = $entry->sourceDate();
        if ($date && $transaction->value_date && abs($date->diffInDays($transaction->value_date, false)) <= 5) {
            $score += 10;
            $reasons[] = ['key' => 'date', 'label' => 'Data w ciągu 5 dni'];
        }

        return [
            'score' => $score,
            'confidence' => (int) min(99, 30 + round($score * 0.7)),
            'reasons' => $reasons,
        ];
    }

    /**
     * Zatwierdzony koszt systemowy przekazuje operacji (albo podpozycji) kategorię i „dotyczy”.
     * Pola uzupełnione ręcznie zostają.
     */
    public function inheritClassification(CostLink $link): void
    {
        if ($link->status !== CostLink::STATUS_CONFIRMED || ! $link->cost_entry_id) {
            return;
        }

        $entry = $link->costEntry;
        if (! $entry) {
            return;
        }

        if ($link->bank_transaction_split_id) {
            $split = $link->bankTransactionSplit;
            if (! $split) {
                return;
            }
            $updates = [];
            $leaf = CostTaxonomy::normalizeLeaf($entry->category);
            if (! $split->category && $leaf) {
                $updates['category'] = $leaf;
            }
            if (! $split->concernable_type && $entry->concernable_type && $entry->concernable_id) {
                $updates['concernable_type'] = $entry->concernable_type;
                $updates['concernable_id'] = $entry->concernable_id;
            }
            if ($entry->mpk_type) {
                $updates['mpk_type'] = $entry->mpk_type;
                $updates['mpk_id'] = $entry->mpk_id;
            }
            if ($updates !== []) {
                $split->forceFill($updates)->save();
            }

            return;
        }

        $link->bankTransaction?->absorbClassificationFrom($entry);
    }

    /**
     * Propozycje obciążeń bankowych pod FV / pozycję rejestru.
     *
     * @return Collection<int, BankTransaction>
     */
    public function suggestBankDebitsForInvoice(KsefInvoice $invoice, int $limit = 8): Collection
    {
        $amount = (float) $invoice->gross_amount;
        $date = $invoice->issue_date;
        $from = $date?->copy()->subDays(7);
        $to = $date?->copy()->addDays(21);

        return BankTransaction::query()
            ->with(['activeCostLinks'])
            ->where('company_id', $invoice->company_id)
            ->where('debit_credit', BankTransaction::DEBIT)
            ->when($from && $to, fn ($q) => $q->whereBetween('value_date', [$from->toDateString(), $to->toDateString()]))
            ->where('currency', $invoice->currency ?: 'PLN')
            ->whereBetween('amount', [max(0, $amount - max(1, $amount * 0.05)), $amount + max(1, $amount * 0.05)])
            ->orderByDesc('value_date')
            ->limit(40)
            ->get()
            ->filter(fn (BankTransaction $tx) => $this->remainingAmount($tx) > 0.009)
            ->take($limit)
            ->values();
    }

    /**
     * @return Collection<int, BankTransaction>
     */
    public function suggestBankDebitsForCost(CostEntry $entry, int $limit = 8): Collection
    {
        $amount = $entry->amount();
        if ($amount === null) {
            return collect();
        }
        $currency = $entry->currency() ?: 'PLN';
        $year = $entry->period_year;
        $month = $entry->period_month;

        return BankTransaction::query()
            ->with(['activeCostLinks'])
            ->where('debit_credit', BankTransaction::DEBIT)
            ->where('currency', $currency)
            ->when($entry->company_id, fn ($q) => $q->where('company_id', $entry->company_id))
            ->when($year && $month, function ($q) use ($year, $month) {
                $from = sprintf('%04d-%02d-01', $year, max(1, $month - 1));
                $toMonth = min(12, $month + 1);
                $to = sprintf('%04d-%02d-%02d', $year, $toMonth, cal_days_in_month(CAL_GREGORIAN, $toMonth, $year));
                $q->whereBetween('value_date', [$from, $to]);
            })
            ->whereBetween('amount', [max(0, $amount - max(1, $amount * 0.05)), $amount + max(1, $amount * 0.05)])
            ->orderByDesc('value_date')
            ->limit(40)
            ->get()
            ->filter(fn (BankTransaction $tx) => $this->remainingAmount($tx) > 0.009)
            ->take($limit)
            ->values();
    }

    /**
     * Obciążenia jednego wyciągu pod mapowanie z rejestru kosztów.
     * Bez frazy: najbliższe kwotą, walutą i datą do pozycji. Z frazą: szukanie w tym wyciągu.
     *
     * @return Collection<int, BankTransaction>
     */
    public function debitsOnStatement(int $importId, ?CostEntry $entry, string $term = '', int $limit = 20): Collection
    {
        $query = BankTransaction::query()
            ->with(['activeCostLinks'])
            ->where('bank_statement_import_id', $importId)
            ->where('debit_credit', BankTransaction::DEBIT);

        $term = trim($term);
        if ($term !== '') {
            return $query
                ->where(function ($q) use ($term) {
                    $q->where('information', 'like', '%'.$term.'%')
                        ->orWhere('counterparty_name', 'like', '%'.$term.'%')
                        ->orWhere('counterparty_iban', 'like', '%'.$term.'%')
                        ->orWhere('customer_reference', 'like', '%'.$term.'%')
                        ->orWhere('bank_reference', 'like', '%'.$term.'%');
                    AmountSearch::apply($q, 'amount', $term);
                })
                ->orderByDesc('value_date')
                ->limit($limit)
                ->get();
        }

        $rows = $query->orderByDesc('value_date')->limit(200)->get();
        if ($entry === null || $rows->isEmpty()) {
            return $rows->take($limit)->values();
        }

        $amount = $entry->amount();
        $currency = strtoupper((string) ($entry->currency() ?: ''));
        $date = $entry->sourceDate();

        return $rows
            ->sortByDesc(function (BankTransaction $tx) use ($amount, $currency, $date) {
                $score = 0;
                if ($currency !== '' && strtoupper((string) $tx->currency) === $currency) {
                    $score += 40;
                }
                if ($amount !== null && (float) $tx->amount > 0) {
                    $delta = abs((float) $tx->amount - $amount) / max($amount, 1);
                    $score += (int) max(0, 40 - ($delta * 80));
                }
                if ($date && $tx->value_date) {
                    $days = abs((int) $tx->value_date->diffInDays($date));
                    $score += (int) max(0, 20 - min(20, $days));
                }
                if ($this->remainingAmount($tx) > 0.009) {
                    $score += 10;
                }

                return $score;
            })
            ->take($limit)
            ->values();
    }

    /**
     * Snapshot postępu spinania.
     *
     * bank_with_document = KSeF link LUB plik FV na przelewie
     * bank_with_system   = aktywny link do CostEntry (kontekst, nie P&L)
     * bank_classified    = przelew ma kategorię P&L (lub jest poza P&L)
     * bank_with_category = alias historyczny = bank_with_system
     *
     * @return array<string, int>
     */
    public function progressSnapshot(?int $companyId = null): array
    {
        $bankBase = BankTransaction::query()
            ->where('debit_credit', BankTransaction::DEBIT)
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId));

        $bankIds = (clone $bankBase)->pluck('id');
        $bankTotal = $bankIds->count();
        $withKsefIds = collect();
        $withSysIds = collect();

        if ($bankIds->isNotEmpty()) {
            $withKsefIds = CostLink::query()
                ->whereIn('bank_transaction_id', $bankIds)
                ->where('status', '!=', CostLink::STATUS_REJECTED)
                ->whereNotNull('ksef_invoice_id')
                ->distinct()
                ->pluck('bank_transaction_id');

            $withSysIds = CostLink::query()
                ->whereIn('bank_transaction_id', $bankIds)
                ->where('status', '!=', CostLink::STATUS_REJECTED)
                ->whereNotNull('cost_entry_id')
                ->distinct()
                ->pluck('bank_transaction_id');
        }

        $withFileIds = (clone $bankBase)
            ->whereNotNull('invoice_path')
            ->where('invoice_path', '!=', '')
            ->pluck('id');

        $withDocIds = $withKsefIds->merge($withFileIds)->unique();
        $classified = (clone $bankBase)
            ->where(function ($q) {
                $q->where('financially_irrelevant', true)
                    ->orWhere(fn ($c) => $c->whereNotNull('category')->where('category', '!=', ''));
            })
            ->count();

        $withDoc = $withDocIds->count();
        $withSys = $withSysIds->count();
        $unclassified = max(0, $bankTotal - $classified);

        $ksefBase = KsefInvoice::query()->when($companyId, fn ($q) => $q->where('company_id', $companyId));
        $ksefTotal = (clone $ksefBase)->count();
        $ksefLinked = (clone $ksefBase)->whereHas('costLinks', fn ($q) => $q->where('status', '!=', CostLink::STATUS_REJECTED))->count();

        $costBase = CostEntry::query()
            ->where('financially_irrelevant', false)
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId));
        $costTotal = (clone $costBase)->count();
        $costLinked = (clone $costBase)->whereHas('costLinks', fn ($q) => $q->where('status', '!=', CostLink::STATUS_REJECTED))->count();

        $ksefOpen = max(0, $ksefTotal - $ksefLinked);
        $costOpen = max(0, $costTotal - $costLinked);

        return [
            'bank_total' => $bankTotal,
            'bank_unmatched' => 0,
            'bank_partial' => 0,
            'bank_matched' => $withSys,
            'bank_complete' => $withSys,
            'bank_incomplete' => max(0, $bankTotal - $withSys),
            'bank_with_document' => $withDoc,
            'bank_with_system' => $withSys,
            'bank_with_category' => $withSys,
            'bank_classified' => $classified,
            'bank_without_document' => max(0, $bankTotal - $withDoc),
            'bank_without_category' => max(0, $bankTotal - $withSys),
            'bank_without_system' => max(0, $bankTotal - $withSys),
            'bank_unclassified' => $unclassified,
            'ksef_total' => $ksefTotal,
            'ksef_open' => $ksefOpen,
            'ksef_linked' => $ksefLinked,
            'cost_total' => $costTotal,
            'cost_open' => $costOpen,
            'cost_linked' => $costLinked,
            'work_open' => $unclassified + $ksefOpen + $costOpen,
        ];
    }

    private function axisRemaining(
        BankTransaction $transaction,
        ?BankTransactionSplit $split,
        ?KsefInvoice $invoice,
        ?CostEntry $costEntry,
    ): float {
        $axes = match (true) {
            $invoice && ! $costEntry => ['ksef'],
            $costEntry && ! $invoice => ['cost'],
            default => ['cost', 'ksef'],
        };
        $remaining = null;
        foreach ($axes as $axis) {
            $onTransaction = $this->remainingOnAxis($transaction, $axis);
            $available = $split
                ? min($this->remainingOnAxis($split, $axis), $onTransaction)
                : $onTransaction;
            $remaining = $remaining === null ? $available : min($remaining, $available);
        }

        return (float) $remaining;
    }

    private function remainingOnAxis(BankTransaction|BankTransactionSplit $target, string $axis): float
    {
        $column = $axis === 'ksef' ? 'ksef_invoice_id' : 'cost_entry_id';
        $used = round((float) $target->costLinks()
            ->where('status', '!=', CostLink::STATUS_REJECTED)
            ->whereNotNull($column)
            ->sum('amount'), 2);

        return round(max(0, (float) $target->amount - $used), 2);
    }

    private function defaultAmount(
        BankTransaction $transaction,
        ?KsefInvoice $invoice,
        ?CostEntry $costEntry,
        ?BankTransactionSplit $split = null,
    ): float {
        $remaining = $this->axisRemaining($transaction, $split, $invoice, $costEntry);

        if ($invoice) {
            $gross = abs((float) $invoice->gross_amount);
            // Brak/zerowe brutto w KSeF nie może zabić kwoty linku — bierzemy wolne z banku.
            if ($gross <= 0.009) {
                return $remaining;
            }

            return min($remaining, $gross);
        }
        if ($costEntry && $costEntry->amount() !== null) {
            $costAmount = abs((float) $costEntry->amount());
            if ($costAmount <= 0.009) {
                return $remaining;
            }

            return min($remaining, $costAmount);
        }

        return $remaining;
    }
}
