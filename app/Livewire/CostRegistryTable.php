<?php

namespace App\Livewire;

use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\CostPaymentBatch;
use App\Models\KsefInvoice;
use App\Services\CostMatchingService;
use App\Support\CostRegistryListing;
use App\Support\CostTaxonomy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Rejestr kosztów systemowych — kontekst do matchingu (nazwa, kategoria, dotyczy, kwota).
 *
 * Tag kategorii / „dotyczy” pochodzi ze źródła (read-only na liście).
 * P&L (istotność, FV, spółka z konta, data cash) siedzi na bank_transactions.
 */
class CostRegistryTable extends Component
{
    use WithPagination;

    /** Wartość filtra spółki oznaczająca pozycje bez przypisanej spółki. */
    public const COMPANY_NONE = CostRegistryListing::COMPANY_NONE;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $sourceTypeFilter = '';

    #[Url(except: '')]
    public string $categoryGroupFilter = '';

    #[Url(except: '')]
    public string $categoryFilter = '';

    #[Url(except: '')]
    public string $companyFilter = '';

    #[Url(except: '')]
    public string $yearFilter = '';

    #[Url(except: '')]
    public string $monthFilter = '';

    #[Url(except: '')]
    public string $irrelevantFilter = '';

    #[Url(except: '')]
    public string $currencyFilter = '';

    /** Wyciąg, z którego mapujemy operacje do pozycji rejestru. */
    #[Url(as: 'statement', except: '')]
    public string $statementFilter = '';

    public ?int $bankPickerFor = null;

    public string $bankPickerSearch = '';

    public ?int $ksefPickerFor = null;

    public string $ksefPickerSearch = '';

    public string $ksefAmountMin = '';

    public string $ksefAmountMax = '';

    public int $ksefAmountCap = 10000;

    public bool $ksefOnlyFree = true;

    #[Url(except: '')]
    public string $attachmentFilter = '';

    #[Url(except: 'period')]
    public string $sortField = 'period';

    #[Url(except: 'desc')]
    public string $sortDirection = 'desc';

    /**
     * Edytowalne pola pozycji z bieżącej strony.
     * `period` to "RRRR-MM" — jeden select zamiast pary rok/miesiąc.
     *
     * @var array<int, array{name: string, company_id: string, period: string, comment: string, category: string, category_group: string}>
     */
    public array $rows = [];

    /**
     * Zaznaczenie do scalenia w przelew ZX (nie idzie do URL).
     *
     * @var list<int|string>
     */
    public array $selectedIds = [];

    public bool $showDraft = false;

    /**
     * Picker kategorii / „dotyczy” tylko dla draftu (nowy koszt ręczny).
     * Istniejące pozycje mają tagi ze źródła — read-only.
     */
    public ?string $categoryPickerFor = null;

    public ?string $concernablePickerFor = null;

    public string $concernablePickerType = 'project';

    public string $concernableSearch = '';

    /** @var array{name: string, amount: string, currency: string, category_group: string, category: string, company_id: string, period: string, comment: string, concernable_type: string, concernable_id: string} */
    public array $draft = [
        'name' => '',
        'amount' => '',
        'currency' => 'PLN',
        'category_group' => 'other',
        'category' => CostTaxonomy::UNCATEGORIZED,
        'company_id' => '',
        'period' => '',
        'comment' => '',
        'concernable_type' => '',
        'concernable_id' => '',
        'concerns' => [],
    ];

    public function updating(string $property): void
    {
        if (str_ends_with($property, 'Filter') || $property === 'search') {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search',
            'sourceTypeFilter',
            'categoryGroupFilter',
            'categoryFilter',
            'yearFilter',
            'monthFilter',
            'currencyFilter',
            'statementFilter',
        ]);
        $this->companyFilter = '';
        $this->irrelevantFilter = '';
        $this->attachmentFilter = '';
        $this->resetPage();
    }

    public function hasActiveFilters(): bool
    {
        return $this->search !== ''
            || $this->sourceTypeFilter !== ''
            || $this->categoryGroupFilter !== ''
            || $this->categoryFilter !== ''
            || $this->yearFilter !== ''
            || $this->monthFilter !== ''
            || $this->statementFilter !== ''
            || $this->currencyFilter !== '';
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, ['name', 'period', 'category', 'source_type', 'company'], true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = $field === 'period' ? 'desc' : 'asc';
        }

        $this->resetPage();
    }

    public function paginationView(): string
    {
        return 'vendor.livewire.simple-pagination';
    }

    // ── Edycja inline ────────────────────────────────────────────────────────

    /**
     * Zapis pojedynczego pola wiersza (hook Livewire dla `rows.{id}.{field}`).
     */
    public function updatedRows(mixed $value, string $key): void
    {
        $this->ensureCanUpdate();

        [$id, $field] = array_pad(explode('.', $key, 2), 2, null);
        if (! ctype_digit((string) $id) || $field === null) {
            return;
        }

        $entry = CostEntry::query()->findOrFail((int) $id);
        $value = is_string($value) ? trim($value) : $value;

        switch ($field) {
            case 'name':
                $this->validateInline("rows.{$id}.name", ['required', 'string', 'max:255'], 'nazwa');
                $entry->update(['name' => $value]);
                break;

            case 'comment':
                $this->validateInline("rows.{$id}.comment", ['nullable', 'string', 'max:5000'], 'komentarz');
                $entry->update(['comment' => $value === '' || $value === null ? null : $value]);
                break;

            default:
                return;
        }

        $this->dispatch('cost-registry-saved', id: (int) $id, field: $field);
    }

    public function openCategoryPicker(string $for): void
    {
        $this->ensureCanUpdate();
        abort_unless($for === 'draft' && $this->showDraft, 403);
        $this->concernablePickerFor = null;
        $this->categoryPickerFor = 'draft';
    }

    public function closeCategoryPicker(): void
    {
        $this->categoryPickerFor = null;
    }

    public function pickCategory(string $leaf): void
    {
        $this->ensureCanUpdate();
        abort_unless(CostTaxonomy::isValid($leaf), 422);
        abort_unless($this->categoryPickerFor === 'draft' && $this->showDraft, 400);

        $this->draft['category'] = $leaf;
        $this->draft['category_group'] = CostTaxonomy::groupOf($leaf) ?? 'other';
        $this->categoryPickerFor = null;
    }

    public function openConcernablePicker(string $for): void
    {
        $this->ensureCanUpdate();
        abort_unless($for === 'draft' || ctype_digit($for), 403);
        if ($for === 'draft') {
            abort_unless($this->showDraft, 403);
        } else {
            CostEntry::query()->findOrFail((int) $for);
        }
        $this->categoryPickerFor = null;
        $this->concernablePickerFor = $for;
        $type = 'project';
        if ($for === 'draft') {
            $first = $this->draft['concerns'][0]['type'] ?? $this->draft['concernable_type'];
            $type = $first !== '' ? $first : 'project';
        } else {
            $entry = CostEntry::query()->with('concerns')->findOrFail((int) $for);
            $type = (string) (app(\App\Services\CostConcernSync::class)->pairs($entry)[0][0] ?? 'project');
        }
        $this->concernablePickerType = array_key_exists($type, CostEntry::concernableTypeOptions())
            ? $type
            : 'project';
        $this->concernableSearch = '';
    }

    public function closeConcernablePicker(): void
    {
        $this->concernablePickerFor = null;
        $this->concernableSearch = '';
    }

    public function setConcernablePickerType(string $type): void
    {
        abort_unless(array_key_exists($type, CostEntry::concernableTypeOptions()), 422);
        $this->concernablePickerType = $type;
        $this->concernableSearch = '';
    }

    public function clearConcernable(): void
    {
        $this->ensureCanUpdate();
        abort_unless($this->concernablePickerFor !== null, 400);

        if ($this->concernablePickerFor === 'draft') {
            $this->draft['concerns'] = [];
            $this->draft['concernable_type'] = '';
            $this->draft['concernable_id'] = '';
        } else {
            $entry = CostEntry::query()->findOrFail((int) $this->concernablePickerFor);
            app(\App\Services\CostConcernSync::class)->clear($entry);
            $entry->forceFill(['classification_manual' => true])->saveQuietly();
            $this->dispatch('cost-registry-saved', id: $entry->id, field: 'concernable');
        }
        $this->concernablePickerFor = null;
    }

    public function pickConcernable(int $targetId): void
    {
        $this->ensureCanUpdate();
        abort_unless($this->concernablePickerFor !== null, 400);
        $type = $this->concernablePickerType;
        abort_unless(array_key_exists($type, CostEntry::concernableTypeOptions()), 422);

        $modelClass = $this->concernableModelClass($type);
        abort_unless($modelClass::query()->whereKey($targetId)->exists(), 404);

        if ($this->concernablePickerFor === 'draft') {
            abort_unless($this->showDraft, 400);
            $concerns = $this->draft['concerns'] ?? [];
            $key = $type.':'.$targetId;
            $kept = [];
            $removed = false;
            foreach ($concerns as $concern) {
                if (($concern['type'] ?? '').':'.($concern['id'] ?? '') === $key) {
                    $removed = true;

                    continue;
                }
                $kept[] = $concern;
            }
            if (! $removed) {
                $kept[] = [
                    'type' => $type,
                    'id' => $targetId,
                    'label' => \App\Support\ConcernTags::label($modelClass::query()->find($targetId)),
                ];
            }
            $this->draft['concerns'] = $kept;
            $this->draft['concernable_type'] = $kept[0]['type'] ?? '';
            $this->draft['concernable_id'] = isset($kept[0]['id']) ? (string) $kept[0]['id'] : '';

            return;
        }

        $entry = CostEntry::query()->findOrFail((int) $this->concernablePickerFor);
        app(\App\Services\CostConcernSync::class)->toggle($entry, $type, $targetId);
        $entry->forceFill(['classification_manual' => true])->saveQuietly();
        $this->dispatch('cost-registry-saved', id: $entry->id, field: 'concernable');
    }

    public function removeConcernTag(int $entryId, string $type, int $targetId): void
    {
        $this->ensureCanUpdate();
        abort_unless(array_key_exists($type, CostEntry::concernableTypeOptions()), 422);
        $entry = CostEntry::query()->findOrFail($entryId);
        $sync = app(\App\Services\CostConcernSync::class);
        $pairs = array_values(array_filter(
            $sync->pairs($entry),
            fn (array $pair) => ! ($pair[0] === $type && $pair[1] === $targetId)
        ));
        $sync->sync($entry, $pairs);
        $entry->forceFill(['classification_manual' => true])->saveQuietly();
        $this->dispatch('cost-registry-saved', id: $entry->id, field: 'concernable');
    }

    /**
     * @return class-string
     */
    private function concernableModelClass(string $type): string
    {
        return \App\Support\ConcernTags::modelClass($type);
    }

    /**
     * @return Collection<int, array{id: int, label: string}>
     */
    protected function concernableOptions(): Collection
    {
        if ($this->concernablePickerFor === null) {
            return collect();
        }

        return \App\Support\ConcernTags::options($this->concernablePickerType, trim($this->concernableSearch), 25);
    }

    /**
     * @return list<string>
     */
    private function pickerSelectedConcernKeys(): array
    {
        if ($this->concernablePickerFor === null) {
            return [];
        }

        if ($this->concernablePickerFor === 'draft') {
            return collect($this->draft['concerns'] ?? [])
                ->map(fn (array $concern) => ($concern['type'] ?? '').':'.($concern['id'] ?? ''))
                ->filter()
                ->values()
                ->all();
        }

        $entry = CostEntry::query()->with('concerns')->find((int) $this->concernablePickerFor);
        if (! $entry) {
            return [];
        }

        return collect(app(\App\Services\CostConcernSync::class)->pairs($entry))
            ->map(fn (array $pair) => $pair[0].':'.$pair[1])
            ->values()
            ->all();
    }

    public function startDraft(): void
    {
        $this->ensureCanUpdate();
        $this->showDraft = true;
        $this->draft = [
            'name' => '',
            'amount' => '',
            'currency' => 'PLN',
            'category_group' => 'other',
            'category' => CostTaxonomy::UNCATEGORIZED,
            'company_id' => '',
            'period' => now()->format('Y-m'),
            'comment' => '',
            'concernable_type' => '',
            'concernable_id' => '',
            'concerns' => [],
        ];
        $this->resetErrorBag('draft.*');
    }

    public function cancelDraft(): void
    {
        $this->showDraft = false;
        $this->resetErrorBag('draft.*');
    }

    public function saveDraft(): void
    {
        $this->ensureCanUpdate();

        $this->draft['amount'] = str_replace([' ', ','], ['', '.'], trim((string) $this->draft['amount']));
        // Okres/spółka nie są już w UI — kasowo bierzemy „dziś”; P&L i spółka siedzą na wyciągu.
        $this->draft['period'] = now()->format('Y-m');

        $this->validate([
            'draft.name' => ['required', 'string', 'max:255'],
            'draft.amount' => ['required', 'numeric', 'min:0'],
            'draft.currency' => ['required', 'string', 'size:3'],
            'draft.category' => ['required', 'string', Rule::in(array_keys(CostTaxonomy::leaves()))],
            'draft.comment' => ['nullable', 'string', 'max:5000'],
        ], [], [
            'draft.name' => 'nazwa',
            'draft.amount' => 'kwota',
            'draft.currency' => 'waluta',
            'draft.category' => 'kategoria',
            'draft.comment' => 'komentarz',
        ]);

        [$year, $month] = explode('-', $this->draft['period']);
        $amount = (float) $this->draft['amount'];

        $draftConcerns = [];
        foreach ($this->draft['concerns'] ?? [] as $concern) {
            $type = (string) ($concern['type'] ?? '');
            $id = (int) ($concern['id'] ?? 0);
            if ($type !== '' && $id > 0 && array_key_exists($type, CostEntry::concernableTypeOptions())) {
                $draftConcerns[] = [$type, $id];
            }
        }
        $concernType = $draftConcerns[0][0] ?? ($this->draft['concernable_type'] !== '' ? $this->draft['concernable_type'] : null);
        $concernId = $draftConcerns[0][1] ?? ($this->draft['concernable_id'] !== '' ? (int) $this->draft['concernable_id'] : null);
        if ($concernType !== null && ! array_key_exists($concernType, CostEntry::concernableTypeOptions())) {
            $concernType = null;
            $concernId = null;
        }

        $entry = CostEntry::create([
            'source_type' => null,
            'source_id' => null,
            'company_id' => null,
            'name' => trim($this->draft['name']),
            'amount' => $amount,
            'currency' => strtoupper(trim($this->draft['currency'])),
            'incurred_date' => now()->toDateString(),
            'category' => $this->draft['category'],
            'concernable_type' => $concernType,
            'concernable_id' => $concernId,
            'classification_manual' => true,
            'period_year' => (int) $year,
            'period_month' => (int) $month,
            'financially_irrelevant' => false,
            'comment' => trim((string) $this->draft['comment']) !== '' ? trim($this->draft['comment']) : null,
        ]);

        if ($draftConcerns !== []) {
            app(\App\Services\CostConcernSync::class)->sync($entry, $draftConcerns);
        } else {
            app(\App\Services\CostConcernSync::class)->seedFromPrimary($entry);
        }

        $this->showDraft = false;
        $this->resetPage();
        $this->dispatch('cost-registry-saved', id: $entry->id, field: 'create');
    }

    /**
     * @param  list<string|Rule>  $rules
     */
    private function validateInline(string $attribute, array $rules, string $label): void
    {
        $this->resetErrorBag($attribute);
        $this->validateOnly($attribute, [$attribute => $rules], [], [$attribute => $label]);
    }

    public function canUpdate(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasPermission('cost-registry.update');
    }

    /**
     * Ten sam krąg co mapowanie na wyciągu: rejestr albo linki kosztów.
     */
    public function canLinkBank(): bool
    {
        $user = auth()->user();

        return $user !== null && (
            $user->hasPermission('cost-links.update')
            || $user->hasPermission('cost-registry.update')
        );
    }

    private function ensureCanUpdate(): void
    {
        abort_unless($this->canUpdate(), 403);
    }

    private function ensureCanLinkBank(): void
    {
        abort_unless($this->canLinkBank(), 403);
    }

    public function openBankPicker(int $costEntryId): void
    {
        $this->ensureCanLinkBank();
        CostEntry::query()->findOrFail($costEntryId);
        $this->closeKsefPicker();
        $this->bankPickerFor = $costEntryId;
        $this->bankPickerSearch = '';
        $this->resetErrorBag('link');
    }

    public function closeBankPicker(): void
    {
        $this->bankPickerFor = null;
        $this->bankPickerSearch = '';
        $this->resetErrorBag('link');
    }

    public function pickBankLink(int $transactionId, CostMatchingService $matching): void
    {
        $this->ensureCanLinkBank();
        abort_unless($this->bankPickerFor !== null, 400);
        abort_unless(ctype_digit($this->statementFilter), 422);

        $entry = CostEntry::query()->findOrFail($this->bankPickerFor);
        $transaction = BankTransaction::query()->findOrFail($transactionId);
        abort_unless((int) $transaction->bank_statement_import_id === (int) $this->statementFilter, 404);
        abort_unless($transaction->debit_credit === BankTransaction::DEBIT, 404);

        $actor = auth()->user();
        abort_unless($actor !== null, 403);

        try {
            $incomplete = CostLink::query()
                ->where('bank_transaction_id', $transaction->id)
                ->whereNull('bank_transaction_split_id')
                ->where('status', '!=', CostLink::STATUS_REJECTED)
                ->whereNull('cost_entry_id')
                ->whereNotNull('ksef_invoice_id')
                ->latest('id')
                ->first();

            if ($incomplete) {
                $matching->attachMissing($incomplete, null, $entry);
            } else {
                $matching->link(
                    $transaction,
                    null,
                    $entry,
                    null,
                    $actor,
                    'manual',
                    null,
                    true,
                );
            }
        } catch (ValidationException $e) {
            $this->addError('link', $e->validator->errors()->first() ?: 'Nie udało się powiązać operacji.');

            return;
        }

        $savedId = (int) $entry->id;
        $this->closeBankPicker();
        $this->dispatch('cost-registry-saved', id: $savedId, field: 'bank_link');
    }

    public function openKsefPicker(int $costEntryId): void
    {
        $this->ensureCanLinkBank();
        $entry = CostEntry::query()->findOrFail($costEntryId);
        $this->closeBankPicker();
        $this->ksefPickerFor = $costEntryId;
        $this->ksefPickerSearch = '';
        $amount = round((float) $entry->amount, 2);
        $formatted = number_format($amount, 2, ',', ' ');
        $this->ksefAmountMin = $formatted;
        $this->ksefAmountMax = $formatted;
        $this->ksefAmountCap = $this->ksefAmountCapFor($amount);
        $this->ksefOnlyFree = true;
        $this->resetErrorBag('link');
    }

    public function closeKsefPicker(): void
    {
        $this->ksefPickerFor = null;
        $this->ksefPickerSearch = '';
        $this->ksefAmountMin = '';
        $this->ksefAmountMax = '';
        $this->ksefAmountCap = 10000;
        $this->ksefOnlyFree = true;
        $this->resetErrorBag('link');
    }

    public function pickKsefLink(int $invoiceId, CostMatchingService $matching): void
    {
        $this->ensureCanLinkBank();
        abort_unless($this->ksefPickerFor !== null, 400);

        $entry = CostEntry::query()->findOrFail($this->ksefPickerFor);
        $invoice = KsefInvoice::query()->findOrFail($invoiceId);
        $actor = auth()->user();
        abort_unless($actor !== null, 403);

        try {
            $matching->linkCostToInvoice($entry, $invoice, $actor);
        } catch (ValidationException $e) {
            $this->addError('link', $e->validator->errors()->first() ?: 'Nie udało się powiązać faktury KSeF.');

            return;
        }

        $savedId = (int) $entry->id;
        $this->closeKsefPicker();
        $this->dispatch('cost-registry-saved', id: $savedId, field: 'ksef_link');
    }

    public function unlinkKsefLink(int $linkId): void
    {
        $this->ensureCanLinkBank();
        $link = CostLink::query()->findOrFail($linkId);
        abort_unless($link->cost_entry_id !== null && $link->ksef_invoice_id !== null, 404);
        $entryId = (int) $link->cost_entry_id;

        if ($link->bank_transaction_id === null) {
            $link->delete();
        } else {
            $link->forceFill(['ksef_invoice_id' => null])->save();
        }

        $this->dispatch('cost-registry-saved', id: $entryId, field: 'ksef_link');
    }

    public function unlinkBankLink(int $linkId, CostMatchingService $matching): void
    {
        $this->ensureCanLinkBank();
        $link = CostLink::query()->findOrFail($linkId);
        abort_unless($link->cost_entry_id !== null && $link->bank_transaction_id !== null, 404);
        $entryId = (int) $link->cost_entry_id;
        $matching->delete($link);
        $this->dispatch('cost-registry-saved', id: $entryId, field: 'bank_link');
    }

    public function updatedSelectedIds(): void
    {
        $this->resetErrorBag('batch');
    }

    public function mergeSelectedIntoTransfer(): void
    {
        $this->ensureCanUpdate();
        $this->resetErrorBag('batch');

        $ids = $this->normalizedSelectedIds();
        if (count($ids) < 2) {
            $this->addError('batch', 'Zaznacz co najmniej dwie pozycje.');

            return;
        }

        $entries = CostEntry::query()->whereIn('id', $ids)->get();
        if ($entries->count() !== count($ids)) {
            $this->addError('batch', 'Niektóre zaznaczone pozycje zniknęły. Odśwież listę.');

            return;
        }

        try {
            CostPaymentBatch::assembleFrom($entries, auth()->user());
        } catch (\InvalidArgumentException $e) {
            $this->addError('batch', $e->getMessage());

            return;
        }

        $this->selectedIds = [];
        $this->dispatch('cost-registry-saved', id: $ids[0], field: 'zx_batch');
    }

    public function dissolvePaymentBatch(int $batchId): void
    {
        $this->ensureCanUpdate();
        CostPaymentBatch::query()->findOrFail($batchId)->dissolve();
        $this->dispatch('cost-registry-saved', id: $batchId, field: 'zx_dissolve');
    }

    public function clearSelectedIds(): void
    {
        $this->selectedIds = [];
        $this->resetErrorBag('batch');
    }

    /**
     * @return list<int>
     */
    private function normalizedSelectedIds(): array
    {
        $ids = [];
        foreach ($this->selectedIds as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }

    // ── Zapytanie ────────────────────────────────────────────────────────────

    protected function listing(): CostRegistryListing
    {
        return new CostRegistryListing(
            search: $this->search,
            sourceTypeFilter: $this->sourceTypeFilter,
            categoryGroupFilter: $this->categoryGroupFilter,
            categoryFilter: $this->categoryFilter,
            companyFilter: $this->companyFilter,
            yearFilter: $this->yearFilter,
            monthFilter: $this->monthFilter,
            irrelevantFilter: $this->irrelevantFilter,
            currencyFilter: $this->currencyFilter,
            attachmentFilter: $this->attachmentFilter,
            sortField: $this->sortField,
            sortDirection: $this->sortDirection,
        );
    }

    protected function baseQuery(): Builder
    {
        return $this->listing()->query();
    }

    /**
     * Podsumowanie kontekstu systemowego (nie P&L — ten buduje się z wyciągu).
     *
     * @return array{totals: array<string, float>, count: int}
     */
    protected function summary(): array
    {
        $totals = [];

        $rows = $this->baseQuery()
            ->whereNotNull('cost_entries.amount')
            ->groupBy(DB::raw('UPPER(cost_entries.currency)'))
            ->get([
                DB::raw('UPPER(cost_entries.currency) as currency'),
                DB::raw('SUM(cost_entries.amount) as total'),
            ]);

        foreach ($rows as $row) {
            $currency = $row->currency ?: 'PLN';
            $totals[$currency] = round(($totals[$currency] ?? 0.0) + (float) $row->total, 2);
        }

        ksort($totals);

        return [
            'totals' => $totals,
            'count' => (int) $this->baseQuery()->count(),
        ];
    }

    /**
     * Opcje selecta miesiąca rozliczeniowego: "RRRR-MM" => "Styczeń 2026", od najnowszych.
     *
     * @param  list<int>  $years
     * @return array<string, string>
     */
    public static function periodOptions(array $years): array
    {
        $months = CostEntry::monthOptions();
        $options = [];

        foreach ($years as $year) {
            for ($m = 12; $m >= 1; $m--) {
                $options[sprintf('%04d-%02d', $year, $m)] = $months[$m].' '.$year;
            }
        }

        return $options;
    }

    public function render()
    {
        $entries = $this->listing()->sortedQuery()->paginate(25);

        // Pola inline odświeżane z bazy przy każdym renderze — zmiany są już zapisane,
        // więc nic nie ginie, a wiersz zawsze pokazuje stan po walidacji.
        $this->rows = [];
        foreach ($entries as $entry) {
            $this->hydrateInlineRow($entry);
            foreach ($entry->paymentBatch?->entries ?? [] as $child) {
                $this->hydrateInlineRow($child);
            }
        }

        if ($this->draft['period'] === '') {
            $this->draft['period'] = now()->format('Y-m');
        }

        $bounds = CostEntry::query()
            ->selectRaw('MIN(period_year) as min_year, MAX(period_year) as max_year')
            ->first();
        $currentYear = (int) now()->format('Y');
        $minYear = min((int) ($bounds->min_year ?: $currentYear), $currentYear) - 1;
        $maxYear = max((int) ($bounds->max_year ?: $currentYear), $currentYear) + 1;
        $years = range($maxYear, $minYear);

        $selectedIds = $this->normalizedSelectedIds();
        $selectedCount = count($selectedIds);
        $selectedTotals = [];
        if ($selectedIds !== []) {
            foreach (CostEntry::query()->whereIn('id', $selectedIds)->get(['amount', 'currency']) as $selected) {
                $currency = strtoupper((string) ($selected->currency ?: 'PLN'));
                $selectedTotals[$currency] = round(($selectedTotals[$currency] ?? 0) + (float) $selected->amount, 2);
            }
            ksort($selectedTotals);
        }

        $companies = Company::query()->orderBy('name')->get(['id', 'name']);
        $statements = $this->statementOptions();
        $statementLabels = $statements->mapWithKeys(fn (BankStatementImport $import) => [
            $import->id => $import->mappingLabel(),
        ]);

        return view('livewire.cost-registry-table', [
            'entries' => $entries,
            'summary' => $this->summary(),
            'years' => $years,
            'periodOptions' => self::periodOptions($years),
            'companies' => $companies,
            'statements' => $statements,
            'statementLabels' => $statementLabels,
            'bankPickerOptions' => $this->bankPickerOptions(app(CostMatchingService::class)),
            'ksefPickerOptions' => $this->ksefPickerOptions(),
            'sourceTypeOptions' => CostEntry::sourceTypeOptions(),
            'categoryGroupOptions' => CostTaxonomy::groups(),
            'categoryLeafOptions' => CostTaxonomy::leafOptions(),
            'categoryLeafGroups' => CostTaxonomy::leafOptionsGrouped(),
            'concernableTypeOptions' => CostEntry::concernableTypeOptions(),
            'concernableOptions' => $this->concernableOptions(),
            'pickerSelectedConcernKeys' => $this->pickerSelectedConcernKeys(),
            'monthOptions' => CostEntry::monthOptions(),
            'hasFilters' => $this->hasActiveFilters(),
            'canUpdate' => $this->canUpdate(),
            'canLink' => $this->canLinkBank(),
            'selectedCount' => $selectedCount,
            'selectedTotals' => $selectedTotals,
        ]);
    }

    private function hydrateInlineRow(CostEntry $entry): void
    {
        if (isset($this->rows[$entry->id])) {
            return;
        }

        $category = (string) ($entry->category ?: CostTaxonomy::UNCATEGORIZED);
        $this->rows[$entry->id] = [
            'name' => $entry->name,
            'company_id' => $entry->company_id ? (string) $entry->company_id : '',
            'period' => sprintf('%04d-%02d', $entry->period_year, $entry->period_month),
            'comment' => (string) ($entry->comment ?? ''),
            'category' => $category,
            'category_group' => CostTaxonomy::groupOf($category) ?? 'other',
        ];
    }

    /**
     * @return Collection<int, BankStatementImport>
     */
    protected function statementOptions(): Collection
    {
        $statements = BankStatementImport::query()
            ->with(['company:id,name', 'bankAccount:id,name'])
            ->where('status', BankStatementImport::STATUS_IMPORTED)
            ->orderByRaw('COALESCE(closing_balance_date, imported_at) DESC')
            ->orderByDesc('id')
            ->limit(120)
            ->get();

        if (ctype_digit($this->statementFilter) && ! $statements->contains('id', (int) $this->statementFilter)) {
            $selected = BankStatementImport::query()
                ->with(['company:id,name', 'bankAccount:id,name'])
                ->find((int) $this->statementFilter);
            if ($selected) {
                $statements->prepend($selected);
            }
        }

        return $statements;
    }

    /**
     * @return Collection<int, array{id: int, label: string, meta: string}>
     */
    protected function bankPickerOptions(CostMatchingService $matching): Collection
    {
        if ($this->bankPickerFor === null || ! ctype_digit($this->statementFilter)) {
            return collect();
        }

        $entry = CostEntry::query()->find($this->bankPickerFor);
        if (! $entry) {
            return collect();
        }

        return $matching
            ->debitsOnStatement((int) $this->statementFilter, $entry, $this->bankPickerSearch)
            ->map(fn (BankTransaction $tx) => [
                'id' => $tx->id,
                'label' => $tx->displayTitle(),
                'meta' => collect([
                    $tx->value_date?->format('Y-m-d'),
                    number_format((float) $tx->amount, 2, ',', ' ').' '.$tx->currency,
                    'wolne '.number_format($matching->remainingAmount($tx), 2, ',', ' '),
                ])->filter()->implode(' · '),
            ]);
    }

    /**
     * @return Collection<int, array{id: int, label: string, amount: string, source: string, meta: string}>
     */
    private function ksefPickerOptions(): Collection
    {
        if ($this->ksefPickerFor === null) {
            return collect();
        }

        $entry = CostEntry::query()->find($this->ksefPickerFor);
        if (! $entry) {
            return collect();
        }

        $min = $this->parsePickerAmount($this->ksefAmountMin);
        $max = $this->parsePickerAmount($this->ksefAmountMax);
        $term = trim($this->ksefPickerSearch);

        $query = KsefInvoice::query()
            ->when($entry->company_id, fn (Builder $q) => $q->where('company_id', $entry->company_id))
            ->when($min !== null, fn (Builder $q) => $q->where('gross_amount', '>=', $min))
            ->when($max !== null, fn (Builder $q) => $q->where('gross_amount', '<=', $max))
            ->when($term !== '', function (Builder $q) use ($term) {
                $nip = preg_replace('/\D/', '', $term) ?? '';
                $q->where(function (Builder $inner) use ($term, $nip) {
                    $inner->where('invoice_number', 'like', '%'.$term.'%')
                        ->orWhere('ksef_number', 'like', '%'.$term.'%')
                        ->orWhere('seller_name', 'like', '%'.$term.'%')
                        ->orWhere('buyer_name', 'like', '%'.$term.'%')
                        ->orWhere('seller_nip', 'like', '%'.$term.'%')
                        ->orWhere('buyer_identifier', 'like', '%'.$term.'%');
                    if ($nip !== '' && $nip !== $term) {
                        $inner->orWhere('seller_nip', 'like', '%'.$nip.'%')
                            ->orWhere('buyer_identifier', 'like', '%'.$nip.'%');
                    }
                });
            })
            ->withSum(['costLinks as linked_sum' => function (Builder $q) {
                $q->where('status', '!=', CostLink::STATUS_REJECTED);
            }], 'amount')
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->limit(60);

        return $query->get()
            ->filter(function (KsefInvoice $invoice) {
                if (! $this->ksefOnlyFree) {
                    return true;
                }
                $gross = (float) $invoice->gross_amount;
                $linked = (float) ($invoice->linked_sum ?? 0);

                return $gross - $linked > 0.009;
            })
            ->take(30)
            ->values()
            ->map(function (KsefInvoice $invoice) {
                $gross = (float) $invoice->gross_amount;
                $linked = (float) ($invoice->linked_sum ?? 0);
                $free = round(max(0, $gross - $linked), 2);
                $ccy = $invoice->currency ?: '';

                return [
                    'id' => $invoice->id,
                    'label' => (string) $invoice->invoice_number,
                    'amount' => number_format($gross, 2, ',', ' ').($ccy !== '' ? ' '.$ccy : ''),
                    'source' => (string) ($invoice->counterpartyName() ?: '—'),
                    'meta' => collect([
                        $invoice->issue_date?->format('Y-m-d'),
                        $invoice->counterpartyNip(),
                        $linked > 0.009
                            ? 'wolne '.number_format($free, 2, ',', ' ')
                            : 'nieprzypisana',
                    ])->filter()->implode(' · '),
                ];
            });
    }

    private function ksefAmountCapFor(float $amount): int
    {
        $floor = max(10000, (int) ceil(max($amount, 0)));
        $step = $floor <= 10000 ? 1000 : ($floor <= 100000 ? 5000 : 10000);

        return (int) (ceil($floor / $step) * $step);
    }

    private function parsePickerAmount(string $raw): ?float
    {
        $raw = trim(str_replace(["\u{00A0}", ' '], '', $raw));
        if ($raw === '') {
            return null;
        }
        $raw = str_replace(',', '.', $raw);
        if (! is_numeric($raw)) {
            return null;
        }

        return round((float) $raw, 2);
    }
}
