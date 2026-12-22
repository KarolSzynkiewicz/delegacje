<?php

namespace App\Support;

use App\Models\AccommodationLease;
use App\Models\Company;
use App\Models\CostEntry;
use App\Models\FixedCostEntry;
use App\Models\ProjectVariableCost;
use App\Models\VehicleRepair;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;

/**
 * Filtr i sortowanie listy kosztów — jedno miejsce dla tabeli Livewire
 * i eksportu CSV, żeby plik zawsze odpowiadał temu, co widać na ekranie.
 */
class CostRegistryListing
{
    /** Wartość filtra spółki oznaczająca pozycje bez przypisanej spółki. */
    public const COMPANY_NONE = 'none';

    /** @var list<string> */
    private const SORTABLE = ['name', 'period', 'category', 'company', 'source_type'];

    public function __construct(
        public readonly string $search = '',
        public readonly string $sourceTypeFilter = '',
        public readonly string $categoryGroupFilter = '',
        public readonly string $categoryFilter = '',
        public readonly string $companyFilter = '',
        public readonly string $yearFilter = '',
        public readonly string $monthFilter = '',
        public readonly string $irrelevantFilter = '',
        public readonly string $currencyFilter = '',
        public readonly string $attachmentFilter = '',
        public readonly string $sortField = 'period',
        public readonly string $sortDirection = 'desc',
    ) {}

    public static function fromRequest(Request $request): self
    {
        $sortField = self::queryString($request, 'sortField');
        $sortDirection = self::queryString($request, 'sortDirection');

        return new self(
            search: self::queryString($request, 'search'),
            sourceTypeFilter: self::queryString($request, 'sourceTypeFilter'),
            categoryGroupFilter: self::queryString($request, 'categoryGroupFilter'),
            categoryFilter: self::queryString($request, 'categoryFilter'),
            companyFilter: self::queryString($request, 'companyFilter'),
            yearFilter: self::queryString($request, 'yearFilter'),
            monthFilter: self::queryString($request, 'monthFilter'),
            irrelevantFilter: self::queryString($request, 'irrelevantFilter'),
            currencyFilter: self::queryString($request, 'currencyFilter'),
            attachmentFilter: self::queryString($request, 'attachmentFilter'),
            sortField: in_array($sortField, self::SORTABLE, true) ? $sortField : 'period',
            sortDirection: $sortDirection === 'asc' ? 'asc' : 'desc',
        );
    }

    public function query(): Builder
    {
        $query = CostEntry::query();

        if ($this->search !== '') {
            $term = trim($this->search);
            $query->where(function (Builder $q) use ($term) {
                $q->where('cost_entries.name', 'like', '%'.$term.'%')
                    ->orWhere('cost_entries.comment', 'like', '%'.$term.'%');
                AmountSearch::apply($q, 'cost_entries.amount', $term);
            });
        }

        if ($this->sourceTypeFilter !== '' && array_key_exists($this->sourceTypeFilter, CostEntry::sourceTypeOptions())) {
            $query->where('cost_entries.source_type', $this->sourceTypeFilter);
        }

        if ($this->categoryFilter !== '' && CostTaxonomy::isValid($this->categoryFilter)) {
            $query->where('cost_entries.category', $this->categoryFilter);
        } elseif ($this->categoryGroupFilter !== '' && array_key_exists($this->categoryGroupFilter, CostTaxonomy::groups())) {
            $leaves = collect(CostTaxonomy::leaves())
                ->filter(fn (array $meta) => $meta['group'] === $this->categoryGroupFilter)
                ->keys()
                ->all();
            $query->whereIn('cost_entries.category', $leaves);
        }

        if ($this->companyFilter === self::COMPANY_NONE) {
            $query->whereNull('cost_entries.company_id');
        } elseif ($this->companyFilter !== '' && ctype_digit($this->companyFilter)) {
            $query->where('cost_entries.company_id', (int) $this->companyFilter);
        }

        if ($this->yearFilter !== '' && ctype_digit($this->yearFilter)) {
            $query->where('cost_entries.period_year', (int) $this->yearFilter);
        }

        if ($this->monthFilter !== '' && ctype_digit($this->monthFilter)) {
            $query->where('cost_entries.period_month', (int) $this->monthFilter);
        }

        if ($this->irrelevantFilter === 'yes') {
            $query->where('cost_entries.financially_irrelevant', true);
        } elseif ($this->irrelevantFilter === 'no') {
            $query->where('cost_entries.financially_irrelevant', false);
        }

        if ($this->attachmentFilter === 'yes') {
            $query->whereNotNull('cost_entries.invoice_path');
        } elseif ($this->attachmentFilter === 'no') {
            $query->whereNull('cost_entries.invoice_path');
        }

        if ($this->currencyFilter !== '') {
            $currency = strtoupper(trim($this->currencyFilter));
            $query->whereRaw('UPPER(cost_entries.currency) = ?', [$currency]);
        }

        return $query;
    }

    /**
     * Zapytanie gotowe do listy i eksportu: relacje plus bieżące sortowanie.
     */
    public function sortedQuery(): Builder
    {
        $sourceMorph = function (MorphTo $morphTo) {
            $morphTo->morphWith([
                ProjectVariableCost::class => ['project:id,name'],
                VehicleRepair::class => ['vehicle:id,registration_number'],
                FixedCostEntry::class => ['template:id,name'],
                AccommodationLease::class => ['accommodation:id,name'],
            ]);
        };

        $query = $this->query()->with([
            'company:id,name',
            'concernable',
            'concerns.concernable',
            'activeCostLinks.ksefInvoice:id,invoice_number,seller_name',
            'activeCostLinks.bankTransaction',
            'source' => $sourceMorph,
            'paymentBatch.entries.company:id,name',
            'paymentBatch.entries.concernable',
            'paymentBatch.entries.concerns.concernable',
            'paymentBatch.entries.activeCostLinks.ksefInvoice:id,invoice_number,seller_name',
            'paymentBatch.entries.activeCostLinks.bankTransaction',
            'paymentBatch.entries.source' => $sourceMorph,
        ]);

        $this->applySort($query);

        return $query;
    }

    public function applySort(Builder $query): void
    {
        $dir = $this->sortDirection === 'asc' ? 'asc' : 'desc';
        $field = in_array($this->sortField, self::SORTABLE, true) ? $this->sortField : 'period';

        match ($field) {
            'name' => $query->orderBy('cost_entries.name', $dir),
            'category' => $query->orderBy('cost_entries.category', $dir)->orderBy('cost_entries.name'),
            'source_type' => $query->orderBy('cost_entries.source_type', $dir)->orderBy('cost_entries.name'),
            'company' => $query
                ->orderBy(
                    Company::query()->select('name')->whereColumn('companies.id', 'cost_entries.company_id'),
                    $dir
                )
                ->orderBy('cost_entries.name'),
            default => $query
                ->orderBy('cost_entries.period_year', $dir)
                ->orderBy('cost_entries.period_month', $dir)
                ->orderByDesc('cost_entries.id'),
        };
    }

    /**
     * Fragment nazwy pliku z aktywnych filtrów okresu i waluty.
     */
    public function filenameSuffix(): string
    {
        $parts = array_filter([
            $this->yearFilter !== '' && ctype_digit($this->yearFilter) ? $this->yearFilter : null,
            $this->monthFilter !== '' && ctype_digit($this->monthFilter)
                ? str_pad($this->monthFilter, 2, '0', STR_PAD_LEFT)
                : null,
            $this->currencyFilter !== '' ? strtolower($this->currencyFilter) : null,
            $this->categoryGroupFilter !== '' ? $this->categoryGroupFilter : null,
        ]);

        return $parts === [] ? '' : '-'.implode('-', $parts);
    }

    private static function queryString(Request $request, string $key): string
    {
        $value = $request->query($key, '');

        return is_string($value) ? trim($value) : '';
    }
}
