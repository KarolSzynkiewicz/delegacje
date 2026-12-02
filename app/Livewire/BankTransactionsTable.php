<?php

namespace App\Livewire;

use App\Models\Accommodation;
use App\Models\BankAccount;
use App\Models\BankImportAttempt;
use App\Models\BankStatementImport;
use App\Models\BankTransaction;
use App\Models\BankTransactionSplit;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\CostLink;
use App\Models\Employee;
use App\Models\KsefInvoice;
use App\Models\LogisticsEvent;
use App\Models\Project;
use App\Models\Vehicle;
use App\Services\Bank\BankImportAttemptLogger;
use App\Services\CostMatchingService;
use App\Support\AmountSearch;
use App\Support\CostTaxonomy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Lista wyciągów — inline klasyfikacja cash (kategoria / dotyczy / istotność / FV).
 * To jest warstwa P&L; rejestr kosztów zostaje kontekstem systemowym.
 */
class BankTransactionsTable extends Component
{
    use WithFileUploads;
    use WithPagination;

    /**
     * @var array<int, UploadedFile>
     */
    public array $invoiceUploads = [];

    /**
     * Upload FV na podpozycji (dziecku).
     *
     * @var array<int, UploadedFile>
     */
    public array $splitInvoiceUploads = [];

    #[Url(except: '')]
    public string $search = '';

    #[Url(as: 'company', except: '')]
    public string $companyFilter = '';

    #[Url(except: '')]
    public string $accountFilter = '';

    #[Url(except: '')]
    public string $sideFilter = '';

    /** Widok miesięczny P&L: RRRR-MM (miesiąc rozliczeniowy). */
    #[Url(as: 'period', except: '')]
    public string $period = '';

    /** Rachunek, którego popover pokrycia jest otwarty. */
    public ?int $coverageAccountId = null;

    /** Lewa kolumna domknięcia miesiąca: braki albo wszystkie spółki. */
    public string $coverageScope = 'gaps';

    /** Lista spółek i rachunków jest zwinięta, dopóki nie klikniesz nagłówka. */
    public bool $coverageOpen = false;

    /** Spółka otwarta po prawej stronie listy domknięcia. */
    public ?int $coverageCompanyId = null;

    /** Strona listy spółek i rachunków w domknięciu miesiąca (po 4). */
    public int $coverageCompanyPage = 1;

    public int $coverageAccountPage = 1;

    #[Url(except: '')]
    public string $currencyFilter = '';

    #[Url(except: '')]
    public string $categoryGroupFilter = '';

    #[Url(except: '')]
    public string $categoryFilter = '';

    #[Url(except: '')]
    public string $irrelevantFilter = '';

    #[Url(except: '')]
    public string $classificationFilter = '';

    #[Url(except: 'value_date')]
    public string $sortField = 'value_date';

    #[Url(except: 'desc')]
    public string $sortDirection = 'desc';

    public ?string $categoryPickerFor = null;

    public ?string $concernablePickerFor = null;

    public string $concernablePickerType = 'project';

    public string $concernableSearch = '';

    /** Klucz pickera linków CostLink: "123" / "s:456". */
    public ?string $linkPickerFor = null;

    /** cost | ksef */
    public string $linkPickerKind = 'cost';

    public string $linkPickerSearch = '';

    /**
     * Inline fields for the current page (notes, period).
     *
     * @var array<int, array{notes: string, period: string, title: string}>
     */
    public array $rows = [];

    /**
     * Inline fields for podpozycji (dzieci) na bieżącej stronie.
     *
     * @var array<int, array{notes: string, period: string, amount: string, name: string}>
     */
    public array $splitRows = [];

    public function mount(): void
    {
        if ($this->companyFilter === '' && request()->filled('company')) {
            $this->companyFilter = (string) request('company');
        }

        $this->normalizePeriod();
    }

    public function updatedRows(mixed $value, string $key): void
    {
        $this->assertCanUpdate();

        [$id, $field] = array_pad(explode('.', $key, 2), 2, null);
        if (! ctype_digit((string) $id) || ! in_array($field, ['notes', 'period', 'title'], true)) {
            return;
        }

        $value = is_string($value) ? trim($value) : $value;
        $attribute = "rows.{$id}.{$field}";
        $this->resetErrorBag($attribute);

        if ($field === 'title') {
            $this->validateOnly($attribute, [
                $attribute => ['nullable', 'string', 'max:255'],
            ], [], [
                $attribute => 'tytuł',
            ]);

            $tx = BankTransaction::query()->findOrFail((int) $id);
            $statement = $tx->statementInformation();
            $text = is_string($value) ? trim($value) : '';
            $tx->update([
                'title' => ($text === '' || $text === $statement) ? null : mb_substr($text, 0, 255),
            ]);
            $this->dispatch('bank-tx-saved', id: (int) $id, field: 'title');

            return;
        }

        if ($field === 'notes') {
            $this->validateOnly($attribute, [
                $attribute => ['nullable', 'string', 'max:2000'],
            ], [], [
                $attribute => 'notatka',
            ]);

            BankTransaction::query()->findOrFail((int) $id)->update([
                'notes' => $value === '' || $value === null ? null : $value,
            ]);
            $this->dispatch('bank-tx-saved', id: (int) $id, field: 'notes');

            return;
        }

        $this->validateOnly($attribute, [
            $attribute => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ], [], [
            $attribute => 'miesiąc rozliczeniowy',
        ]);

        $tx = BankTransaction::query()->withCount('splits')->findOrFail((int) $id);
        if ($tx->splits_count >= 2) {
            // Miesiąc P&L ustawiasz na podpozycjach.
            return;
        }

        [$year, $month] = array_map('intval', explode('-', (string) $value));
        $tx->update([
            'period_year' => $year,
            'period_month' => $month,
            'classification_manual' => true,
        ]);
        $this->dispatch('bank-tx-saved', id: (int) $id, field: 'period');
    }

    public function updatedSplitRows(mixed $value, string $key): void
    {
        $this->assertCanUpdate();

        [$id, $field] = array_pad(explode('.', $key, 2), 2, null);
        if (! ctype_digit((string) $id) || ! in_array($field, ['notes', 'period', 'amount', 'name'], true)) {
            return;
        }

        $value = is_string($value) ? trim($value) : $value;
        $attribute = "splitRows.{$id}.{$field}";
        $this->resetErrorBag($attribute);
        $split = BankTransactionSplit::query()->findOrFail((int) $id);

        if ($field === 'notes') {
            $this->validateOnly($attribute, [
                $attribute => ['nullable', 'string', 'max:500'],
            ], [], [
                $attribute => 'notatka',
            ]);

            $split->update([
                'notes' => $value === '' || $value === null ? null : $value,
            ]);
            $this->dispatch('bank-tx-saved', id: (int) $split->bank_transaction_id, field: 'split-notes');

            return;
        }

        if ($field === 'name') {
            $this->validateOnly($attribute, [
                $attribute => ['nullable', 'string', 'max:120'],
            ], [], [
                $attribute => 'nazwa podpozycji',
            ]);

            $name = $value === '' || $value === null ? null : (string) $value;
            $split->update(['name' => $name]);
            $this->splitRows[(int) $id]['name'] = $name ?? '';
            $this->dispatch('bank-tx-saved', id: (int) $split->bank_transaction_id, field: 'split-name');

            return;
        }

        if ($field === 'amount') {
            $normalized = str_replace([' ', ','], ['', '.'], (string) ($value ?? ''));
            if ($normalized === '') {
                $normalized = '0';
            }
            $this->splitRows[(int) $id]['amount'] = $normalized;
            $this->validateOnly($attribute, [
                $attribute => ['required', 'numeric', 'gte:0'],
            ], [], [
                $attribute => 'kwota podpozycji',
            ]);

            $amount = number_format((float) $normalized, 2, '.', '');
            $split->update(['amount' => $amount]);
            // Puste pole w UI dla 0; wyświetlanie PL (przecinek, spacja tysięcy).
            $this->splitRows[(int) $id]['amount'] = bccomp($amount, '0.00', 2) === 0
                ? ''
                : number_format((float) $amount, 2, ',', ' ');
            $this->dispatch('bank-tx-saved', id: (int) $split->bank_transaction_id, field: 'split-amount');

            return;
        }

        $this->validateOnly($attribute, [
            $attribute => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ], [], [
            $attribute => 'miesiąc rozliczeniowy',
        ]);

        [$year, $month] = array_map('intval', explode('-', (string) $value));
        $split->update([
            'period_year' => $year,
            'period_month' => $month,
        ]);
        $this->dispatch('bank-tx-saved', id: (int) $split->bank_transaction_id, field: 'split-period');
    }

    public function updating(string $property): void
    {
        if (str_ends_with($property, 'Filter') || $property === 'search' || $property === 'period') {
            $this->resetPage();
        }
        if ($property === 'period' || $property === 'companyFilter') {
            $this->coverageCompanyPage = 1;
            $this->coverageAccountPage = 1;
        }
    }

    public function updatedPeriod(): void
    {
        $this->normalizePeriod();
    }

    public function previousMonth(): void
    {
        $this->normalizePeriod();
        $this->period = \Carbon\Carbon::createFromFormat('Y-m', $this->period)
            ->startOfMonth()
            ->subMonth()
            ->format('Y-m');
        $this->resetPage();
    }

    public function nextMonth(): void
    {
        $this->normalizePeriod();
        $this->period = \Carbon\Carbon::createFromFormat('Y-m', $this->period)
            ->startOfMonth()
            ->addMonth()
            ->format('Y-m');
        $this->resetPage();
    }

    public function goToCurrentMonth(): void
    {
        $this->period = now()->format('Y-m');
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search',
            'companyFilter',
            'accountFilter',
            'sideFilter',
            'currencyFilter',
            'categoryGroupFilter',
            'categoryFilter',
            'irrelevantFilter',
            'classificationFilter',
        ]);
        $this->resetPage();
    }

    public function hasActiveFilters(): bool
    {
        return $this->search !== ''
            || $this->companyFilter !== ''
            || $this->accountFilter !== ''
            || $this->sideFilter !== ''
            || $this->currencyFilter !== ''
            || $this->categoryGroupFilter !== ''
            || $this->categoryFilter !== ''
            || $this->irrelevantFilter !== ''
            || $this->classificationFilter !== '';
    }

    private function normalizePeriod(): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->period)) {
            $this->period = now()->format('Y-m');
        }
    }

    private function periodLabel(): string
    {
        $this->normalizePeriod();
        [$year, $month] = array_map('intval', explode('-', $this->period));
        $months = CostEntry::monthOptions();

        return ($months[$month] ?? (string) $month).' '.$year;
    }

    /**
     * @return array<string, string>
     */
    private function periodSelectOptions(): array
    {
        $now = now();
        $years = range((int) $now->format('Y') + 1, (int) $now->format('Y') - 3);
        $short = [
            1 => 'sty', 2 => 'lut', 3 => 'mar', 4 => 'kwi', 5 => 'maj', 6 => 'cze',
            7 => 'lip', 8 => 'sie', 9 => 'wrz', 10 => 'paź', 11 => 'lis', 12 => 'gru',
        ];

        $options = [];
        foreach ($years as $year) {
            foreach ($short as $month => $label) {
                $options[sprintf('%04d-%02d', $year, $month)] = $label.' '.$year;
            }
        }

        return $options;
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, ['value_date', 'amount', 'counterparty_name'], true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = in_array($field, ['value_date', 'amount'], true) ? 'desc' : 'asc';
        }

        $this->resetPage();
    }

    public function openCategoryPicker(string $for): void
    {
        $this->assertCanUpdate();
        $target = $this->resolvePickerTarget($for);
        if ($target['kind'] === 'tx' && $target['transaction']->isSplit()) {
            return;
        }
        $this->concernablePickerFor = null;
        $this->linkPickerFor = null;
        $this->categoryPickerFor = $for;
    }

    public function closeCategoryPicker(): void
    {
        $this->categoryPickerFor = null;
    }

    public function pickCategory(string $leaf): void
    {
        $this->assertCanUpdate();
        abort_unless(CostTaxonomy::isValid($leaf), 422);
        abort_unless($this->categoryPickerFor !== null, 400);

        $target = $this->resolvePickerTarget($this->categoryPickerFor);
        if ($target['kind'] === 'split') {
            $target['split']->update(['category' => $leaf]);
            $parentId = (int) $target['split']->bank_transaction_id;
        } else {
            $target['transaction']->update([
                'category' => $leaf,
                'classification_manual' => true,
            ]);
            $parentId = (int) $target['transaction']->id;
        }
        $this->categoryPickerFor = null;
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'category');
    }

    public function openConcernablePicker(string $for): void
    {
        $this->assertCanUpdate();
        $target = $this->resolvePickerTarget($for);
        if ($target['kind'] === 'tx' && $target['transaction']->isSplit()) {
            return;
        }
        $this->categoryPickerFor = null;
        $this->linkPickerFor = null;
        $this->concernablePickerFor = $for;
        $type = (string) (($target['kind'] === 'split'
            ? $target['split']->concernable_type
            : $target['transaction']->concernable_type) ?? '');
        $this->concernablePickerType = array_key_exists($type, CostEntry::concernableTypeOptions())
            ? $type
            : 'project';
        $this->concernableSearch = '';
    }

    public function openLinkPicker(string $for, string $kind): void
    {
        $this->assertCanUpdate();
        abort_unless(in_array($kind, ['cost', 'ksef'], true), 422);
        // Linki (KSeF / koszt) wolno dawać na rodzicu nawet po podziale P&L.
        $this->resolvePickerTarget($for);
        $this->categoryPickerFor = null;
        $this->concernablePickerFor = null;
        $this->linkPickerFor = $for;
        $this->linkPickerKind = $kind;
        $this->linkPickerSearch = '';
        $this->resetErrorBag('link');
    }

    public function closeLinkPicker(): void
    {
        $this->linkPickerFor = null;
        $this->linkPickerSearch = '';
        $this->resetErrorBag('link');
    }

    public function pickCostLink(int $costEntryId, CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        abort_unless($this->linkPickerFor !== null && $this->linkPickerKind === 'cost', 400);
        $entry = CostEntry::query()->findOrFail($costEntryId);
        $target = $this->resolvePickerTarget($this->linkPickerFor);
        $split = $target['kind'] === 'split' ? $target['split'] : null;

        try {
            $incomplete = $this->incompleteLinkFor($target['transaction'], $split, needsCost: true);
            if ($incomplete) {
                $matching->attachMissing($incomplete, null, $entry);
            } else {
                $matching->link(
                    $target['transaction'],
                    null,
                    $entry,
                    null,
                    auth()->user(),
                    'manual',
                    null,
                    true,
                    $split,
                );
            }
        } catch (ValidationException $e) {
            $this->addError('link', $e->validator->errors()->first() ?: 'Nie udało się powiązać kosztu.');

            return;
        }

        $parentId = (int) $target['transaction']->id;
        $this->closeLinkPicker();
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'cost_link');
    }

    public function pickKsefLink(int $invoiceId, CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        abort_unless($this->linkPickerFor !== null && $this->linkPickerKind === 'ksef', 400);
        $invoice = KsefInvoice::query()->findOrFail($invoiceId);
        $target = $this->resolvePickerTarget($this->linkPickerFor);
        $split = $target['kind'] === 'split' ? $target['split'] : null;

        try {
            $incomplete = $this->incompleteLinkFor($target['transaction'], $split, needsCost: false);
            if ($incomplete) {
                $matching->attachMissing($incomplete, $invoice, null);
            } else {
                $matching->link(
                    $target['transaction'],
                    $invoice,
                    null,
                    null,
                    auth()->user(),
                    'manual',
                    null,
                    true,
                    $split,
                );
            }
        } catch (ValidationException $e) {
            $this->addError('link', $e->validator->errors()->first() ?: 'Nie udało się powiązać KSeF.');

            return;
        }

        $parentId = (int) $target['transaction']->id;
        $this->closeLinkPicker();
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'ksef_link');
    }

    /**
     * Link z jedną stroną (tylko FV albo tylko koszt) — druga strona doklejana bez nowej kwoty.
     */
    private function incompleteLinkFor(
        BankTransaction $transaction,
        ?BankTransactionSplit $split,
        bool $needsCost,
    ): ?CostLink {
        return CostLink::query()
            ->where('bank_transaction_id', $transaction->id)
            ->when(
                $split,
                fn (Builder $q) => $q->where('bank_transaction_split_id', $split->id),
                fn (Builder $q) => $q->whereNull('bank_transaction_split_id'),
            )
            ->where('status', '!=', CostLink::STATUS_REJECTED)
            ->when(
                $needsCost,
                fn (Builder $q) => $q->whereNull('cost_entry_id')->whereNotNull('ksef_invoice_id'),
                fn (Builder $q) => $q->whereNull('ksef_invoice_id')->whereNotNull('cost_entry_id'),
            )
            ->latest('id')
            ->first();
    }

    public function unlinkCostLink(int $linkId, CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        $link = CostLink::query()->with('bankTransaction')->findOrFail($linkId);
        abort_unless($link->bankTransaction !== null, 404);
        $parentId = (int) $link->bank_transaction_id;
        $matching->delete($link);
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'cost_link');
    }

    /** Podziel operację na 2 podpozycje od razu w tabeli. */
    public function splitTransaction(int $id): void
    {
        $this->assertCanUpdate();
        $tx = BankTransaction::query()->findOrFail($id);
        if ($tx->isSplit()) {
            return;
        }
        $tx->splitInHalf();
        $this->dispatch('bank-tx-saved', id: $id, field: 'splits');
    }

    /** Dodaj kolejną podpozycję inline (bez modala). */
    public function addChildSplit(int $transactionId): void
    {
        $this->assertCanUpdate();
        $tx = BankTransaction::query()->findOrFail($transactionId);
        try {
            $tx->addChildSplit();
        } catch (\InvalidArgumentException) {
            return;
        }
        $this->dispatch('bank-tx-saved', id: $transactionId, field: 'splits');
    }

    public function clearSplits(int $id): void
    {
        $this->assertCanUpdate();
        BankTransaction::query()->findOrFail($id)->clearSplits();
        $this->dispatch('bank-tx-saved', id: $id, field: 'splits');
    }

    /** Usuń jedną podpozycję; ostatnia scala z powrotem do rodzica. */
    public function removeChildSplit(int $splitId): void
    {
        $this->assertCanUpdate();
        $split = BankTransactionSplit::query()->findOrFail($splitId);
        $parentId = (int) $split->bank_transaction_id;
        $tx = BankTransaction::query()->findOrFail($parentId);
        try {
            $tx->removeChildSplit($split);
        } catch (\InvalidArgumentException) {
            return;
        }
        unset($this->splitRows[$splitId]);
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'splits');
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
        $this->assertCanUpdate();
        abort_unless($this->concernablePickerFor !== null, 400);
        $target = $this->resolvePickerTarget($this->concernablePickerFor);
        if ($target['kind'] === 'split') {
            $target['split']->update([
                'concernable_type' => null,
                'concernable_id' => null,
            ]);
            $parentId = (int) $target['split']->bank_transaction_id;
        } else {
            $target['transaction']->update([
                'concernable_type' => null,
                'concernable_id' => null,
                'classification_manual' => true,
            ]);
            $parentId = (int) $target['transaction']->id;
        }
        $this->concernablePickerFor = null;
        $this->concernableSearch = '';
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'concernable');
    }

    public function pickConcernable(int $targetId): void
    {
        $this->assertCanUpdate();
        abort_unless($this->concernablePickerFor !== null, 400);
        $type = $this->concernablePickerType;
        abort_unless(array_key_exists($type, CostEntry::concernableTypeOptions()), 422);
        $class = $this->concernableModelClass($type);
        abort_unless($class::query()->whereKey($targetId)->exists(), 404);

        $target = $this->resolvePickerTarget($this->concernablePickerFor);
        if ($target['kind'] === 'split') {
            $target['split']->update([
                'concernable_type' => $type,
                'concernable_id' => $targetId,
            ]);
            $parentId = (int) $target['split']->bank_transaction_id;
        } else {
            $target['transaction']->update([
                'concernable_type' => $type,
                'concernable_id' => $targetId,
                'classification_manual' => true,
            ]);
            $parentId = (int) $target['transaction']->id;
        }
        $this->concernablePickerFor = null;
        $this->concernableSearch = '';
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'concernable');
    }

    public function toggleIrrelevant(int $id): void
    {
        $this->assertCanUpdate();
        $tx = BankTransaction::query()->findOrFail($id);
        $tx->update([
            'financially_irrelevant' => ! $tx->financially_irrelevant,
            'classification_manual' => true,
        ]);
        $this->dispatch('bank-tx-saved', id: $id, field: 'financially_irrelevant');
    }

    public function updatedInvoiceUploads(mixed $value, string $key): void
    {
        if (! ctype_digit($key) || ! $value instanceof UploadedFile) {
            return;
        }

        $this->storeInvoice((int) $key);
    }

    public function updatedSplitInvoiceUploads(mixed $value, string $key): void
    {
        if (! ctype_digit($key) || ! $value instanceof UploadedFile) {
            return;
        }

        $this->storeSplitInvoice((int) $key);
    }

    public function storeInvoice(int $id): void
    {
        $this->assertCanUpdate();

        $attribute = "invoiceUploads.{$id}";
        $this->validateOnly($attribute, [
            $attribute => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ], [
            "{$attribute}.mimes" => 'Faktura musi być plikiem PDF lub zdjęciem (JPG, PNG, WEBP).',
            "{$attribute}.max" => 'Faktura może mieć najwyżej 10 MB.',
        ], [
            $attribute => 'faktura',
        ]);

        $file = $this->invoiceUploads[$id] ?? null;
        if (! $file instanceof UploadedFile) {
            return;
        }

        $tx = BankTransaction::query()->findOrFail($id);
        abort_if($tx->isSplit(), 422, 'Przy podziale FV dodajesz na podpozycji.');
        $path = $file->store('bank-invoices/'.$tx->id, BankTransaction::INVOICE_DISK);
        $original = trim(str_replace(["\r", "\n"], '', $file->getClientOriginalName()));
        $tx->replaceInvoice($path, $original !== '' ? mb_substr($original, 0, 255) : 'faktura');

        unset($this->invoiceUploads[$id]);
        $this->dispatch('bank-tx-saved', id: $id, field: 'invoice');
    }

    public function storeSplitInvoice(int $splitId): void
    {
        $this->assertCanUpdate();

        $attribute = "splitInvoiceUploads.{$splitId}";
        $this->validateOnly($attribute, [
            $attribute => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ], [
            "{$attribute}.mimes" => 'Faktura musi być plikiem PDF lub zdjęciem (JPG, PNG, WEBP).',
            "{$attribute}.max" => 'Faktura może mieć najwyżej 10 MB.',
        ], [
            $attribute => 'faktura',
        ]);

        $file = $this->splitInvoiceUploads[$splitId] ?? null;
        if (! $file instanceof UploadedFile) {
            return;
        }

        $split = BankTransactionSplit::query()->findOrFail($splitId);
        $path = $file->store(
            'bank-invoices/'.$split->bank_transaction_id.'/splits/'.$split->id,
            BankTransaction::INVOICE_DISK
        );
        $original = trim(str_replace(["\r", "\n"], '', $file->getClientOriginalName()));
        $split->replaceInvoice($path, $original !== '' ? mb_substr($original, 0, 255) : 'faktura');

        unset($this->splitInvoiceUploads[$splitId]);
        $this->dispatch('bank-tx-saved', id: (int) $split->bank_transaction_id, field: 'split-invoice');
    }

    public function removeInvoice(int $id): void
    {
        $this->assertCanUpdate();
        BankTransaction::query()->findOrFail($id)->clearInvoice();
        unset($this->invoiceUploads[$id]);
        $this->dispatch('bank-tx-saved', id: $id, field: 'invoice');
    }

    public function removeSplitInvoice(int $splitId): void
    {
        $this->assertCanUpdate();
        $split = BankTransactionSplit::query()->findOrFail($splitId);
        $parentId = (int) $split->bank_transaction_id;
        $split->clearInvoice();
        unset($this->splitInvoiceUploads[$splitId]);
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'split-invoice');
    }

    public function paginationView(): string
    {
        return 'vendor.livewire.simple-pagination';
    }

    public function render()
    {
        $this->normalizePeriod();
        $query = $this->filteredQuery();

        $totals = (clone $query)
            ->reorder()
            ->selectRaw('currency, debit_credit, COUNT(*) as ops, SUM(amount) as total')
            ->groupBy('currency', 'debit_credit')
            ->orderBy('currency')
            ->get();

        $unclassifiedDebits = (clone $query)
            ->reorder()
            ->where('debit_credit', BankTransaction::DEBIT)
            ->where('financially_irrelevant', false)
            ->where(function (Builder $q) {
                $q->where(function (Builder $unsplit) {
                    $unsplit->whereDoesntHave('splits')
                        ->where(fn (Builder $c) => $c->whereNull('category')->orWhere('category', ''));
                })->orWhereHas('splits', fn (Builder $s) => $s->whereNull('category')->orWhere('category', ''));
            })
            ->count();

        $transactions = $query
            ->with([
                'company:id,name',
                'bankAccount:id,name,iban,account_identification,bank_code,currency',
                'concernable',
                'splits.concernable',
                'splits.activeCostLinks.ksefInvoice:id,invoice_number,company_id,gross_amount,currency,issue_date,seller_name',
                'splits.activeCostLinks.costEntry:id,name,source_type,source_id,amount,currency,period_year,period_month,company_id',
                'activeCostLinks.ksefInvoice:id,invoice_number,company_id,gross_amount,currency,issue_date,seller_name',
                'activeCostLinks.costEntry:id,name,source_type,source_id,amount,currency,period_year,period_month,company_id',
            ])
            ->orderBy($this->sortField, $this->sortDirection === 'asc' ? 'asc' : 'desc')
            ->orderBy('id', 'desc')
            ->paginate(30);

        // Nie nadpisuj public props przy otwartym pickerze — Livewire widzi dirty state
        // w render() i odpala kolejne pełne przeładowanie tabeli (modal „Dotyczy” wygląda jak zawieszony).
        $pickerOpen = $this->categoryPickerFor !== null
            || $this->concernablePickerFor !== null
            || $this->linkPickerFor !== null;
        if (! $pickerOpen) {
            $pageRows = [];
            $pageSplitRows = [];
            foreach ($transactions as $tx) {
                $existing = $this->rows[$tx->id] ?? null;
                $statement = $tx->statementInformation();
                $pageRows[$tx->id] = [
                    'title' => is_array($existing) && array_key_exists('title', $existing)
                        ? (string) $existing['title']
                        : (string) ($tx->customTitle() ?? ($statement !== '—' ? $statement : '')),
                    'notes' => is_array($existing) && array_key_exists('notes', $existing)
                        ? (string) $existing['notes']
                        : (string) ($tx->notes ?? ''),
                    'period' => is_array($existing) && array_key_exists('period', $existing) && $existing['period'] !== ''
                        ? (string) $existing['period']
                        : (string) ($tx->periodKey() ?? ''),
                ];
                foreach ($tx->splits as $split) {
                    $existingSplit = $this->splitRows[$split->id] ?? null;
                    $pageSplitRows[$split->id] = [
                        'notes' => is_array($existingSplit) && array_key_exists('notes', $existingSplit)
                            ? (string) $existingSplit['notes']
                            : (string) ($split->notes ?? ''),
                        'name' => is_array($existingSplit) && array_key_exists('name', $existingSplit)
                            ? (string) $existingSplit['name']
                            : (string) ($split->name ?? ''),
                        'period' => is_array($existingSplit) && array_key_exists('period', $existingSplit) && $existingSplit['period'] !== ''
                            ? (string) $existingSplit['period']
                            : (string) ($split->periodKey() ?? $tx->periodKey() ?? ''),
                        'amount' => is_array($existingSplit) && array_key_exists('amount', $existingSplit)
                            ? (string) $existingSplit['amount']
                            : (bccomp(number_format((float) $split->amount, 2, '.', ''), '0.00', 2) === 0
                                ? ''
                                : number_format((float) $split->amount, 2, ',', ' ')),
                    ];
                }
            }
            $this->rows = $pageRows;
            $this->splitRows = $pageSplitRows;
        }

        $user = auth()->user();
        $canUpdate = $user !== null && (
            $user->hasPermission('cost-links.update')
            || $user->hasPermission('cost-registry.update')
        );

        return view('livewire.bank-transactions-table', [
            'transactions' => $transactions,
            'totals' => $totals,
            'unclassifiedDebits' => $unclassifiedDebits,
            'companies' => $this->companiesForFilters(),
            'accounts' => BankAccount::query()
                ->when($this->companyFilter !== '', fn (Builder $q) => $q->where('company_id', (int) $this->companyFilter))
                ->orderBy('name')
                ->get(['id', 'name', 'iban', 'account_identification', 'bank_code', 'currency', 'company_id']),
            'accountCoverage' => $coverage = $this->accountCoverageForPeriod(),
            'coverageCompanies' => $activeCompanies = $this->companiesActiveInPeriod(),
            'coverageSummary' => $this->coverageSummary($coverage, $activeCompanies),
            'canRecordImport' => $user !== null && (
                $user->hasPermission('bank-statements.update')
                || $user->hasPermission('bank-transactions.update')
            ),
            'periodLabel' => $this->periodLabel(),
            'periodOptions' => $this->periodSelectOptions(),
            'isCurrentPeriod' => $this->period === now()->format('Y-m'),
            'currencies' => BankTransaction::query()->distinct()->orderBy('currency')->pluck('currency'),
            'categoryGroupOptions' => CostTaxonomy::groups(),
            'categoryLeafOptions' => $this->categoryFilterOptions(),
            'allCategoryLeafOptions' => CostTaxonomy::leafOptions(),
            'concernableTypeOptions' => CostEntry::concernableTypeOptions(),
            'concernableOptions' => $this->concernableOptions(),
            'linkPickerOptions' => $this->linkPickerOptions(app(CostMatchingService::class)),
            'linkPickerHubTxId' => $this->linkPickerHubTransactionId(),
            'hasFilters' => $this->hasActiveFilters(),
            'canUpdate' => $canUpdate,
            'pickerSelectedCategory' => $this->pickerSelectedCategory(),
            'pickerSelectedConcernableId' => $this->pickerSelectedConcernableId(),
            'pickerSelectedConcernableType' => $this->pickerSelectedConcernableType(),
        ]);
    }

    public function openCoverage(int $accountId): void
    {
        $this->coverageAccountId = $this->coverageAccountId === $accountId ? null : $accountId;
    }

    public function closeCoverage(): void
    {
        $this->coverageAccountId = null;
    }

    public function filterCoverageAccount(int $accountId): void
    {
        $next = $this->accountFilter === (string) $accountId ? '' : (string) $accountId;
        $this->accountFilter = $next;
        if ($next !== '') {
            $this->dispatch('coverage-account-filtered');
        }
    }

    public function toggleCoverage(): void
    {
        $this->coverageOpen = ! $this->coverageOpen;
    }

    public function setCoverageScope(string $scope): void
    {
        if (! in_array($scope, ['gaps', 'all'], true)) {
            return;
        }

        $this->coverageScope = $scope;
        $this->coverageCompanyPage = 1;
        $this->coverageAccountPage = 1;
    }

    public function selectCoverageCompany(int $companyId): void
    {
        $this->coverageCompanyId = $companyId;
        $this->coverageAccountPage = 1;
    }

    public function setCoverageCompanyPage(int $page): void
    {
        $this->coverageCompanyPage = max(1, $page);
    }

    public function setCoverageAccountPage(int $page): void
    {
        $this->coverageAccountPage = max(1, $page);
    }

    /**
     * Ręczne zamknięcie miesiąca, gdy na rachunku nie było czego wczytać.
     * Brak nowych operacji zapisuje sam import pliku. Każde kliknięcie dopisuje wiersz.
     */
    public function recordImportCheck(int $accountId, string $outcome, BankImportAttemptLogger $logger): void
    {
        $this->assertCanRecordImport();
        abort_unless($outcome === BankImportAttempt::EMPTY, 422);

        $this->normalizePeriod();
        [$year, $month] = array_map('intval', explode('-', $this->period));
        $account = BankAccount::query()->findOrFail($accountId);
        if ($this->companyFilter !== '' && (int) $account->company_id !== (int) $this->companyFilter) {
            abort(404);
        }

        $user = auth()->user();
        abort_unless($user !== null, 403);
        $logger->record($account, $year, $month, $outcome, $user);
        $this->coverageAccountId = $accountId;
        $this->coverageCompanyId = (int) $account->company_id;
    }

    private function assertCanRecordImport(): void
    {
        $user = auth()->user();
        abort_unless($user !== null && (
            $user->hasPermission('bank-statements.update')
            || $user->hasPermission('bank-transactions.update')
        ), 403);
    }

    /**
     * Spółki aktywne w oglądanym miesiącu (active_from–active_until).
     */
    private function companiesActiveInPeriod(): \Illuminate\Support\Collection
    {
        $this->normalizePeriod();
        if ($this->period === '') {
            return collect();
        }

        [$year, $month] = array_map('intval', explode('-', $this->period));
        $start = sprintf('%04d-%02d-01', $year, $month);
        $end = \Carbon\Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        return Company::query()
            ->activeDuring($start, $end)
            ->when($this->companyFilter !== '', fn (Builder $q) => $q->whereKey((int) $this->companyFilter))
            ->orderBy('name')
            ->get(['id', 'name', 'active_from', 'active_until']);
    }

    /**
     * Filtr spółki: aktywne w miesiącu oraz te, które mają już historię operacji.
     */
    private function companiesForFilters(): \Illuminate\Support\Collection
    {
        $this->normalizePeriod();
        [$year, $month] = array_map('intval', explode('-', $this->period !== '' ? $this->period : now()->format('Y-m')));
        $start = sprintf('%04d-%02d-01', $year, $month);
        $end = \Carbon\Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        return Company::query()
            ->where(function (Builder $q) use ($start, $end) {
                $q->where(function (Builder $inner) use ($start, $end) {
                    $inner->activeDuring($start, $end);
                })->orWhereHas('bankTransactions');
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Aktywne rachunki i czy miesiąc jest domknięty: operacje albo zapisana próba.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function accountCoverageForPeriod(): Collection
    {
        $this->normalizePeriod();
        if ($this->period === '') {
            return collect();
        }

        [$year, $month] = array_map('intval', explode('-', $this->period));
        $start = sprintf('%04d-%02d-01', $year, $month);
        $end = \Carbon\Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
        $isPast = $this->period < now()->format('Y-m');

        $accounts = BankAccount::query()
            ->where('is_active', true)
            ->when($this->companyFilter !== '', fn (Builder $q) => $q->where('company_id', (int) $this->companyFilter))
            ->with('company:id,name')
            ->orderBy('company_id')
            ->orderBy('currency')
            ->orderBy('name')
            ->get();

        if ($accounts->isEmpty()) {
            return collect();
        }

        $ids = $accounts->pluck('id');

        $txCounts = BankTransaction::query()
            ->whereBetween('value_date', [$start, $end])
            ->whereIn('bank_account_id', $ids)
            ->selectRaw('bank_account_id, COUNT(*) as tx_count')
            ->groupBy('bank_account_id')
            ->pluck('tx_count', 'bank_account_id');

        $attempts = BankImportAttempt::query()
            ->with('user:id,name')
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->whereIn('bank_account_id', $ids)
            ->orderByDesc('attempted_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('bank_account_id');

        $imports = BankStatementImport::query()
            ->with('importedBy:id,name')
            ->whereIn('bank_account_id', $ids)
            ->whereIn('id', function ($query) use ($start, $end) {
                $query->select('bank_statement_import_id')
                    ->from('bank_transactions')
                    ->whereBetween('value_date', [$start, $end]);
            })
            ->orderByDesc('imported_at')
            ->orderByDesc('id')
            ->get()
            ->unique('bank_account_id')
            ->keyBy('bank_account_id');

        return $accounts->map(function (BankAccount $account) use ($txCounts, $attempts, $imports, $isPast) {
            $count = (int) ($txCounts[$account->id] ?? 0);
            $rows = $attempts->get($account->id, collect());
            $latest = $rows->first();
            $import = $imports->get($account->id);
            $covered = $count > 0 || $latest !== null;

            return [
                'id' => $account->id,
                'company_id' => $account->company_id,
                'company' => $account->company?->name ?? 'Spółka',
                'label' => $account->shortLabel(),
                'bank' => $account->bankLabel() ?: ($account->name ?: 'Rachunek'),
                'last4' => $account->ibanLast4(),
                'iban' => $account->iban ?: $account->account_identification,
                'currency' => $account->currency,
                'tone' => $covered ? 'ok' : ($isPast ? 'gap' : 'partial'),
                'transactions' => $count,
                'last_import_at' => $import?->imported_at?->format('Y-m-d H:i'),
                'last_import_by' => $import?->importedBy?->name,
                'last_import_file' => $import?->original_filename,
                'latest_outcome' => $latest?->outcome,
                'latest_at' => $latest?->attempted_at?->format('Y-m-d H:i'),
                'latest_by' => $latest?->user?->name,
                'latest_label' => $latest?->outcomeLabel(),
            ];
        })->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $coverage
     * @param  Collection<int, Company>  $companies
     * @return array{covered: int, total: int, tone: string}
     */
    private function coverageSummary(Collection $coverage, Collection $companies): array
    {
        $total = $coverage->count();
        $covered = $coverage->where('tone', 'ok')->count();
        $withAccounts = $coverage->pluck('company_id')->unique();
        $bareCompanies = $companies->whereNotIn('id', $withAccounts);
        $isPast = $this->period < now()->format('Y-m');
        $tone = 'ok';
        if ($covered < $total || $bareCompanies->isNotEmpty()) {
            $tone = ($coverage->contains(fn (array $row) => $row['tone'] === 'gap') || ($isPast && $bareCompanies->isNotEmpty()))
                ? 'gap'
                : 'partial';
        }

        return [
            'covered' => $covered,
            'total' => $total,
            'tone' => $tone,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function categoryFilterOptions(): array
    {
        if ($this->categoryGroupFilter !== '') {
            return CostTaxonomy::leavesForGroup($this->categoryGroupFilter);
        }

        return CostTaxonomy::leafOptions();
    }

    private function pickerSelectedCategory(): ?string
    {
        if ($this->categoryPickerFor === null) {
            return null;
        }

        $target = $this->resolvePickerTarget($this->categoryPickerFor, false);
        if ($target === null) {
            return null;
        }

        return $target['kind'] === 'split'
            ? $target['split']->category
            : $target['transaction']->category;
    }

    private function pickerSelectedConcernableId(): ?int
    {
        if ($this->concernablePickerFor === null) {
            return null;
        }

        $target = $this->resolvePickerTarget($this->concernablePickerFor, false);
        if ($target === null) {
            return null;
        }

        $id = $target['kind'] === 'split'
            ? $target['split']->concernable_id
            : $target['transaction']->concernable_id;

        return $id ? (int) $id : null;
    }

    private function pickerSelectedConcernableType(): ?string
    {
        if ($this->concernablePickerFor === null) {
            return null;
        }

        $target = $this->resolvePickerTarget($this->concernablePickerFor, false);
        if ($target === null) {
            return null;
        }

        return $target['kind'] === 'split'
            ? $target['split']->concernable_type
            : $target['transaction']->concernable_type;
    }

    /**
     * Klucz pickera: "123" = rodzic, "s:456" = podpozycja.
     *
     * @return ($abort is true ? array{kind: 'tx', transaction: BankTransaction}|array{kind: 'split', split: BankTransactionSplit, transaction: BankTransaction} : array{kind: 'tx', transaction: BankTransaction}|array{kind: 'split', split: BankTransactionSplit, transaction: BankTransaction}|null)
     */
    private function resolvePickerTarget(string $for, bool $abort = true): ?array
    {
        if (str_starts_with($for, 's:')) {
            $id = substr($for, 2);
            if (! ctype_digit($id)) {
                abort_if($abort, 404);

                return null;
            }
            $split = BankTransactionSplit::query()->with('bankTransaction')->find($id);
            if (! $split || ! $split->bankTransaction) {
                abort_if($abort, 404);

                return null;
            }

            return [
                'kind' => 'split',
                'split' => $split,
                'transaction' => $split->bankTransaction,
            ];
        }

        if (! ctype_digit($for)) {
            abort_if($abort, 404);

            return null;
        }

        $tx = BankTransaction::query()->withCount('splits')->find((int) $for);
        if (! $tx) {
            abort_if($abort, 404);

            return null;
        }

        return [
            'kind' => 'tx',
            'transaction' => $tx,
        ];
    }

    /**
     * @return class-string
     */
    private function concernableModelClass(string $type): string
    {
        return match ($type) {
            'project' => Project::class,
            'employee' => Employee::class,
            'vehicle' => Vehicle::class,
            'accommodation' => Accommodation::class,
            'logistics_event' => LogisticsEvent::class,
            default => throw new \InvalidArgumentException('Unknown concernable type'),
        };
    }

    private function linkPickerHubTransactionId(): ?int
    {
        if ($this->linkPickerFor === null) {
            return null;
        }

        $target = $this->resolvePickerTarget($this->linkPickerFor, false);

        return $target ? (int) $target['transaction']->id : null;
    }

    /**
     * Propozycje do pickera CostLink (koszt / KSeF) w wierszu wyciągu.
     *
     * @return Collection<int, array{id: int, label: string, meta?: string}>
     */
    protected function linkPickerOptions(CostMatchingService $matching): Collection
    {
        if ($this->linkPickerFor === null) {
            return collect();
        }

        $target = $this->resolvePickerTarget($this->linkPickerFor, false);
        if ($target === null) {
            return collect();
        }

        $tx = $target['transaction'];
        $term = trim($this->linkPickerSearch);

        if ($this->linkPickerKind === 'ksef') {
            if ($term !== '') {
                return KsefInvoice::query()
                    ->where('company_id', $tx->company_id)
                    ->where(function (Builder $q) use ($term) {
                        $q->where('invoice_number', 'like', '%'.$term.'%')
                        ->orWhere('seller_name', 'like', '%'.$term.'%')
                        ->orWhere('seller_nip', 'like', '%'.$term.'%')
                        ->orWhere('ksef_number', 'like', '%'.$term.'%');
                    AmountSearch::apply($q, 'gross_amount', $term);
                })
                    ->orderByDesc('issue_date')
                    ->limit(40)
                    ->get()
                    ->map(fn (KsefInvoice $invoice) => [
                        'id' => $invoice->id,
                        'label' => $invoice->invoice_number
                            .($invoice->seller_name ? ' · '.$invoice->seller_name : ''),
                        'meta' => number_format((float) $invoice->gross_amount, 2, ',', ' ')
                            .' '.($invoice->currency ?: '')
                            .($invoice->issue_date ? ' · '.$invoice->issue_date->format('Y-m-d') : ''),
                    ]);
            }

            return $matching->suggestInvoices($tx, 12)->map(fn (KsefInvoice $invoice) => [
                'id' => $invoice->id,
                'label' => $invoice->invoice_number
                    .($invoice->seller_name ? ' · '.$invoice->seller_name : ''),
                'meta' => number_format((float) $invoice->gross_amount, 2, ',', ' ')
                    .' '.($invoice->currency ?: '')
                    .($invoice->issue_date ? ' · '.$invoice->issue_date->format('Y-m-d') : ''),
            ]);
        }

        if ($term !== '') {
            return CostEntry::query()
                ->where(function (Builder $q) use ($tx) {
                    $q->where('company_id', $tx->company_id)->orWhereNull('company_id');
                })
                ->where('financially_irrelevant', false)
                ->where(function (Builder $q) use ($term) {
                    $q->where('name', 'like', '%'.$term.'%')
                        ->orWhere('comment', 'like', '%'.$term.'%');
                    AmountSearch::apply($q, 'amount', $term);
                })
                ->orderByDesc('id')
                ->limit(40)
                ->get()
                ->map(fn (CostEntry $entry) => [
                    'id' => $entry->id,
                    'label' => (string) $entry->name,
                    'meta' => collect([
                        $entry->amount() !== null
                            ? number_format((float) $entry->amount(), 2, ',', ' ').' '.($entry->currency() ?: '')
                            : null,
                        $entry->period_label ?? null,
                        $entry->source_type_label,
                    ])->filter()->implode(' · '),
                ]);
        }

        return $matching->suggestCosts($tx, 12)->map(fn (CostEntry $entry) => [
            'id' => $entry->id,
            'label' => (string) $entry->name,
            'meta' => collect([
                $entry->amount() !== null
                    ? number_format((float) $entry->amount(), 2, ',', ' ').' '.($entry->currency() ?: '')
                    : null,
                $entry->period_label ?? null,
                $entry->source_type_label,
            ])->filter()->implode(' · '),
        ]);
    }

    /**
     * Lista obiektów do pickera „Dotyczy”.
     * Szukanie lokalne (Alpine) nie odpala Livewire; Enter ustawia concernableSearch i filtruje w DB.
     *
     * @return Collection<int, array{id: int, label: string}>
     */
    protected function concernableOptions(): Collection
    {
        if ($this->concernablePickerFor === null) {
            return collect();
        }

        $term = trim($this->concernableSearch);
        $type = $this->concernablePickerType;
        $limit = $term === '' ? 80 : 40;

        return match ($type) {
            'project' => Project::query()
                ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
                ->orderBy('name')
                ->limit($limit)
                ->get(['id', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => $p->name]),
            'employee' => Employee::query()
                ->when($term !== '', function ($q) use ($term) {
                    $q->where(function ($inner) use ($term) {
                        $inner->where('first_name', 'like', '%'.$term.'%')
                            ->orWhere('last_name', 'like', '%'.$term.'%')
                            ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ['%'.$term.'%']);
                    });
                })
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->limit($limit)
                ->get(['id', 'first_name', 'last_name'])
                ->map(fn (Employee $e) => ['id' => $e->id, 'label' => $e->full_name]),
            'vehicle' => Vehicle::query()
                ->when($term !== '', fn ($q) => $q->where('registration_number', 'like', '%'.$term.'%'))
                ->orderBy('registration_number')
                ->limit($limit)
                ->get(['id', 'registration_number'])
                ->map(fn (Vehicle $v) => ['id' => $v->id, 'label' => $v->registration_number]),
            'accommodation' => Accommodation::query()
                ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
                ->orderBy('name')
                ->limit($limit)
                ->get(['id', 'name'])
                ->map(fn (Accommodation $a) => ['id' => $a->id, 'label' => $a->name ?: ('Mieszkanie #'.$a->id)]),
            'logistics_event' => LogisticsEvent::query()
                ->when($term !== '', function ($q) use ($term) {
                    if (ctype_digit($term)) {
                        $q->where('id', (int) $term);
                    } else {
                        $q->where('notes', 'like', '%'.$term.'%');
                    }
                })
                ->latest('event_date')
                ->limit($limit)
                ->get(['id', 'event_date', 'type'])
                ->map(fn (LogisticsEvent $e) => [
                    'id' => $e->id,
                    'label' => 'Wyjazd #'.$e->id
                        .($e->event_date ? ' · '.$e->event_date->format('Y-m-d') : ''),
                ]),
            default => collect(),
        };
    }

    private function filteredQuery(): Builder
    {
        return BankTransaction::query()
            ->when($this->search !== '', function (Builder $q) {
                $term = '%'.$this->search.'%';
                $q->where(function (Builder $inner) use ($term) {
                    $inner->where('information', 'like', $term)
                        ->orWhere('title', 'like', $term)
                        ->orWhere('counterparty_name', 'like', $term)
                        ->orWhere('counterparty_iban', 'like', $term)
                        ->orWhere('customer_reference', 'like', $term)
                        ->orWhere('bank_reference', 'like', $term);
                    AmountSearch::apply($inner, 'amount', $this->search);
                    if (AmountSearch::matches($this->search)) {
                        $inner->orWhereHas('splits', function (Builder $splits) {
                            AmountSearch::whereAmount($splits, 'amount', $this->search);
                        });
                    }
                });
            })
            ->when($this->companyFilter !== '', fn (Builder $q) => $q->where('company_id', (int) $this->companyFilter))
            ->when($this->accountFilter !== '', fn (Builder $q) => $q->where('bank_account_id', (int) $this->accountFilter))
            ->when($this->sideFilter !== '', fn (Builder $q) => $q->where('debit_credit', $this->sideFilter))
            ->when($this->period !== '', function (Builder $q) {
                $this->normalizePeriod();
                [$year, $month] = array_map('intval', explode('-', $this->period));
                // Nawigacja miesiąca = data operacji bankowej (value_date), nie okres P&L.
                $q->whereYear('value_date', $year)->whereMonth('value_date', $month);
            })
            ->when($this->currencyFilter !== '', fn (Builder $q) => $q->where('currency', $this->currencyFilter))
            ->when($this->categoryGroupFilter !== '', function (Builder $q) {
                $leaves = array_keys(CostTaxonomy::leavesForGroup($this->categoryGroupFilter));
                $q->whereIn('category', $leaves);
            })
            ->when($this->categoryFilter !== '', function (Builder $q) {
                $cat = $this->categoryFilter;
                $q->where(function (Builder $inner) use ($cat) {
                    $inner->where('category', $cat)
                        ->orWhereHas('splits', fn (Builder $s) => $s->where('category', $cat));
                });
            })
            ->when($this->irrelevantFilter === 'yes', fn (Builder $q) => $q->where('financially_irrelevant', true))
            ->when($this->irrelevantFilter === 'no', fn (Builder $q) => $q->where('financially_irrelevant', false))
            ->when($this->classificationFilter === 'missing', function (Builder $q) {
                $q->where('debit_credit', BankTransaction::DEBIT)
                    ->where('financially_irrelevant', false)
                    ->where(function (Builder $inner) {
                        $inner->where(function (Builder $unsplit) {
                            $unsplit->whereDoesntHave('splits')
                                ->where(fn (Builder $c) => $c->whereNull('category')->orWhere('category', ''));
                        })->orWhereHas('splits', fn (Builder $s) => $s->whereNull('category')->orWhere('category', ''));
                    });
            })
            ->when($this->classificationFilter === 'done', function (Builder $q) {
                $q->where(function (Builder $inner) {
                    $inner->where('financially_irrelevant', true)
                        ->orWhere(function (Builder $ok) {
                            $ok->whereDoesntHave('splits')
                                ->whereNotNull('category')
                                ->where('category', '!=', '');
                        })
                        ->orWhere(function (Builder $splitOk) {
                            $splitOk->whereHas('splits')
                                ->whereDoesntHave('splits', fn (Builder $s) => $s->whereNull('category')->orWhere('category', ''));
                        });
                });
            });
    }

    private function assertCanUpdate(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && (
                $user->hasPermission('cost-links.update')
                || $user->hasPermission('cost-registry.update')
            ),
            403
        );
    }
}
