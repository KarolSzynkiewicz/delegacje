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
use App\Models\Department;
use App\Models\Employee;
use App\Models\KsefInvoice;
use App\Models\LogisticsEvent;
use App\Models\Project;
use App\Models\Vehicle;
use App\Services\Bank\BankImportAttemptLogger;
use App\Services\Bank\PaymentCodeProposer;
use App\Services\CostMatchingService;
use App\Support\AmountSearch;
use App\Support\CostMpk;
use App\Support\CostTaxonomy;
use App\Support\Export\BankTransactionCsv;
use App\Support\Export\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    /** Zakres kwoty operacji (wartość bezwzględna). */
    #[Url(except: '')]
    public string $amountMin = '';

    #[Url(except: '')]
    public string $amountMax = '';

    /** Widok miesięczny P&L: RRRR-MM (miesiąc rozliczeniowy). */
    #[Url(as: 'period', except: '')]
    public string $period = '';

    /** Rachunek, którego popover pokrycia jest otwarty. */
    public ?int $coverageAccountId = null;

    /** Szczegóły operacji w modalu — bez zejścia ze listy i filtrów. */
    public ?int $detailId = null;

    /** table | cards | both — jedna warstwa wierszy, żeby morph nie woził ukrytego układu. */
    public string $listLayout = 'both';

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

    /** Fraza w tytule operacji (kolumna Nazwa). */
    #[Url(as: 'title', except: '')]
    public string $titleFilter = '';

    /** Fraza w nazwie, IBAN albo BIC drugiej strony. */
    #[Url(as: 'party', except: '')]
    public string $counterpartyFilter = '';

    /** Krótki typ z wyciągu: card, transfer (SEPA, Instant i przelew), fx, other. */
    #[Url(as: 'type', except: '')]
    public string $typeFilter = '';

    /** Rodzaj pliku źródłowego: mt940, pdf, csv. */
    #[Url(as: 'src', except: '')]
    public string $sourceKindFilter = '';

    /** Bank źródła: kod z rachunku albo z formatu importu. */
    #[Url(as: 'bank', except: '')]
    public string $sourceBankFilter = '';

    #[Url(except: '')]
    public string $categoryGroupFilter = '';

    #[Url(except: '')]
    public string $categoryFilter = '';

    #[Url(except: '')]
    public string $irrelevantFilter = '';

    #[Url(except: '')]
    public string $classificationFilter = '';

    /** yes | no | '' — wgrany plik FV (tx lub split). */
    #[Url(except: '')]
    public string $invoiceFileFilter = '';

    /** yes | no | '' — podpięty KSeF. */
    #[Url(except: '')]
    public string $ksefFilter = '';

    /** yes | no | '' — wypełnione uzasadnienie (notes). */
    #[Url(except: '')]
    public string $notesFilter = '';

    /** yes | no | '' — link do rejestru kosztów (CostEntry). */
    #[Url(except: '')]
    public string $costLinkFilter = '';

    /** Fraza w uzasadnieniu (notes, także podpozycje). */
    #[Url(except: '')]
    public string $docsSearch = '';

    #[Url(except: 'value_date')]
    public string $sortField = 'value_date';

    #[Url(except: 'desc')]
    public string $sortDirection = 'desc';

    /** @var list<int|string> */
    public array $selectedIds = [];

    public ?string $categoryPickerFor = null;

    public ?string $concernablePickerFor = null;

    public string $concernablePickerType = 'project';

    public string $concernableSearch = '';

    public ?string $mpkPickerFor = null;

    public string $mpkPickerType = 'company';

    public string $mpkSearch = '';

    /** Klucz pickera linków CostLink: "123" / "s:456". */
    public ?string $linkPickerFor = null;

    /** cost | ksef */
    public string $linkPickerKind = 'cost';

    public string $linkPickerSearch = '';

    /** Zakres kwoty w pickerze kosztu i faktury KSeF. */
    public string $linkAmountMin = '';

    public string $linkAmountMax = '';

    /** Tylko koszty bez pełnego pokrycia linkiem bankowym. */
    public bool $linkOnlyFree = true;

    /** Alias źródła (CostEntry::SOURCE_*) albo pusty. */
    public string $linkSource = '';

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
        if (in_array($this->typeFilter, ['sepa', 'sepa_instant'], true)) {
            $this->typeFilter = 'transfer';
        }
        $this->listLayout = $this->resolveListLayout();
    }

    public function setListLayout(string $layout): void
    {
        abort_unless(in_array($layout, ['table', 'cards'], true), 422);
        $this->listLayout = $layout;
    }

    private function resolveListLayout(): string
    {
        if (app()->runningUnitTests()) {
            return 'both';
        }

        $cookie = (string) request()->cookie('bank_ops_layout');
        if (in_array($cookie, ['table', 'cards'], true)) {
            return $cookie;
        }

        $ua = (string) request()->userAgent();

        return preg_match('/Mobile|Android|iPhone|iPod|webOS|BlackBerry|IEMobile|Opera Mini/i', $ua) === 1
            ? 'cards'
            : 'table';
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
            if ($split->activeCostLinks()->where('match_method', PaymentCodeProposer::METHOD_ZX)->exists()) {
                $this->splitRows[(int) $id]['amount'] = number_format((float) $split->amount, 2, ',', ' ');
                $this->addError($attribute, 'Aby zmienić kwotę z paczki ZX, najpierw odłącz koszt.');

                return;
            }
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
        if (str_ends_with($property, 'Filter') || in_array($property, ['search', 'docsSearch', 'period', 'amountMin', 'amountMax'], true)) {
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

    /**
     * Objęty CSV wybranego miesiąca (value_date) z uwzględnieniem aktywnych filtrów.
     */
    public function exportCsv(): StreamedResponse
    {
        $user = auth()->user();
        abort_unless($user !== null && $user->hasPermission('bank-transactions.view'), 403);

        $this->normalizePeriod();

        $query = $this->filteredQuery()
            ->with([
                'company:id,name,nip',
                'bankAccount:id,company_id,name,iban,account_identification,bank_code,currency',
                'import:id,format,original_filename,statement_number,statement_sequence,imported_at,currency,transaction_reference',
                'mpkProject:id,name',
                'concerns',
                'activeCostLinks.costEntry:id,mpk_type,mpk_id',
            ])
            ->orderBy('value_date')
            ->orderBy('id');

        $filename = 'wyciagi-'.$this->period.'.csv';

        return Csv::streamDownload(
            $query,
            BankTransactionCsv::headers(),
            fn (BankTransaction $tx): array => BankTransactionCsv::map($tx),
            $filename,
        );
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search',
            'companyFilter',
            'accountFilter',
            'sideFilter',
            'amountMin',
            'amountMax',
            'currencyFilter',
            'titleFilter',
            'counterpartyFilter',
            'typeFilter',
            'sourceKindFilter',
            'sourceBankFilter',
            'categoryGroupFilter',
            'categoryFilter',
            'irrelevantFilter',
            'classificationFilter',
            'invoiceFileFilter',
            'ksefFilter',
            'notesFilter',
            'costLinkFilter',
            'docsSearch',
        ]);
        $this->resetPage();
    }

    /**
     * Czyści filtry pojedynczej kolumny (lejki przy Data/Kwota/…).
     * `search` zdejmowany tylko z trybu all (clearFilters).
     */
    public function applyAmountFilter(string $side, string $currency, string $min, string $max): void
    {
        $this->sideFilter = in_array($side, ['D', 'C'], true) ? $side : '';
        $currency = strtoupper(trim($currency));
        $this->currencyFilter = preg_match('/^[A-Z]{3}$/', $currency) === 1 ? $currency : '';
        $this->amountMin = trim($min);
        $this->amountMax = trim($max);
        $this->resetPage();
    }

    public function clearColumnFilter(string $mode): void
    {
        $fields = match ($mode) {
            'amount', 'side', 'currency' => ['sideFilter', 'amountMin', 'amountMax', 'currencyFilter'],
            'name', 'account' => ['companyFilter', 'accountFilter'],
            'title' => ['titleFilter'],
            'counterparty' => ['counterpartyFilter'],
            'type' => ['typeFilter'],
            'source' => ['sourceKindFilter', 'sourceBankFilter'],
            'category' => ['categoryGroupFilter', 'categoryFilter', 'classificationFilter'],
            'irrelevant' => ['irrelevantFilter'],
            'invoice_file' => ['invoiceFileFilter'],
            'ksef' => ['ksefFilter'],
            'notes' => ['notesFilter', 'docsSearch'],
            'docs' => ['invoiceFileFilter', 'ksefFilter', 'notesFilter', 'docsSearch'],
            'cost' => ['costLinkFilter'],
            // legacy zone keys (gdyby coś jeszcze wołało)
            'bank' => ['companyFilter', 'accountFilter', 'sideFilter', 'currencyFilter'],
            'classification' => ['categoryGroupFilter', 'categoryFilter', 'irrelevantFilter', 'classificationFilter'],
            default => [],
        };

        if ($fields === []) {
            return;
        }

        $this->reset($fields);
        $this->resetPage();
    }

    public function hasActiveFilters(): bool
    {
        return $this->activeFilterCount() > 0;
    }

    public function activeFilterCount(): int
    {
        return count($this->activeFilterKeys());
    }

    /**
     * @return list<string>
     */
    public function activeFilterKeys(): array
    {
        $keys = [];
        if ($this->search !== '') {
            $keys[] = 'search';
        }
        if ($this->companyFilter !== '') {
            $keys[] = 'company';
        }
        if ($this->accountFilter !== '') {
            $keys[] = 'account';
        }
        if ($this->sideFilter !== '') {
            $keys[] = 'side';
        }
        if ($this->amountMin !== '') {
            $keys[] = 'amount_min';
        }
        if ($this->amountMax !== '') {
            $keys[] = 'amount_max';
        }
        if ($this->currencyFilter !== '') {
            $keys[] = 'currency';
        }
        if ($this->titleFilter !== '') {
            $keys[] = 'title';
        }
        if ($this->counterpartyFilter !== '') {
            $keys[] = 'counterparty';
        }
        if ($this->typeFilter !== '') {
            $keys[] = 'type';
        }
        if ($this->sourceKindFilter !== '') {
            $keys[] = 'source_kind';
        }
        if ($this->sourceBankFilter !== '') {
            $keys[] = 'source_bank';
        }
        if ($this->categoryGroupFilter !== '') {
            $keys[] = 'category_group';
        }
        if ($this->categoryFilter !== '') {
            $keys[] = 'category';
        }
        if ($this->irrelevantFilter !== '') {
            $keys[] = 'irrelevant';
        }
        if ($this->classificationFilter !== '') {
            $keys[] = 'classification';
        }
        if ($this->invoiceFileFilter !== '') {
            $keys[] = 'invoice_file';
        }
        if ($this->ksefFilter !== '') {
            $keys[] = 'ksef';
        }
        if ($this->notesFilter !== '') {
            $keys[] = 'notes';
        }
        if ($this->costLinkFilter !== '') {
            $keys[] = 'cost';
        }
        if ($this->docsSearch !== '') {
            $keys[] = 'docs_search';
        }

        return $keys;
    }

    /**
     * Klucze filtrów należące do kolumny (do lejka w drugim wierszu nagłówka).
     *
     * @return list<string>
     */
    public function columnFilterChipKeys(string $column): array
    {
        return match ($column) {
            'amount', 'side', 'currency' => ['side', 'amount_min', 'amount_max', 'currency'],
            'name', 'account' => ['company', 'account'],
            'title' => ['title'],
            'counterparty' => ['counterparty'],
            'type' => ['type'],
            'source' => ['source_kind', 'source_bank'],
            'category' => ['category_group', 'category', 'classification'],
            'irrelevant' => ['irrelevant'],
            'invoice_file' => ['invoice_file'],
            'ksef' => ['ksef'],
            'notes' => ['notes', 'docs_search'],
            'docs' => ['invoice_file', 'ksef', 'notes', 'docs_search'],
            'cost' => ['cost'],
            'bank' => ['company', 'account', 'side', 'currency'],
            'classification' => ['category_group', 'category', 'irrelevant', 'classification'],
            default => [],
        };
    }

    public function columnHasActiveFilters(string $column, ?array $activeKeys = null): bool
    {
        return array_intersect($this->columnFilterChipKeys($column), $activeKeys ?? $this->activeFilterKeys()) !== [];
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
        if (! in_array($field, ['value_date', 'amount', 'counterparty_name', 'transaction_type'], true)) {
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
        // Kategorie P&L są na podpozycjach — na rodzicu po podziale tylko tryb „wszystkie”.
        if ($target['kind'] === 'tx' && $target['transaction']->isSplit()) {
            return;
        }
        if ($target['kind'] === 'all_splits' && ! $target['transaction']->isSplit()) {
            return;
        }
        $this->concernablePickerFor = null;
        $this->mpkPickerFor = null;
        $this->linkPickerFor = null;
        $this->categoryPickerFor = $for;
    }

    public function closeCategoryPicker(): void
    {
        $this->categoryPickerFor = null;
    }

    public function pickCategory(string $leaf, ?string $for = null): void
    {
        $this->assertCanUpdate();
        abort_unless(CostTaxonomy::isValid($leaf), 422);
        if (filled($for)) {
            $this->categoryPickerFor = $for;
        }
        abort_unless($this->categoryPickerFor !== null, 400);

        $target = $this->resolvePickerTarget($this->categoryPickerFor);
        $bulkIds = $this->bulkCategoryTransactionIds($target);
        if ($bulkIds !== []) {
            foreach ($bulkIds as $transactionId) {
                $this->applyCategoryToTransaction($transactionId, $leaf);
            }
            $parentId = (int) $target['transaction']->id;
        } elseif ($target['kind'] === 'all_splits') {
            $parentId = $this->applyCategoryToSplits((int) $target['transaction']->id, $leaf);
        } elseif ($target['kind'] === 'split') {
            $target['split']->update(['category' => $leaf]);
            CostMpk::refresh($target['split']->fresh(['activeCostLinks.costEntry']));
            $parentId = (int) $target['split']->bank_transaction_id;
        } else {
            $parentId = $this->applyCategoryToTransaction((int) $target['transaction']->id, $leaf);
        }
        $this->categoryPickerFor = null;
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'category');
    }

    public function toggleSelectPage(): void
    {
        $this->assertCanUpdate();
        $pageIds = $this->currentPageTransactionIds();
        $selected = $this->normalizedSelectedIds();
        $allSelected = $pageIds !== [] && array_diff($pageIds, $selected) === [];
        $this->selectedIds = $allSelected
            ? array_values(array_diff($selected, $pageIds))
            : array_values(array_unique([...$selected, ...$pageIds]));
    }

    public function clearSelectedIds(): void
    {
        $this->selectedIds = [];
    }

    public function openConcernablePicker(string $for): void
    {
        $this->assertCanUpdate();
        $target = $this->resolvePickerTarget($for);
        if ($target['kind'] === 'tx' && $target['transaction']->isSplit()) {
            return;
        }
        $this->categoryPickerFor = null;
        $this->mpkPickerFor = null;
        $this->linkPickerFor = null;
        $this->concernablePickerFor = $for;
        $owner = $target['kind'] === 'split' ? $target['split'] : $target['transaction'];
        $first = $owner->concernItems()[0]['type'] ?? $owner->concernable_type;
        $type = (string) ($first ?? '');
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
        $this->mpkPickerFor = null;
        $this->linkPickerFor = $for;
        $this->linkPickerKind = $kind;
        $this->linkPickerSearch = '';
        $this->linkSource = '';
        $this->linkOnlyFree = true;
        $target = $this->resolvePickerTarget($for, false);
        // Koszt: zawęż do kwoty pozycji. KSeF: bez sztywnego od=do (FV rzadko = przelew co do grosza).
        if ($kind === 'cost' && $target !== null) {
            $amount = $target['kind'] === 'split'
                ? (float) $target['split']->amount
                : (float) $target['transaction']->amount;
            if ($amount <= 0.009 && $target['kind'] === 'split') {
                $amount = (float) $target['transaction']->amount;
            }
            $formatted = number_format(max(0, $amount), 2, ',', '');
            $this->linkAmountMin = $formatted;
            $this->linkAmountMax = $formatted;
        } else {
            $this->linkAmountMin = '';
            $this->linkAmountMax = '';
        }
        $this->resetErrorBag('link');
    }

    public function closeLinkPicker(): void
    {
        $this->linkPickerFor = null;
        $this->linkPickerSearch = '';
        $this->linkAmountMin = '';
        $this->linkAmountMax = '';
        $this->linkSource = '';
        $this->linkOnlyFree = true;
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
        // Na podpozycji z kwotą 0 linkuj na całej operacji — inaczej kwota linku wychodzi 0.
        $split = $target['kind'] === 'split' ? $target['split'] : null;
        if ($split !== null && (float) $split->amount <= 0.009) {
            $split = null;
        }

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

    public function confirmCostLink(int $linkId, CostMatchingService $matching, string $axis = ''): void
    {
        $this->assertCanUpdate();
        $link = $this->proposalOnAxis($linkId, $axis);
        $this->confirmProposals([$link], $matching);
    }

    public function rejectCostLink(int $linkId, CostMatchingService $matching, string $axis = ''): void
    {
        $this->assertCanUpdate();
        $link = $this->proposalOnAxis($linkId, $axis);
        $matching->reject($link, auth()->user());
        $this->dispatch('bank-tx-saved', id: (int) $link->bank_transaction_id, field: 'cost_link');
        $this->dispatch('bank-proposals-reviewed', accepted: false, count: 1);
    }

    public function confirmVisibleProposals(CostMatchingService $matching): void
    {
        $this->assertCanUpdate();
        $this->normalizePeriod();
        $page = $this->filteredQuery()
            ->with('activeCostLinks')
            ->orderBy($this->sortField, $this->sortDirection === 'asc' ? 'asc' : 'desc')
            ->orderBy('id', 'desc')
            ->paginate(30);

        $this->confirmProposals($page->getCollection()
            ->flatMap(fn (BankTransaction $tx) => $tx->activeCostLinks)
            ->where('status', CostLink::STATUS_PROPOSED)
            ->whereNotNull('cost_entry_id'), $matching);
    }

    /** Koszt i KSeF zatwierdza się osobno, nawet gdy siedziały na jednym wierszu. */
    private function proposalOnAxis(int $linkId, string $axis): CostLink
    {
        $link = CostLink::query()->findOrFail($linkId);
        abort_unless($link->bank_transaction_id !== null, 404);
        abort_unless($link->status === CostLink::STATUS_PROPOSED, 422);

        $axis = $axis !== ''
            ? $axis
            : ($link->ksef_invoice_id && ! $link->cost_entry_id ? 'ksef' : 'cost');
        abort_unless(in_array($axis, ['cost', 'ksef'], true), 422);

        if ($link->cost_entry_id && $link->ksef_invoice_id) {
            $document = app(PaymentCodeProposer::class)->separateDocument($link, auth()->user());
            abort_unless($document instanceof CostLink, 422);
            $link = $axis === 'ksef' ? $document : $link->refresh();
        }

        abort_unless(
            $axis === 'ksef' ? $link->ksef_invoice_id !== null : $link->cost_entry_id !== null,
            422,
        );

        return $link;
    }

    /** @param  iterable<CostLink>  $links */
    private function confirmProposals(iterable $links, CostMatchingService $matching): void
    {
        $actor = auth()->user();
        $confirmed = [];
        $categories = [];

        foreach ($links as $link) {
            if ($link->cost_entry_id && $link->ksef_invoice_id) {
                app(PaymentCodeProposer::class)->separateDocument($link, $actor);
                $link->refresh();
            }
            $matching->confirm($link, $actor);
            $confirmed[] = $link->id;

            // Animuj tylko kategorię zapisaną przez to powiązanie na właściwej pozycji.
            $relation = $link->bank_transaction_split_id ? 'bankTransactionSplit' : 'bankTransaction';
            $target = $link->relationLoaded($relation) ? $link->getRelation($relation) : null;
            if ($target?->wasChanged('category')) {
                $categories[$link->id] = CostTaxonomy::shortLabel($target->category);
            }
        }

        if ($confirmed !== []) {
            $this->dispatch('bank-proposals-reviewed',
                accepted: true,
                count: count($confirmed),
                linkIds: $confirmed,
                categories: $categories,
            );
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    private function bankListRelations(): array
    {
        return array_merge([
            'company:id,name',
            'bankAccount:id,name,iban,account_identification,bank_code,currency',
            'import:id,format,original_filename',
            'concernable',
            'concerns.concernable',
            'mpkProject:id,name',
            'splits.concernable',
            'splits.concerns.concernable',
            'splits.mpkProject:id,name',
        ], $this->bankListLinkRelations());
    }

    /**
     * Relacje linków — po proposeForPage wystarczy przeładować te ścieżki.
     *
     * @return array<int|string, mixed>
     */
    private function bankListLinkRelations(): array
    {
        return [
            'splits.activeCostLinks.ksefInvoice:id,invoice_number,company_id,gross_amount,currency,issue_date,seller_name',
            'splits.activeCostLinks.costEntry:id,name,source_type,source_id,amount,currency,period_year,period_month,company_id,payment_code,payment_batch_id,mpk_type,mpk_id,concernable_type,concernable_id',
            'splits.activeCostLinks.costEntry.concerns.concernable',
            'splits.activeCostLinks.costEntry.paymentBatch:id,payment_code',
            'activeCostLinks.ksefInvoice:id,invoice_number,company_id,gross_amount,currency,issue_date,seller_name',
            'activeCostLinks.costEntry:id,name,source_type,source_id,amount,currency,period_year,period_month,company_id,payment_code,payment_batch_id,mpk_type,mpk_id,concernable_type,concernable_id',
            'activeCostLinks.costEntry.concerns.concernable',
            'activeCostLinks.costEntry.paymentBatch:id,payment_code',
        ];
    }

    /**
     * Podziel operację na N równych podpozycji (domyślnie 2).
     *
     * @param  bool  $spreadPeriods  true = kolejne miesiące; false = ten sam okres.
     * @param  string|null  $startPeriod  Y-m pierwszego okresu (kaskada / wspólny).
     */
    public function splitTransaction(int $id, int $parts = 2, bool $spreadPeriods = true, ?string $startPeriod = null): void
    {
        $this->assertCanUpdate();
        $tx = BankTransaction::query()->findOrFail($id);
        if ($tx->isSplit()) {
            return;
        }
        try {
            $tx->splitInto($parts, $spreadPeriods, $startPeriod);
        } catch (\InvalidArgumentException) {
            return;
        }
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

    public function clearConcernable(?string $for = null): void
    {
        $this->assertCanUpdate();
        if (filled($for)) {
            $this->concernablePickerFor = $for;
        }
        abort_unless($this->concernablePickerFor !== null, 400);
        $target = $this->resolvePickerTarget($this->concernablePickerFor);
        $sync = app(\App\Services\BankConcernSync::class);
        if ($target['kind'] === 'split') {
            $sync->clear($target['split']);
            CostMpk::refresh($target['split']->fresh(['concerns', 'activeCostLinks.costEntry']));
            $parentId = (int) $target['split']->bank_transaction_id;
        } else {
            $sync->clear($target['transaction']);
            $target['transaction']->forceFill(['classification_manual' => true])->saveQuietly();
            CostMpk::refresh($target['transaction']->fresh(['concerns', 'activeCostLinks.costEntry']));
            $parentId = (int) $target['transaction']->id;
        }
        $this->concernablePickerFor = null;
        $this->concernableSearch = '';
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'concernable');
    }

    public function pickConcernable(int $targetId, ?string $for = null, ?string $type = null): void
    {
        $this->assertCanUpdate();
        if (filled($for)) {
            $this->concernablePickerFor = $for;
        }
        if (filled($type)) {
            $this->concernablePickerType = $type;
        }
        abort_unless($this->concernablePickerFor !== null, 400);
        $type = $this->concernablePickerType;
        abort_unless(array_key_exists($type, CostEntry::concernableTypeOptions()), 422);
        $class = $this->concernableModelClass($type);
        abort_unless($class::query()->whereKey($targetId)->exists(), 404);

        $target = $this->resolvePickerTarget($this->concernablePickerFor);
        $sync = app(\App\Services\BankConcernSync::class);
        if ($target['kind'] === 'split') {
            $sync->toggle($target['split'], $type, $targetId);
            CostMpk::refresh($target['split']->fresh(['concerns', 'activeCostLinks.costEntry']));
            $parentId = (int) $target['split']->bank_transaction_id;
        } else {
            $sync->toggle($target['transaction'], $type, $targetId);
            $target['transaction']->forceFill(['classification_manual' => true])->saveQuietly();
            CostMpk::refresh($target['transaction']->fresh(['concerns', 'activeCostLinks.costEntry']));
            $parentId = (int) $target['transaction']->id;
        }
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'concernable');
    }

    public function removeConcernTag(string $for, string $type, int $targetId): void
    {
        $this->assertCanUpdate();
        abort_unless(array_key_exists($type, CostEntry::concernableTypeOptions()), 422);
        $target = $this->resolvePickerTarget($for);
        $sync = app(\App\Services\BankConcernSync::class);
        $owner = $target['kind'] === 'split' ? $target['split'] : $target['transaction'];
        $pairs = array_values(array_filter(
            $sync->pairs($owner),
            fn (array $pair) => ! ($pair[0] === $type && $pair[1] === $targetId)
        ));
        $sync->sync($owner, $pairs);
        if ($target['kind'] !== 'split') {
            $owner->forceFill(['classification_manual' => true])->saveQuietly();
        }
        CostMpk::refresh($owner->fresh(['concerns', 'activeCostLinks.costEntry']));
        $parentId = $target['kind'] === 'split'
            ? (int) $target['split']->bank_transaction_id
            : (int) $target['transaction']->id;
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'concernable');
    }

    public function openMpkPicker(string $for): void
    {
        $this->assertCanUpdate();
        $target = $this->resolvePickerTarget($for);
        if ($target['kind'] === 'tx' && $target['transaction']->isSplit()) {
            return;
        }
        if ($target['kind'] === 'all_splits' && ! $target['transaction']->isSplit()) {
            return;
        }
        $this->categoryPickerFor = null;
        $this->concernablePickerFor = null;
        $this->linkPickerFor = null;
        $this->mpkPickerFor = $for;
        $this->mpkSearch = '';
    }

    public function closeMpkPicker(): void
    {
        $this->mpkPickerFor = null;
        $this->mpkSearch = '';
    }

    public function setMpkPickerType(string $type): void
    {
        abort_unless(array_key_exists($type, CostEntry::mpkTypeOptions()), 422);
        $this->mpkPickerType = $type;
        $this->mpkSearch = '';
    }

    public function pickMpk(string $type, ?int $targetId = null, ?string $for = null): void
    {
        $this->assertCanUpdate();
        if (filled($for)) {
            $this->mpkPickerFor = $for;
        }
        abort_unless($this->mpkPickerFor !== null, 400);
        abort_unless(array_key_exists($type, CostEntry::mpkTypeOptions()), 422);

        $id = null;
        if ($type === CostEntry::MPK_PROJECT) {
            abort_unless($targetId !== null && Project::query()->whereKey($targetId)->exists(), 404);
            $id = $targetId;
        } elseif ($type === CostEntry::MPK_DEPARTMENT) {
            abort_unless($targetId !== null && Department::query()->whereKey($targetId)->exists(), 404);
            $id = $targetId;
        }

        $target = $this->resolvePickerTarget($this->mpkPickerFor);
        $parentId = $this->applyMpk($target, $type, $id, true);
        $this->closeMpkPicker();
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'mpk');
    }

    public function clearMpk(?string $for = null): void
    {
        $this->assertCanUpdate();
        if (filled($for)) {
            $this->mpkPickerFor = $for;
        }
        abort_unless($this->mpkPickerFor !== null, 400);
        $target = $this->resolvePickerTarget($this->mpkPickerFor);
        $parentId = $this->applyMpk($target, null, null, false);
        $this->closeMpkPicker();
        $this->dispatch('bank-tx-saved', id: $parentId, field: 'mpk');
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

    public function openDetail(int $id): void
    {
        $this->detailId = $id;
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    #[On('bank-classification-saved')]
    public function refreshAfterClassification(): void
    {
        // Pełny render listy, modal zostaje otwarty (detailId bez zmian).
    }

    public function render()
    {
        $this->normalizePeriod();
        $query = $this->filteredQuery();

        $transactions = $query
            ->with($this->bankListRelations())
            ->orderBy($this->sortField, $this->sortDirection === 'asc' ? 'asc' : 'desc')
            ->orderBy('id', 'desc')
            ->paginate(30);

        $user = auth()->user();
        $canUpdate = $user !== null && (
            $user->hasPermission('cost-links.update')
            || $user->hasPermission('cost-registry.update')
        );
        if ($canUpdate && app(PaymentCodeProposer::class)->proposeForPage($transactions->getCollection(), $user)) {
            $transactions->load($this->bankListLinkRelations());
        }

        $proposals = $transactions->getCollection()
            ->flatMap(fn (BankTransaction $tx) => $tx->activeCostLinks)
            ->where('status', CostLink::STATUS_PROPOSED);
        $ksefProposals = $proposals->filter(fn (CostLink $link) => $link->ksefInvoice !== null);
        $proposals = $proposals->filter(fn (CostLink $link) => $link->cost_entry_id !== null);

        // Nie nadpisuj public props przy otwartym pickerze — Livewire widzi dirty state
        // w render() i odpala kolejne pełne przeładowanie tabeli (modal „Dotyczy” wygląda jak zawieszony).
        $pickerOpen = $this->categoryPickerFor !== null
            || $this->concernablePickerFor !== null
            || $this->mpkPickerFor !== null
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

        return view('livewire.bank-transactions-table', [
            'transactions' => $transactions,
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
            'mpkCatalog' => $this->mpkCatalog(),
            'linkPickerOptions' => $this->linkPickerOptions(),
            'linkPickerHubTxId' => $this->linkPickerHubTransactionId(),
            'hasFilters' => $this->hasActiveFilters(),
            'activeFilterCount' => $this->activeFilterCount(),
            'colFiltered' => $this->columnFilterFlags(),
            'canUpdate' => $canUpdate,
            'selectedCount' => count($this->normalizedSelectedIds()),
            'pageAllSelected' => $this->pageAllSelected($transactions->getCollection()->pluck('id')->all()),
            'proposedOnPage' => $proposals->count(),
            'ksefProposedOnPage' => $ksefProposals->count(),
            'ksefProposalsByTx' => $ksefProposals->groupBy('bank_transaction_id'),
            'typeFilterOptions' => $this->typeFilterOptions(),
            'sourceKindOptions' => $this->sourceKindOptions(),
            'sourceBankOptions' => BankAccount::bankCodeOptions(),
            'pickerSelectedCategory' => $this->pickerSelectedCategory(),
            'pickerSelectedConcernableId' => $this->pickerSelectedConcernableId(),
            'pickerSelectedConcernableType' => $this->pickerSelectedConcernableType(),
            'pickerSelectedConcernKeys' => $this->pickerSelectedConcernKeys(),
            'pickerSelectedMpkId' => $this->pickerSelectedMpkId(),
            'pickerSelectedMpkType' => $this->pickerSelectedMpkType(),
            'listLayout' => $this->listLayout,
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

        return app(\App\Services\Bank\BankStatementMonthCoverage::class)->accounts(
            $year,
            $month,
            $this->companyFilter !== '' ? (int) $this->companyFilter : null,
        );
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

        if ($target['kind'] === 'split') {
            return $target['split']->category;
        }

        if ($target['kind'] === 'all_splits') {
            $cats = $target['transaction']->splits()
                ->orderBy('position')
                ->pluck('category')
                ->unique()
                ->values();

            return $cats->count() === 1 ? $cats->first() : null;
        }

        return $target['transaction']->category;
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
     * @return list<string>
     */
    private function pickerSelectedConcernKeys(): array
    {
        if ($this->concernablePickerFor === null) {
            return [];
        }

        $target = $this->resolvePickerTarget($this->concernablePickerFor, false);
        if ($target === null) {
            return [];
        }

        $owner = $target['kind'] === 'split' ? $target['split'] : $target['transaction'];

        return collect(app(\App\Services\BankConcernSync::class)->pairs($owner))
            ->map(fn (array $pair) => $pair[0].':'.$pair[1])
            ->values()
            ->all();
    }

    private function pickerSelectedMpkId(): ?int
    {
        $row = $this->mpkPickerSelectedRow();
        if ($row === null) {
            return null;
        }

        return $row->mpk_id ? (int) $row->mpk_id : null;
    }

    private function pickerSelectedMpkType(): ?string
    {
        return $this->mpkPickerSelectedRow()?->mpk_type;
    }

    /**
     * @param  array{kind: 'tx'|'all_splits', transaction: BankTransaction}|array{kind: 'split', split: BankTransactionSplit, transaction: BankTransaction}  $target
     */
    private function mpkPickerRow(array $target): BankTransaction|BankTransactionSplit|null
    {
        if ($target['kind'] === 'split') {
            return $target['split'];
        }
        if ($target['kind'] === 'all_splits') {
            return $target['transaction']->splits->first();
        }

        return $target['transaction'];
    }

    private function mpkPickerSelectedRow(): BankTransaction|BankTransactionSplit|null
    {
        if ($this->mpkPickerFor === null) {
            return null;
        }

        $target = $this->resolvePickerTarget($this->mpkPickerFor, false);
        if ($target === null) {
            return null;
        }

        return $this->mpkPickerRow($target);
    }

    /**
     * @param  array{kind: 'tx'|'all_splits', transaction: BankTransaction}|array{kind: 'split', split: BankTransactionSplit, transaction: BankTransaction}  $target
     */
    private function applyMpk(array $target, ?string $type, ?int $id, bool $manual): int
    {
        $payload = [
            'mpk_type' => $type,
            'mpk_id' => $id,
            'mpk_manual' => $manual,
        ];

        if ($target['kind'] === 'all_splits') {
            $parentId = (int) $target['transaction']->id;
            BankTransactionSplit::query()
                ->where('bank_transaction_id', $parentId)
                ->update($payload);
            if (! $manual) {
                BankTransactionSplit::query()
                    ->where('bank_transaction_id', $parentId)
                    ->with('activeCostLinks.costEntry')
                    ->get()
                    ->each(fn (BankTransactionSplit $split) => CostMpk::refresh($split));
            }

            return $parentId;
        }

        if ($target['kind'] === 'split') {
            $target['split']->update($payload);
            if (! $manual) {
                CostMpk::refresh($target['split']->fresh(['activeCostLinks.costEntry']));
            }

            return (int) $target['split']->bank_transaction_id;
        }

        $target['transaction']->update($payload + ['classification_manual' => true]);
        if (! $manual) {
            CostMpk::refresh($target['transaction']->fresh(['activeCostLinks.costEntry']));
        }

        return (int) $target['transaction']->id;
    }

    /**
     * Klucz pickera: "123" = rodzic, "s:456" = podpozycja, "all:123" = wszystkie podpozycje rodzica.
     *
     * @return ($abort is true ? array{kind: 'tx'|'all_splits', transaction: BankTransaction}|array{kind: 'split', split: BankTransactionSplit, transaction: BankTransaction} : array{kind: 'tx'|'all_splits', transaction: BankTransaction}|array{kind: 'split', split: BankTransactionSplit, transaction: BankTransaction}|null)
     */
    /**
     * @param  array{kind: string, transaction: BankTransaction, split?: BankTransactionSplit}  $target
     * @return list<int>
     */
    private function bulkCategoryTransactionIds(array $target): array
    {
        if (($target['kind'] ?? '') === 'split') {
            return [];
        }

        $selected = $this->normalizedSelectedIds();
        $transactionId = (int) $target['transaction']->id;
        if (count($selected) < 2 || ! in_array($transactionId, $selected, true)) {
            return [];
        }

        return $selected;
    }

    private function applyCategoryToTransaction(int $transactionId, string $leaf): int
    {
        $transaction = BankTransaction::query()->withCount('splits')->find($transactionId);
        if (! $transaction) {
            return $transactionId;
        }
        if ($transaction->isSplit()) {
            return $this->applyCategoryToSplits($transactionId, $leaf);
        }

        $transaction->update([
            'category' => $leaf,
            'classification_manual' => true,
        ]);
        CostMpk::refresh($transaction->fresh(['activeCostLinks.costEntry']));

        return $transactionId;
    }

    private function applyCategoryToSplits(int $transactionId, string $leaf): int
    {
        BankTransactionSplit::query()
            ->where('bank_transaction_id', $transactionId)
            ->update(['category' => $leaf]);
        BankTransactionSplit::query()
            ->where('bank_transaction_id', $transactionId)
            ->with('activeCostLinks.costEntry')
            ->get()
            ->each(fn (BankTransactionSplit $split) => CostMpk::refresh($split));

        return $transactionId;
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

    /**
     * @return list<int>
     */
    private function currentPageTransactionIds(): array
    {
        $this->normalizePeriod();

        return $this->filteredQuery()
            ->orderBy($this->sortField, $this->sortDirection === 'asc' ? 'asc' : 'desc')
            ->orderBy('id', 'desc')
            ->paginate(30)
            ->getCollection()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  list<int|string>  $pageIds
     */
    private function pageAllSelected(array $pageIds): bool
    {
        $pageIds = array_values(array_filter(array_map('intval', $pageIds)));
        if ($pageIds === []) {
            return false;
        }

        return array_diff($pageIds, $this->normalizedSelectedIds()) === [];
    }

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

        if (str_starts_with($for, 'all:')) {
            $id = substr($for, 4);
            if (! ctype_digit($id)) {
                abort_if($abort, 404);

                return null;
            }
            $tx = BankTransaction::query()->with(['splits' => fn ($q) => $q->orderBy('position')->orderBy('id')])->find((int) $id);
            if (! $tx) {
                abort_if($abort, 404);

                return null;
            }

            return [
                'kind' => 'all_splits',
                'transaction' => $tx,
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
        return \App\Support\ConcernTags::modelClass($type);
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
     * @return Collection<int, array{id: int, label: string, amount?: string, source?: string, meta?: string}>
     */
    protected function linkPickerOptions(): Collection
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
            return $this->ksefPickerOptions($tx, $term);
        }

        return $this->costPickerOptions($tx, $term);
    }

    /**
     * Kompaktowa lista FV KSeF: zakres kwoty brutto, tylko niepokryte, kontrahent.
     *
     * @return Collection<int, array{id: int, label: string, amount: string, source: string, meta: string}>
     */
    private function ksefPickerOptions(BankTransaction $tx, string $term): Collection
    {
        $min = $this->parsePickerAmount($this->linkAmountMin);
        $max = $this->parsePickerAmount($this->linkAmountMax);

        $query = KsefInvoice::query()
            ->where('company_id', $tx->company_id)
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
                if (! $this->linkOnlyFree) {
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

    /**
     * Kompaktowa lista kosztów: zakres kwoty, tylko wolne, źródło.
     *
     * @return Collection<int, array{id: int, label: string, amount: string, source: string, meta: string}>
     */
    private function costPickerOptions(BankTransaction $tx, string $term): Collection
    {
        $min = $this->parsePickerAmount($this->linkAmountMin);
        $max = $this->parsePickerAmount($this->linkAmountMax);
        $sources = CostEntry::sourceTypeOptions();

        $query = CostEntry::query()
            ->where(function (Builder $q) use ($tx) {
                $q->where('company_id', $tx->company_id)->orWhereNull('company_id');
            })
            ->where('financially_irrelevant', false)
            ->when($min !== null, fn (Builder $q) => $q->where('amount', '>=', $min))
            ->when($max !== null, fn (Builder $q) => $q->where('amount', '<=', $max))
            ->when($this->linkSource !== '' && array_key_exists($this->linkSource, $sources), function (Builder $q) {
                $q->where('source_type', $this->linkSource);
            })
            ->when($term !== '', function (Builder $q) use ($term) {
                $q->where(function (Builder $inner) use ($term) {
                    $inner->where('name', 'like', '%'.$term.'%')
                        ->orWhere('comment', 'like', '%'.$term.'%');
                });
            })
            ->withSum(['costLinks as linked_sum' => function (Builder $q) {
                $q->where('status', '!=', CostLink::STATUS_REJECTED);
            }], 'amount')
            ->orderByDesc('id')
            ->limit(60);

        return $query->get()
            ->filter(function (CostEntry $entry) {
                if (! $this->linkOnlyFree) {
                    return true;
                }
                $amount = (float) ($entry->amount() ?? 0);
                $linked = (float) ($entry->linked_sum ?? 0);

                return $amount - $linked > 0.009;
            })
            ->take(30)
            ->values()
            ->map(function (CostEntry $entry) {
                $amount = $entry->amount();
                $linked = (float) ($entry->linked_sum ?? 0);
                $free = $amount === null ? null : round(max(0, $amount - $linked), 2);
                $ccy = $entry->currency() ?: '';

                return [
                    'id' => $entry->id,
                    'label' => (string) $entry->name,
                    'amount' => $amount === null
                        ? '—'
                        : number_format($amount, 2, ',', ' ').($ccy !== '' ? ' '.$ccy : ''),
                    'source' => (string) $entry->source_type_label,
                    'meta' => collect([
                        $entry->period_label ?? null,
                        $free !== null && $amount !== null && $linked > 0.009
                            ? 'wolne '.number_format($free, 2, ',', ' ')
                            : ($linked <= 0.009 ? 'nieprzypisany' : null),
                    ])->filter()->implode(' · '),
                ];
            });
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

        return \App\Support\ConcernTags::options($this->concernablePickerType, $term, $term === '' ? 80 : 40);
    }

    /**
     * @return array{departments: list<array{id: int, label: string}>, projects: list<array{id: int, label: string}>}
     */
    protected function mpkCatalog(): array
    {
        return CostMpk::pickerCatalog();
    }

    #[Renderless]
    public function concernPickerCatalog(string $for, string $type, string $term = ''): void
    {
        $this->assertCanUpdate();
        abort_unless(array_key_exists($type, CostEntry::concernableTypeOptions()), 422);
        if ($for !== '') {
            $this->resolvePickerTarget($for);
            $this->concernablePickerFor = $for;
        }
        $this->concernablePickerType = $type;
        $term = trim($term);
        $options = \App\Support\ConcernTags::options($type, $term, $term === '' ? 80 : 40)
            ->map(fn (array $option) => ['id' => (int) $option['id'], 'label' => (string) $option['label']])
            ->values()
            ->all();

        $this->dispatch('bank-concern-options', type: $type, options: $options, selected: $this->pickerSelectedConcernKeys());
    }

    #[Renderless]
    public function linkPickerCatalog(
        string $for,
        string $kind,
        string $min = '',
        string $max = '',
        string $search = '',
        string $source = '',
        bool $onlyFree = true,
    ): void {
        $this->assertCanUpdate();
        abort_unless(in_array($kind, ['cost', 'ksef'], true), 422);
        $this->resolvePickerTarget($for);
        $freshOpen = $this->linkPickerFor !== $for || $this->linkPickerKind !== $kind;
        $this->linkPickerFor = $for;
        $this->linkPickerKind = $kind;
        $this->linkAmountMin = $min;
        $this->linkAmountMax = $max;
        $this->linkPickerSearch = $search;
        $this->linkSource = $source;
        $this->linkOnlyFree = $onlyFree;

        if ($freshOpen && $min === '' && $max === '' && $kind === 'cost') {
            $target = $this->resolvePickerTarget($for, false);
            if ($target !== null) {
                $amount = $target['kind'] === 'split'
                    ? (float) $target['split']->amount
                    : (float) $target['transaction']->amount;
                if ($amount <= 0.009 && $target['kind'] === 'split') {
                    $amount = (float) $target['transaction']->amount;
                }
                $formatted = number_format(max(0, $amount), 2, ',', '');
                $this->linkAmountMin = $formatted;
                $this->linkAmountMax = $formatted;
            }
        }

        $hubId = $this->linkPickerHubTransactionId();
        $this->dispatch(
            'bank-link-options',
            kind: $kind,
            min: $this->linkAmountMin,
            max: $this->linkAmountMax,
            options: $this->linkPickerOptions()->values()->all(),
            hub: $hubId ? route('cost-matching.index', ['tx' => $hubId, 'company' => request('company'), 'mode' => 'bank']) : null,
        );
    }

    /**
     * @return Collection<int, array{id: int, label: string}>
     */
    private function loadConcernableOptions(string $type, string $term, int $limit): Collection
    {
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

    /**
     * @return array<string, bool>
     */
    private function columnFilterFlags(): array
    {
        $active = $this->activeFilterKeys();
        $columns = [
            'amount', 'currency', 'name', 'title', 'counterparty', 'type', 'source',
            'category', 'irrelevant', 'docs', 'invoice_file', 'ksef', 'notes', 'cost',
        ];

        $flags = [];
        foreach ($columns as $column) {
            $flags[$column] = $this->columnHasActiveFilters($column, $active);
        }

        return $flags;
    }

    private function filteredQuery(): Builder
    {
        $amountMin = $this->parsePickerAmount($this->amountMin);
        $amountMax = $this->parsePickerAmount($this->amountMax);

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
            ->when($amountMin !== null, fn (Builder $q) => $q->where('amount', '>=', $amountMin))
            ->when($amountMax !== null, fn (Builder $q) => $q->where('amount', '<=', $amountMax))
            ->when($this->period !== '', function (Builder $q) {
                $this->normalizePeriod();
                [$year, $month] = array_map('intval', explode('-', $this->period));
                // Nawigacja miesiąca = data operacji bankowej (value_date), nie okres P&L.
                $q->whereYear('value_date', $year)->whereMonth('value_date', $month);
            })
            ->when($this->currencyFilter !== '', fn (Builder $q) => $q->where('currency', $this->currencyFilter))
            ->when($this->titleFilter !== '', function (Builder $q) {
                $term = '%'.trim($this->titleFilter).'%';
                $q->where(function (Builder $inner) use ($term) {
                    $inner->where('title', 'like', $term)
                        ->orWhere('information', 'like', $term)
                        ->orWhere('raw_86', 'like', $term)
                        ->orWhereHas('splits', fn (Builder $s) => $s->where('name', 'like', $term));
                });
            })
            ->when($this->counterpartyFilter !== '', function (Builder $q) {
                $raw = trim($this->counterpartyFilter);
                $term = '%'.$raw.'%';
                $compact = '%'.preg_replace('/\s+/', '', $raw).'%';
                $q->where(function (Builder $inner) use ($term, $compact) {
                    $inner->where('counterparty_name', 'like', $term)
                        ->orWhere('counterparty_iban', 'like', $compact)
                        ->orWhere('counterparty_bic', 'like', $term)
                        ->orWhere('information', 'like', $term)
                        ->orWhere('raw_86', 'like', $term);
                });
            })
            ->when(array_key_exists($this->typeFilter, $this->typeFilterOptions()), function (Builder $q) {
                $this->applyTypeFilter($q, $this->typeFilter);
            })
            ->when(array_key_exists($this->sourceKindFilter, $this->sourceKindOptions()), function (Builder $q) {
                $formats = $this->formatsForKind($this->sourceKindFilter);
                $q->whereHas('import', fn (Builder $import) => $import->whereIn('format', $formats));
            })
            ->when(array_key_exists($this->sourceBankFilter, BankAccount::bankCodeOptions()), function (Builder $q) {
                $this->applySourceBankFilter($q, $this->sourceBankFilter);
            })
            ->when($this->categoryGroupFilter !== '', function (Builder $q) {
                $leaves = array_keys(CostTaxonomy::leavesForGroup($this->categoryGroupFilter));
                $q->where(function (Builder $inner) use ($leaves) {
                    $inner->whereIn('category', $leaves)
                        ->orWhereHas('splits', fn (Builder $s) => $s->whereIn('category', $leaves));
                });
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
            })
            ->when($this->invoiceFileFilter === 'yes', fn (Builder $q) => $this->whereHasInvoiceFile($q, true))
            ->when($this->invoiceFileFilter === 'no', fn (Builder $q) => $this->whereHasInvoiceFile($q, false))
            ->when($this->ksefFilter === 'yes', fn (Builder $q) => $this->whereHasKsefLink($q, true))
            ->when($this->ksefFilter === 'no', fn (Builder $q) => $this->whereHasKsefLink($q, false))
            ->when($this->notesFilter === 'yes', fn (Builder $q) => $this->whereHasNotes($q, true))
            ->when($this->notesFilter === 'no', fn (Builder $q) => $this->whereHasNotes($q, false))
            ->when($this->costLinkFilter === 'yes', fn (Builder $q) => $this->whereHasCostEntryLink($q, true))
            ->when($this->costLinkFilter === 'no', fn (Builder $q) => $this->whereHasCostEntryLink($q, false))
            ->when($this->docsSearch !== '', function (Builder $q) {
                $term = '%'.$this->docsSearch.'%';
                $q->where(function (Builder $inner) use ($term) {
                    $inner->where('notes', 'like', $term)
                        ->orWhereHas('splits', fn (Builder $s) => $s->where('notes', 'like', $term));
                });
            });
    }

    /**
     * @return array<string, string>
     */
    private function typeFilterOptions(): array
    {
        return [
            'card' => 'Karta',
            'transfer' => 'Przelew',
            'fx' => 'FX',
            'other' => 'Inne',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sourceKindOptions(): array
    {
        return [
            'mt940' => 'MT940',
            'pdf' => 'PDF',
            'csv' => 'CSV',
        ];
    }

    /**
     * @return list<string>
     */
    private function formatsForKind(string $kind): array
    {
        return match ($kind) {
            'mt940' => [BankStatementImport::FORMAT_MT940],
            'pdf' => [
                BankStatementImport::FORMAT_CA_PDF,
                BankStatementImport::FORMAT_QONTO_PDF,
                BankStatementImport::FORMAT_MBANK_PDF,
                BankStatementImport::FORMAT_BPN_PDF,
                BankStatementImport::FORMAT_SG_PDF,
                BankStatementImport::FORMAT_WISE_PDF,
                BankStatementImport::FORMAT_BNP_PDF,
                BankStatementImport::FORMAT_REVOLUT_PDF,
            ],
            'csv' => [
                BankStatementImport::FORMAT_BPN_CSV,
                BankStatementImport::FORMAT_QONTO_CSV,
                BankStatementImport::FORMAT_SG_CSV,
            ],
            default => [],
        };
    }

    /**
     * Formaty, w których bank jest w nazwie pliku. MT940 dokłada rachunek o tym kodzie.
     *
     * @return list<string>
     */
    private function formatsForBank(string $code): array
    {
        return match ($code) {
            'mbank' => [BankStatementImport::FORMAT_MBANK_PDF],
            'qonto' => [BankStatementImport::FORMAT_QONTO_PDF, BankStatementImport::FORMAT_QONTO_CSV],
            'sg' => [BankStatementImport::FORMAT_SG_PDF, BankStatementImport::FORMAT_SG_CSV],
            'bpn' => [BankStatementImport::FORMAT_BPN_PDF, BankStatementImport::FORMAT_BPN_CSV],
            'ca' => [BankStatementImport::FORMAT_CA_PDF],
            'wise' => [BankStatementImport::FORMAT_WISE_PDF],
            'paribas' => [BankStatementImport::FORMAT_BNP_PDF],
            'revolut' => [BankStatementImport::FORMAT_REVOLUT_PDF],
            default => [],
        };
    }

    private function applySourceBankFilter(Builder $q, string $code): void
    {
        $formats = $this->formatsForBank($code);
        $q->where(function (Builder $inner) use ($formats, $code) {
            if ($formats !== []) {
                $inner->whereHas('import', fn (Builder $import) => $import->whereIn('format', $formats));
            }
            $inner->orWhere(function (Builder $mt) use ($code) {
                $mt->whereHas('import', fn (Builder $import) => $import->where('format', BankStatementImport::FORMAT_MT940))
                    ->whereHas('bankAccount', fn (Builder $account) => $account->where('bank_code', $code));
            });
        });
    }

    private function applyTypeFilter(Builder $q, string $type): void
    {
        $known = ['card', 'sepa', 'sepa_instant', 'fx', 'wire'];

        if ($type === 'other') {
            $q->whereNot(function (Builder $knownGroup) use ($known) {
                $knownGroup->where(function (Builder $any) use ($known) {
                    foreach ($known as $part) {
                        $any->orWhere(function (Builder $one) use ($part) {
                            $this->constrainType($one, $part);
                        });
                    }
                });
            });

            return;
        }

        $parts = $type === 'transfer' ? ['sepa', 'sepa_instant', 'wire'] : [$type];
        $q->where(function (Builder $any) use ($parts) {
            foreach ($parts as $part) {
                $any->orWhere(function (Builder $one) use ($part) {
                    $this->constrainType($one, $part);
                });
            }
        });
    }

    /**
     * Jedna gałąź typu. „wire” to sam przelew; filtr „Przelew” dokłada do niego SEPA i Instant.
     */
    private function constrainType(Builder $inner, string $type): void
    {
        $text = function (Builder $w, string $needle): void {
            $like = '%'.$needle.'%';
            $w->orWhere('information', 'like', $like)
                ->orWhere('raw_86', 'like', $like)
                ->orWhere('transaction_type', 'like', $like);
        };

        match ($type) {
            'card' => $inner->where(function (Builder $w) use ($text) {
                $w->where('transaction_type', 'like', '%052%')
                    ->orWhere('transaction_type', 'like', '%VISA%')
                    ->orWhere('transaction_type', 'like', '%MAESTRO%')
                    ->orWhere('transaction_type', 'like', '%MASTERCARD%')
                    ->orWhere('transaction_type', 'like', '%CARTE%')
                    ->orWhere('transaction_type', 'like', '%Card%')
                    ->orWhere('transaction_type', 'like', '%Paiement CB%');
                $text($w, 'KART');
                $text($w, 'CARTE');
            }),
            'sepa_instant' => $inner->where(function (Builder $w) use ($text) {
                $w->where('transaction_type', 'like', '%T78%')
                    ->orWhere('transaction_type', 'like', '%078%')
                    ->orWhere('transaction_type', 'like', '%SA60%')
                    ->orWhere('transaction_type', 'like', '%SA61%')
                    ->orWhere('transaction_type', 'like', '%A60%')
                    ->orWhere('transaction_type', 'like', '%A61%');
                $text($w, 'SEPA INST');
                $text($w, 'NATYCH');
            }),
            'sepa' => $inner->where(function (Builder $w) use ($text) {
                $w->where('transaction_type', 'like', '%S53%')
                    ->orWhere('transaction_type', 'like', '%T53%')
                    ->orWhere('transaction_type', 'like', '%053%');
                $text($w, 'SEPA');
            })->where(function (Builder $w) {
                $w->where(function (Builder $n) {
                    $n->whereNull('information')->orWhere('information', 'not like', '%SEPA INST%');
                })->where(function (Builder $n) {
                    $n->whereNull('raw_86')->orWhere('raw_86', 'not like', '%SEPA INST%');
                })->where(function (Builder $n) {
                    $n->whereNull('information')->orWhere('information', 'not like', '%NATYCH%');
                })->where(function (Builder $n) {
                    $n->whereNull('transaction_type')
                        ->orWhere(function (Builder $t) {
                            $t->where('transaction_type', 'not like', '%T78%')
                                ->where('transaction_type', 'not like', '%SA60%')
                                ->where('transaction_type', 'not like', '%SA61%')
                                ->where('transaction_type', 'not like', '%SEPA INST%');
                        });
                });
            }),
            'fx' => $inner->where(function (Builder $w) use ($text) {
                $w->where('transaction_type', 'like', '%140%')
                    ->orWhere('transaction_type', 'like', '%FFEX%')
                    ->orWhere('transaction_type', 'like', '%FEX%');
                $text($w, 'FX');
                $text($w, 'WALUT');
            }),
            'wire' => $inner->where(function (Builder $w) use ($text) {
                $w->where('transaction_type', 'like', '%TRF%')
                    ->orWhere('transaction_type', 'like', '%NTRF%')
                    ->orWhere('transaction_type', 'like', '%FTRF%')
                    ->orWhere('transaction_type', 'like', '%Transfer%')
                    ->orWhere('transaction_type', 'like', '%Transf%')
                    ->orWhere('transaction_type', 'like', '%Virement%');
                $text($w, 'PRZELEW');
                $text($w, 'VIREMENT');
                $text($w, 'TRANSFER');
                $text($w, 'TRANSFÉR');
            }),
            default => $inner->whereRaw('0 = 1'),
        };
    }

    private function whereHasInvoiceFile(Builder $q, bool $present): void
    {
        $hasFile = function (Builder $inner): void {
            $inner->where(function (Builder $file) {
                $file->whereNotNull('invoice_path')->where('invoice_path', '!=', '');
            })->orWhereHas('splits', function (Builder $s) {
                $s->whereNotNull('invoice_path')->where('invoice_path', '!=', '');
            });
        };

        if ($present) {
            $q->where($hasFile);

            return;
        }

        $q->whereNot(fn (Builder $inner) => $inner->where($hasFile));
    }

    private function whereHasKsefLink(Builder $q, bool $present): void
    {
        $hasKsef = function (Builder $inner): void {
            $inner->whereHas('costLinks', function (Builder $l) {
                $l->where('status', '!=', CostLink::STATUS_REJECTED)
                    ->whereNotNull('ksef_invoice_id');
            })->orWhereHas('splits.costLinks', function (Builder $l) {
                $l->where('status', '!=', CostLink::STATUS_REJECTED)
                    ->whereNotNull('ksef_invoice_id');
            });
        };

        if ($present) {
            $q->where($hasKsef);

            return;
        }

        $q->whereNot(fn (Builder $inner) => $inner->where($hasKsef));
    }

    private function whereHasNotes(Builder $q, bool $present): void
    {
        $hasNotes = function (Builder $inner): void {
            $inner->where(function (Builder $n) {
                $n->whereNotNull('notes')->where('notes', '!=', '');
            })->orWhereHas('splits', function (Builder $s) {
                $s->whereNotNull('notes')->where('notes', '!=', '');
            });
        };

        if ($present) {
            $q->where($hasNotes);

            return;
        }

        $q->whereNot(fn (Builder $inner) => $inner->where($hasNotes));
    }

    private function whereHasCostEntryLink(Builder $q, bool $present): void
    {
        $hasCost = function (Builder $inner): void {
            $inner->whereHas('costLinks', function (Builder $l) {
                $l->where('status', '!=', CostLink::STATUS_REJECTED)
                    ->whereNotNull('cost_entry_id');
            })->orWhereHas('splits.costLinks', function (Builder $l) {
                $l->where('status', '!=', CostLink::STATUS_REJECTED)
                    ->whereNotNull('cost_entry_id');
            });
        };

        if ($present) {
            $q->where($hasCost);

            return;
        }

        $q->whereNot(fn (Builder $inner) => $inner->where($hasCost));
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
