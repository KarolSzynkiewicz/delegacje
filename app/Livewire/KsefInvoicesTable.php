<?php

namespace App\Livewire;

use App\Models\Company;
use App\Models\CostEntry;
use App\Models\KsefCredential;
use App\Models\KsefInvoice;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Faktury pobrane z KSeF — wszystkie spółki w jednej tabeli, z filtrem spółki.
 * Tylko odczyt: faktury są rekordami źródłowymi, powiązania dojdą osobną warstwą.
 */
class KsefInvoicesTable extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $companyFilter = '';

    #[Url(except: '')]
    public string $environmentFilter = '';

    #[Url(except: '')]
    public string $yearFilter = '';

    #[Url(except: '')]
    public string $monthFilter = '';

    #[Url(except: '')]
    public string $typeFilter = '';

    #[Url(except: '')]
    public string $currencyFilter = '';

    #[Url(except: 'issue_date')]
    public string $sortField = 'issue_date';

    #[Url(except: 'desc')]
    public string $sortDirection = 'desc';

    public function updating(string $property): void
    {
        if (str_ends_with($property, 'Filter') || $property === 'search') {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'companyFilter', 'environmentFilter', 'yearFilter', 'monthFilter', 'typeFilter', 'currencyFilter']);
        $this->resetPage();
    }

    public function hasActiveFilters(): bool
    {
        return $this->search !== ''
            || $this->companyFilter !== ''
            || $this->environmentFilter !== ''
            || $this->yearFilter !== ''
            || $this->monthFilter !== ''
            || $this->typeFilter !== ''
            || $this->currencyFilter !== '';
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, ['issue_date', 'gross_amount', 'seller_name', 'invoice_number'], true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = in_array($field, ['issue_date', 'gross_amount'], true) ? 'desc' : 'asc';
        }

        $this->resetPage();
    }

    public function paginationView(): string
    {
        return 'vendor.livewire.simple-pagination';
    }

    public function render()
    {
        $query = $this->filteredQuery();

        $totals = (clone $query)
            ->reorder()
            ->selectRaw('currency, COUNT(*) as invoices, SUM(gross_amount) as gross')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $invoices = $query
            ->with('company:id,name')
            ->orderBy($this->sortField, $this->sortDirection === 'asc' ? 'asc' : 'desc')
            ->orderBy('id', 'desc')
            ->paginate(25);

        return view('livewire.ksef-invoices-table', [
            'invoices' => $invoices,
            'totals' => $totals,
            'companies' => Company::query()->whereHas('ksefInvoices')->orderBy('name')->get(['id', 'name']),
            'years' => KsefInvoice::query()->selectRaw('DISTINCT YEAR(issue_date) as y')->orderByDesc('y')->pluck('y'),
            'monthOptions' => CostEntry::monthOptions(),
            'typeOptions' => KsefInvoice::invoiceTypeLabels(),
            'environmentOptions' => KsefCredential::environmentOptions(),
            'currencies' => KsefInvoice::query()->distinct()->orderBy('currency')->pluck('currency'),
            'hasFilters' => $this->hasActiveFilters(),
        ]);
    }

    private function filteredQuery(): Builder
    {
        return KsefInvoice::query()
            ->when($this->search !== '', function (Builder $q) {
                $term = '%'.trim($this->search).'%';
                $q->where(fn (Builder $w) => $w
                    ->where('invoice_number', 'like', $term)
                    ->orWhere('ksef_number', 'like', $term)
                    ->orWhere('seller_name', 'like', $term)
                    ->orWhere('seller_nip', 'like', $term)
                    ->orWhere('buyer_name', 'like', $term));
            })
            ->when($this->companyFilter !== '', fn (Builder $q) => $q->where('company_id', (int) $this->companyFilter))
            ->when($this->environmentFilter !== '', fn (Builder $q) => $q->where('environment', $this->environmentFilter))
            ->when($this->yearFilter !== '', fn (Builder $q) => $q->whereYear('issue_date', (int) $this->yearFilter))
            ->when($this->monthFilter !== '', fn (Builder $q) => $q->whereMonth('issue_date', (int) $this->monthFilter))
            ->when($this->typeFilter !== '', fn (Builder $q) => $q->where('invoice_type', $this->typeFilter))
            ->when($this->currencyFilter !== '', fn (Builder $q) => $q->where('currency', $this->currencyFilter));
    }
}
