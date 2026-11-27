<?php

namespace App\Livewire;

use App\Models\BankTransaction;
use App\Models\BankTransactionSplit;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\KsefInvoice;
use App\Services\CostMatchingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Hub dopasowań — trzy kolejki (bank / KSeF / system), wspólna tabela CostLink.
 */
class CostMatchingBoard extends Component
{
    use WithPagination;

    #[Url(as: 'mode', except: 'bank')]
    public string $mode = 'bank';

    #[Url(as: 'company', except: '')]
    public string $companyFilter = '';

    #[Url(as: 'coverage', except: 'need_class')]
    public string $coverageFilter = 'need_class';

    #[Url(except: '')]
    public string $search = '';

    #[Url(as: 'tx', except: '')]
    public string $selectedId = '';

    /** Podpozycja (dziecko) — wymagana gdy operacja jest podzielona. */
    #[Url(as: 'split', except: '')]
    public string $selectedSplitId = '';

    #[Url(as: 'ksef', except: '')]
    public string $selectedKsefId = '';

    #[Url(as: 'cost', except: '')]
    public string $selectedCostId = '';

    public string $ksefSearch = '';

    public string $costSearch = '';

    public string $bankSearch = '';

    public string $linkAmount = '';

    public string $linkNotes = '';

    public bool $confirmOnCreate = true;

    public bool $browseAllKsef = false;

    public bool $browseAllCosts = false;

    public bool $browseAllBanks = false;

    public ?int $attachToLinkId = null;

    public function mount(): void
    {
        if ($this->companyFilter === '' && request()->filled('company')) {
            $this->companyFilter = (string) request('company');
        }
        if (! in_array($this->mode, ['bank', 'ksef', 'system'], true)) {
            $this->mode = 'bank';
        }
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['companyFilter', 'coverageFilter', 'search', 'mode'], true)) {
            $this->resetPage();
        }
    }

    public function updatedMode(): void
    {
        $this->clearSelection();
        $this->coverageFilter = $this->mode === 'bank' ? 'need_class' : 'open';
        $this->search = '';
        $this->resetPage();
    }

    public function setMode(string $mode): void
    {
        if (! in_array($mode, ['bank', 'ksef', 'system'], true)) {
            return;
        }
        $this->mode = $mode;
        $this->updatedMode();
    }

    public function selectTransaction(int $id): void
    {
        $this->selectedId = (string) $id;
        $this->selectedSplitId = '';
        $this->selectedKsefId = '';
        $this->selectedCostId = '';
        $this->resetComposer();

        // Domyślnie cała operacja (rodzic) — podpozycja P&L jest opcjonalna przy linku.
    }

    public function selectSplit(int $splitId): void
    {
        abort_if($this->selectedId === '', 404);
        $split = BankTransactionSplit::query()->findOrFail($splitId);
        abort_unless((int) $split->bank_transaction_id === (int) $this->selectedId, 404);
        $this->selectedSplitId = (string) $splitId;
        $this->resetComposer();
    }

    public function selectParentScope(): void
    {
        abort_if($this->selectedId === '', 404);
        $this->selectedSplitId = '';
        $this->resetComposer();
    }

    public function selectInvoice(int $id): void
    {
        $this->selectedKsefId = (string) $id;
        $this->selectedId = '';
        $this->selectedSplitId = '';
        $this->selectedCostId = '';
        $this->resetComposer();
    }

    public function selectCostEntry(int $id): void
    {
        $this->selectedCostId = (string) $id;
        $this->selectedId = '';
        $this->selectedSplitId = '';
        $this->selectedKsefId = '';
        $this->resetComposer();
    }

    public function clearSelection(): void
    {
        $this->selectedId = '';
        $this->selectedSplitId = '';
        $this->selectedKsefId = '';
        $this->selectedCostId = '';
        $this->attachToLinkId = null;
    }

    public function showAllKsef(): void
    {
        $this->browseAllKsef = true;
        $this->ksefSearch = '';
    }

    public function showAllCosts(): void
    {
        $this->browseAllCosts = true;
        $this->costSearch = '';
    }

    public function showAllBanks(): void
    {
        $this->browseAllBanks = true;
        $this->bankSearch = '';
    }

    public function useSuggestionsKsef(): void
    {
        $this->browseAllKsef = false;
        $this->ksefSearch = '';
    }

    public function useSuggestionsCosts(): void
    {
        $this->browseAllCosts = false;
        $this->costSearch = '';
    }

    public function useSuggestionsBanks(): void
    {
        $this->browseAllBanks = false;
        $this->bankSearch = '';
    }

    public function startAttachToLink(int $linkId): void
    {
        $this->assertCanUpdate();
        $link = CostLink::query()->findOrFail($linkId);
        if ($this->mode === 'bank') {
            abort_unless((int) $link->bank_transaction_id === (int) $this->selectedId, 404);
        } elseif ($this->mode === 'ksef') {
            abort_unless((int) $link->ksef_invoice_id === (int) $this->selectedKsefId, 404);
        } else {
            abort_unless((int) $link->cost_entry_id === (int) $this->selectedCostId, 404);
        }
        $this->attachToLinkId = $link->id;
        $this->resetErrorBag();
    }

    public function cancelAttachToLink(): void
    {
        $this->attachToLinkId = null;
    }

    public function linkInvoice(int $invoiceId, CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        $invoice = KsefInvoice::query()->findOrFail($invoiceId);

        try {
            if ($this->attachToLinkId) {
                $link = CostLink::query()->findOrFail($this->attachToLinkId);
                $this->assertLinkBelongsToSelection($link);
                $matching->attachMissing($link, $invoice, null);
                $this->attachToLinkId = null;
                session()->flash('match_ok', 'Dodano dokument do powiązania.');
            } else {
                $transaction = $this->selectedTransaction();
                $matching->link(
                    $transaction,
                    $invoice,
                    null,
                    $this->parsedAmount(),
                    auth()->user(),
                    $this->browseAllKsef || $this->ksefSearch !== '' ? 'manual' : 'suggestion',
                    $this->linkNotes !== '' ? $this->linkNotes : null,
                    $this->confirmOnCreate,
                    $this->selectedSplit(),
                );
                session()->flash('match_ok', 'Powiązano dokument KSeF.');
            }
        } catch (ValidationException $e) {
            $this->pushValidationErrors($e);

            return;
        }

        $this->linkAmount = '';
        $this->linkNotes = '';
    }

    public function linkCost(int $costEntryId, CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        $entry = CostEntry::query()->findOrFail($costEntryId);

        try {
            if ($this->attachToLinkId) {
                $link = CostLink::query()->findOrFail($this->attachToLinkId);
                $this->assertLinkBelongsToSelection($link);
                $matching->attachMissing($link, null, $entry);
                $this->attachToLinkId = null;
                session()->flash('match_ok', 'Dodano kontekst systemowy do powiązania.');
            } else {
                $transaction = $this->selectedTransaction();
                $matching->link(
                    $transaction,
                    null,
                    $entry,
                    $this->parsedAmount(),
                    auth()->user(),
                    'manual',
                    $this->linkNotes !== '' ? $this->linkNotes : null,
                    $this->confirmOnCreate,
                    $this->selectedSplit(),
                );
                session()->flash('match_ok', 'Powiązano kontekst systemowy.');
            }
        } catch (ValidationException $e) {
            $this->pushValidationErrors($e);

            return;
        }

        $this->linkAmount = '';
        $this->linkNotes = '';
    }

    /** Kolejka KSeF: spinanie FV z wybranym obciążeniem bankowym. */
    public function linkInvoiceToBank(int $bankTransactionId, CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        abort_if($this->selectedKsefId === '', 404);
        $invoice = KsefInvoice::query()->findOrFail((int) $this->selectedKsefId);
        $transaction = BankTransaction::query()->findOrFail($bankTransactionId);

        try {
            $matching->link(
                $transaction,
                $invoice,
                null,
                null,
                auth()->user(),
                'suggestion',
                $this->linkNotes !== '' ? $this->linkNotes : null,
                $this->confirmOnCreate,
            );
            session()->flash('match_ok', 'Fakturę spięto z operacją bankową.');
        } catch (ValidationException $e) {
            $this->pushValidationErrors($e);
        }
    }

    /** Kolejka system: spinanie CostEntry z wybranym obciążeniem. */
    public function linkCostToBank(int $bankTransactionId, CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        abort_if($this->selectedCostId === '', 404);
        $entry = CostEntry::query()->findOrFail((int) $this->selectedCostId);
        $transaction = BankTransaction::query()->findOrFail($bankTransactionId);

        try {
            $matching->link(
                $transaction,
                null,
                $entry,
                null,
                auth()->user(),
                'suggestion',
                $this->linkNotes !== '' ? $this->linkNotes : null,
                $this->confirmOnCreate,
            );
            session()->flash('match_ok', 'Koszt spięto z operacją bankową.');
        } catch (ValidationException $e) {
            $this->pushValidationErrors($e);
        }
    }

    public function openBankHub(int $bankTransactionId): void
    {
        $this->mode = 'bank';
        $this->coverageFilter = 'all';
        $this->selectTransaction($bankTransactionId);
    }

    public function confirmLink(int $linkId, CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        $link = CostLink::query()->findOrFail($linkId);
        $matching->confirm($link, auth()->user());
    }

    public function rejectLink(int $linkId, CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        $link = CostLink::query()->findOrFail($linkId);
        $matching->reject($link, auth()->user());
        if ($this->attachToLinkId === $linkId) {
            $this->attachToLinkId = null;
        }
    }

    public function deleteLink(int $linkId, CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        $link = CostLink::query()->findOrFail($linkId);
        if ($this->mode === 'bank') {
            abort_unless((int) $link->bank_transaction_id === (int) $this->selectedId, 404);
        } elseif ($this->mode === 'ksef') {
            abort_unless((int) $link->ksef_invoice_id === (int) $this->selectedKsefId, 404);
        } else {
            abort_unless((int) $link->cost_entry_id === (int) $this->selectedCostId, 404);
        }
        $matching->delete($link);
        if ($this->attachToLinkId === $linkId) {
            $this->attachToLinkId = null;
        }
        $this->linkAmount = '';
        session()->flash('match_ok', 'Usunięto powiązanie.');
    }

    public function paginationView(): string
    {
        return 'vendor.livewire.simple-pagination';
    }

    public function render(CostMatchingService $matching)
    {
        $companyId = $this->companyFilter !== '' ? (int) $this->companyFilter : null;
        $progress = $matching->progressSnapshot($companyId);

        $items = match ($this->mode) {
            'ksef' => $this->filteredInvoices(),
            'system' => $this->filteredCosts(),
            default => $this->filteredBankQuery()
                ->with(['company:id,name', 'bankAccount:id,name,iban', 'activeCostLinks', 'splits'])
                ->orderByDesc('value_date')
                ->orderByDesc('id')
                ->paginate(20),
        };

        $selected = null;
        $selectedInvoice = null;
        $selectedCost = null;
        $suggestionsInvoices = collect();
        $suggestionsCosts = collect();
        $suggestionsBanks = collect();
        $searchInvoices = collect();
        $searchCosts = collect();
        $searchBanks = collect();
        $allInvoices = collect();
        $allCosts = collect();
        $allBanks = collect();
        $remaining = null;
        $attachLink = null;

        if ($this->mode === 'bank' && $this->selectedId !== '') {
            $selected = BankTransaction::query()
                ->with([
                    'company:id,name',
                    'bankAccount:id,name,iban,account_identification',
                    'splits',
                    'costLinks' => fn ($q) => $q->with([
                        'ksefInvoice:id,invoice_number,seller_name,seller_nip,gross_amount,currency,issue_date',
                        'costEntry:id,name,source_type,company_id,period_year,period_month',
                        'costEntry.source',
                        'bankTransactionSplit',
                    ])->latest('id'),
                ])
                ->find($this->selectedId);

            if ($selected) {
                $split = $this->selectedSplitId !== ''
                    ? $selected->splits->firstWhere('id', (int) $this->selectedSplitId)
                    : null;
                $remaining = $split
                    ? $matching->remainingAmountForSplit($split)
                    : $matching->remainingAmount($selected);
                if ($this->linkAmount === '' && $remaining > 0.009) {
                    $this->linkAmount = number_format($remaining, 2, '.', '');
                }
                $suggestionsInvoices = $matching->suggestInvoices($selected);
                $suggestionsCosts = $matching->suggestCosts($selected);
                $searchInvoices = $this->searchInvoices($selected);
                $searchCosts = $this->searchCosts($selected);
                if ($this->browseAllKsef) {
                    $allInvoices = $this->browseInvoices($selected);
                }
                if ($this->browseAllCosts) {
                    $allCosts = $this->browseCosts($selected);
                }
                if ($this->attachToLinkId) {
                    $attachLink = $selected->costLinks->firstWhere('id', $this->attachToLinkId);
                    if (! $attachLink) {
                        $this->attachToLinkId = null;
                    }
                }
            }
        }

        if ($this->mode === 'ksef' && $this->selectedKsefId !== '') {
            $selectedInvoice = KsefInvoice::query()
                ->with([
                    'company:id,name',
                    'costLinks' => fn ($q) => $q->with([
                        'bankTransaction',
                        'costEntry:id,name,source_type,period_year,period_month',
                        'costEntry.source',
                    ])->latest('id'),
                ])
                ->find($this->selectedKsefId);

            if ($selectedInvoice) {
                $suggestionsBanks = $matching->suggestBankDebitsForInvoice($selectedInvoice);
                $searchBanks = $this->searchBanksForCompany((int) $selectedInvoice->company_id);
                if ($this->browseAllBanks) {
                    $allBanks = $this->browseBanksForCompany((int) $selectedInvoice->company_id);
                }
                $incomplete = $selectedInvoice->costLinks
                    ->where('status', '!=', CostLink::STATUS_REJECTED)
                    ->first(fn (CostLink $l) => ! $l->cost_entry_id);
                if ($incomplete) {
                    $suggestionsCosts = $this->browseCostsForCompany((int) $selectedInvoice->company_id);
                }
                if ($this->attachToLinkId) {
                    $attachLink = $selectedInvoice->costLinks->firstWhere('id', $this->attachToLinkId);
                    if (! $attachLink) {
                        $this->attachToLinkId = null;
                    }
                }
            }
        }

        if ($this->mode === 'system' && $this->selectedCostId !== '') {
            $selectedCost = CostEntry::query()
                ->with([
                    'company:id,name',
                    'source',
                    'costLinks' => fn ($q) => $q->with([
                        'bankTransaction',
                        'ksefInvoice:id,invoice_number,seller_name,gross_amount,currency,issue_date',
                    ])->latest('id'),
                ])
                ->find($this->selectedCostId);

            if ($selectedCost) {
                $suggestionsBanks = $matching->suggestBankDebitsForCost($selectedCost);
                $companyIdForCost = (int) ($selectedCost->company_id ?: 0);
                if ($companyIdForCost > 0) {
                    $searchBanks = $this->searchBanksForCompany($companyIdForCost);
                    if ($this->browseAllBanks) {
                        $allBanks = $this->browseBanksForCompany($companyIdForCost);
                    }
                    $incomplete = $selectedCost->costLinks
                        ->where('status', '!=', CostLink::STATUS_REJECTED)
                        ->first(fn (CostLink $l) => ! $l->ksef_invoice_id);
                    if ($incomplete) {
                        $suggestionsInvoices = $this->browseInvoicesForCompany($companyIdForCost);
                    }
                }
                if ($this->attachToLinkId) {
                    $attachLink = $selectedCost->costLinks->firstWhere('id', $this->attachToLinkId);
                    if (! $attachLink) {
                        $this->attachToLinkId = null;
                    }
                }
            }
        }

        return view('livewire.cost-matching-board', [
            'items' => $items,
            'selected' => $selected,
            'selectedInvoice' => $selectedInvoice,
            'selectedCost' => $selectedCost,
            'remaining' => $remaining,
            'suggestionsInvoices' => $suggestionsInvoices,
            'suggestionsCosts' => $suggestionsCosts,
            'suggestionsBanks' => $suggestionsBanks,
            'searchInvoices' => $searchInvoices,
            'searchCosts' => $searchCosts,
            'searchBanks' => $searchBanks,
            'allInvoices' => $allInvoices,
            'allCosts' => $allCosts,
            'allBanks' => $allBanks,
            'attachLink' => $attachLink,
            'matching' => $matching,
            'progress' => $progress,
            'companies' => Company::query()
                ->where(function (Builder $q) {
                    $q->whereHas('bankTransactions')
                        ->orWhereHas('ksefInvoices');
                })
                ->orderBy('name')
                ->get(['id', 'name']),
            'canUpdate' => $this->canUpdate(),
        ]);
    }

    private function resetComposer(): void
    {
        $this->linkAmount = '';
        $this->linkNotes = '';
        $this->ksefSearch = '';
        $this->costSearch = '';
        $this->bankSearch = '';
        $this->browseAllKsef = false;
        $this->browseAllCosts = false;
        $this->browseAllBanks = false;
        $this->attachToLinkId = null;
        $this->resetErrorBag();
    }

    private function filteredBankQuery(): Builder
    {
        $activeLink = fn ($q) => $q->where('status', '!=', CostLink::STATUS_REJECTED);

        $query = BankTransaction::query()
            ->where('debit_credit', BankTransaction::DEBIT)
            ->when($this->companyFilter !== '', fn (Builder $q) => $q->where('company_id', (int) $this->companyFilter))
            ->when($this->search !== '', function (Builder $q) {
                $term = '%'.$this->search.'%';
                $q->where(function (Builder $inner) use ($term) {
                    $inner->where('information', 'like', $term)
                        ->orWhere('counterparty_name', 'like', $term)
                        ->orWhere('counterparty_iban', 'like', $term)
                        ->orWhere('bank_reference', 'like', $term);
                });
            });

        $hasKsef = fn ($q) => $q->where($activeLink)->whereNotNull('ksef_invoice_id');
        $hasSys = fn ($q) => $q->where($activeLink)->whereNotNull('cost_entry_id');
        $hasFile = fn ($q) => $q->whereNotNull('invoice_path')->where('invoice_path', '!=', '');
        $classified = fn ($q) => $q->where(function (Builder $inner) {
            $inner->where('financially_irrelevant', true)
                ->orWhere(fn (Builder $c) => $c->whereNotNull('category')->where('category', '!=', ''));
        });

        return match ($this->coverageFilter) {
            // Brak dokumentu: ani KSeF, ani plik FV na przelewie.
            'need_doc' => $query
                ->whereDoesntHave('costLinks', $hasKsef)
                ->where(fn (Builder $q) => $q->whereNull('invoice_path')->orWhere('invoice_path', '')),
            // Brak kontekstu systemowego (CostEntry) — legacy key need_cat.
            'need_cat', 'need_sys' => $query->whereDoesntHave('costLinks', $hasSys),
            // Brak klasyfikacji P&L na samym przelewie.
            'need_class' => $query->where(fn (Builder $q) => $q->where('financially_irrelevant', false)
                ->where(fn (Builder $c) => $c->whereNull('category')->orWhere('category', ''))),
            'matched', 'complete' => $query->where($classified)->where(function (Builder $q) use ($hasKsef, $hasFile) {
                $q->whereHas('costLinks', $hasKsef)->orWhere($hasFile);
            }),
            'all' => $query,
            // Otwarte: brak FV/pliku, brak systemu albo brak klasyfikacji P&L.
            default => $query->where(function (Builder $q) use ($hasKsef, $hasSys) {
                $q->where(fn (Builder $inner) => $inner->whereDoesntHave('costLinks', $hasKsef)
                    ->where(fn (Builder $f) => $f->whereNull('invoice_path')->orWhere('invoice_path', '')))
                    ->orWhereDoesntHave('costLinks', $hasSys)
                    ->orWhere(fn (Builder $c) => $c->where('financially_irrelevant', false)
                        ->where(fn (Builder $x) => $x->whereNull('category')->orWhere('category', '')));
            }),
        };
    }

    private function filteredInvoices()
    {
        $query = KsefInvoice::query()
            ->with(['company:id,name'])
            ->withCount([
                'costLinks as active_links_count' => fn ($q) => $q->where('status', '!=', CostLink::STATUS_REJECTED),
            ])
            ->when($this->companyFilter !== '', fn (Builder $q) => $q->where('company_id', (int) $this->companyFilter))
            ->when($this->search !== '', function (Builder $q) {
                $term = '%'.$this->search.'%';
                $q->where(function (Builder $inner) use ($term) {
                    $inner->where('invoice_number', 'like', $term)
                        ->orWhere('seller_name', 'like', $term)
                        ->orWhere('seller_nip', 'like', $term)
                        ->orWhere('ksef_number', 'like', $term);
                });
            });

        $query = match ($this->coverageFilter) {
            'matched' => $query->whereHas('costLinks', fn ($q) => $q->where('status', '!=', CostLink::STATUS_REJECTED)),
            'all' => $query,
            default => $query->whereDoesntHave('costLinks', fn ($q) => $q->where('status', '!=', CostLink::STATUS_REJECTED)),
        };

        return $query->orderByDesc('issue_date')->orderByDesc('id')->paginate(20);
    }

    private function filteredCosts()
    {
        $query = CostEntry::query()
            ->with(['company:id,name', 'source'])
            ->withCount([
                'costLinks as active_links_count' => fn ($q) => $q->where('status', '!=', CostLink::STATUS_REJECTED),
            ])
            ->where('financially_irrelevant', false)
            ->when($this->companyFilter !== '', fn (Builder $q) => $q->where('company_id', (int) $this->companyFilter))
            ->when($this->search !== '', function (Builder $q) {
                $term = '%'.$this->search.'%';
                $q->where(function (Builder $inner) use ($term) {
                    $inner->where('name', 'like', $term)->orWhere('comment', 'like', $term);
                });
            });

        $query = match ($this->coverageFilter) {
            'matched' => $query->whereHas('costLinks', fn ($q) => $q->where('status', '!=', CostLink::STATUS_REJECTED)),
            'all' => $query,
            default => $query->whereDoesntHave('costLinks', fn ($q) => $q->where('status', '!=', CostLink::STATUS_REJECTED)),
        };

        return $query->orderByDesc('id')->paginate(20);
    }

    private function pushValidationErrors(ValidationException $e): void
    {
        foreach ($e->errors() as $key => $messages) {
            foreach ($messages as $message) {
                $this->addError($key, $message);
            }
        }
    }

    private function selectedTransaction(): BankTransaction
    {
        abort_if($this->selectedId === '', 404);

        return BankTransaction::query()->with('splits')->findOrFail((int) $this->selectedId);
    }

    private function selectedSplit(): ?BankTransactionSplit
    {
        if ($this->selectedSplitId === '' || ! ctype_digit($this->selectedSplitId)) {
            return null;
        }

        $split = BankTransactionSplit::query()->find((int) $this->selectedSplitId);
        if (! $split || (int) $split->bank_transaction_id !== (int) $this->selectedId) {
            return null;
        }

        return $split;
    }

    private function assertLinkBelongsToSelection(CostLink $link): void
    {
        if ($this->mode === 'bank') {
            abort_unless((int) $link->bank_transaction_id === (int) $this->selectedId, 404);
        } elseif ($this->mode === 'ksef') {
            abort_unless((int) $link->ksef_invoice_id === (int) $this->selectedKsefId, 404);
        } else {
            abort_unless((int) $link->cost_entry_id === (int) $this->selectedCostId, 404);
        }
    }

    private function parsedAmount(): ?float
    {
        if ($this->linkAmount === '') {
            return null;
        }
        $normalized = str_replace([' ', ','], ['', '.'], $this->linkAmount);

        return is_numeric($normalized) ? (float) $normalized : null;
    }

    private function searchInvoices(BankTransaction $transaction)
    {
        $term = trim($this->ksefSearch);
        if (strlen($term) < 2) {
            return collect();
        }

        return KsefInvoice::query()
            ->where('company_id', $transaction->company_id)
            ->where(function (Builder $q) use ($term) {
                $like = '%'.$term.'%';
                $q->where('invoice_number', 'like', $like)
                    ->orWhere('seller_name', 'like', $like)
                    ->orWhere('seller_nip', 'like', $like)
                    ->orWhere('ksef_number', 'like', $like);
            })
            ->orderByDesc('issue_date')
            ->limit(12)
            ->get();
    }

    private function searchCosts(BankTransaction $transaction)
    {
        $term = trim($this->costSearch);
        if (strlen($term) < 2) {
            return collect();
        }

        return CostEntry::query()
            ->with('source')
            ->where(function (Builder $q) use ($transaction) {
                $q->where('company_id', $transaction->company_id)->orWhereNull('company_id');
            })
            ->where(function (Builder $q) use ($term) {
                $like = '%'.$term.'%';
                $q->where('name', 'like', $like)->orWhere('comment', 'like', $like);
            })
            ->orderByDesc('id')
            ->limit(12)
            ->get();
    }

    private function browseInvoices(BankTransaction $transaction)
    {
        return $this->browseInvoicesForCompany((int) $transaction->company_id);
    }

    private function browseCosts(BankTransaction $transaction)
    {
        return $this->browseCostsForCompany((int) $transaction->company_id);
    }

    private function browseInvoicesForCompany(int $companyId)
    {
        return KsefInvoice::query()
            ->where('company_id', $companyId)
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->limit(40)
            ->get();
    }

    private function browseCostsForCompany(int $companyId)
    {
        return CostEntry::query()
            ->with('source')
            ->where(function (Builder $q) use ($companyId) {
                $q->where('company_id', $companyId)->orWhereNull('company_id');
            })
            ->where('financially_irrelevant', false)
            ->orderByDesc('id')
            ->limit(40)
            ->get();
    }

    private function searchBanksForCompany(int $companyId)
    {
        $term = trim($this->bankSearch);
        if (strlen($term) < 2) {
            return collect();
        }
        $like = '%'.$term.'%';

        return BankTransaction::query()
            ->with('activeCostLinks')
            ->where('company_id', $companyId)
            ->where('debit_credit', BankTransaction::DEBIT)
            ->where(function (Builder $q) use ($like) {
                $q->where('information', 'like', $like)
                    ->orWhere('counterparty_name', 'like', $like)
                    ->orWhere('bank_reference', 'like', $like);
            })
            ->orderByDesc('value_date')
            ->limit(12)
            ->get();
    }

    private function browseBanksForCompany(int $companyId)
    {
        return BankTransaction::query()
            ->with('activeCostLinks')
            ->where('company_id', $companyId)
            ->where('debit_credit', BankTransaction::DEBIT)
            ->orderByDesc('value_date')
            ->limit(40)
            ->get();
    }

    private function canUpdate(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasPermission('cost-links.update');
    }

    private function assertCanUpdate(): void
    {
        abort_unless($this->canUpdate(), 403);
    }
}
