<?php

namespace App\Livewire;

use App\Models\Company;
use App\Models\CostEntry;
use App\Models\KsefCredential;
use App\Models\KsefInvoice;
use App\Models\KsefSyncRun;
use App\Services\Ksef\KsefException;
use App\Services\Ksef\KsefInvoiceSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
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

    /** Miesiąc, który oglądasz i który schodzi po „Pobierz faktury”. RRRR-MM. */
    #[Url(as: 'period', except: '')]
    public string $period = '';

    #[Url(except: '')]
    public string $typeFilter = '';

    #[Url(except: '')]
    public string $currencyFilter = '';

    #[Url(except: 'issue_date')]
    public string $sortField = 'issue_date';

    #[Url(except: 'desc')]
    public string $sortDirection = 'desc';

    public bool $importOpen = false;

    public int $importPage = 1;

    public string $importMessage = '';

    public string $importMessageTone = '';

    /** @var array<string, mixed>|null */
    public ?array $importResult = null;

    public function mount(): void
    {
        $this->normalizePeriod();
    }

    public function updating(string $property): void
    {
        if (str_ends_with($property, 'Filter') || $property === 'search' || $property === 'period') {
            $this->resetPage();
        }
    }

    public function updatedPeriod(): void
    {
        $this->normalizePeriod();
        $this->clearImportNotice();
    }

    public function previousMonth(): void
    {
        $this->normalizePeriod();
        $this->period = \Carbon\Carbon::createFromFormat('Y-m', $this->period)
            ->startOfMonth()
            ->subMonth()
            ->format('Y-m');
        $this->clearImportNotice();
        $this->resetPage();
    }

    public function nextMonth(): void
    {
        $this->normalizePeriod();
        $this->period = \Carbon\Carbon::createFromFormat('Y-m', $this->period)
            ->startOfMonth()
            ->addMonth()
            ->format('Y-m');
        $this->clearImportNotice();
        $this->resetPage();
    }

    public function goToCurrentMonth(): void
    {
        $this->period = now()->format('Y-m');
        $this->clearImportNotice();
        $this->resetPage();
    }

    public function downloadInvoices(int $companyId): void
    {
        $this->assertCanSync();
        $this->normalizePeriod();

        $today = now()->toDateString();
        $company = Company::query()->activeDuring($today, $today)->find($companyId);
        $connected = $company?->ksefCredential?->status === KsefCredential::STATUS_CONNECTED;

        if (! $company) {
            $this->showImportResult('danger', '', error: 'Nie znaleziono aktywnej spółki.');

            return;
        }

        if (! $company->requiresKsef()) {
            $this->showImportResult('danger', $company->name, error: 'Ta spółka jest poza KSeF — odznaczono wymóg w danych spółki.');

            return;
        }

        if (! $connected) {
            $this->showImportResult('danger', $company->name, error: 'Ta spółka nie jest połączona z KSeF.');

            return;
        }

        [$year, $month] = array_map('intval', explode('-', $this->period));
        $from = CarbonImmutable::create($year, $month, 1)->startOfDay();
        $to = $from->endOfMonth();

        try {
            $run = app(KsefInvoiceSyncService::class)->syncPeriod($company, $from, $to, Auth::user());
        } catch (KsefException $exception) {
            $this->showImportResult('danger', $company->name, error: $exception->getMessage());

            return;
        }

        $run->refresh();
        $found = (int) $run->found_count;
        $created = (int) $run->created_count;

        if ($run->status === KsefSyncRun::STATUS_FAILED) {
            $this->showImportResult('danger', $company->name, $found, $created, $run->error ?: 'Pobieranie przerwane.');

            return;
        }

        $this->showImportResult('success', $company->name, $found, $created);
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'companyFilter', 'environmentFilter', 'typeFilter', 'currencyFilter']);
        $this->resetPage();
    }

    public function hasActiveFilters(): bool
    {
        return $this->search !== ''
            || $this->companyFilter !== ''
            || $this->environmentFilter !== ''
            || $this->typeFilter !== ''
            || $this->currencyFilter !== '';
    }

    public function toggleImport(): void
    {
        $this->importOpen = ! $this->importOpen;
    }

    public function setImportPage(int $page): void
    {
        $this->importPage = max(1, $page);
    }

    public function filterImportCompany(int $companyId): void
    {
        $next = $this->companyFilter === (string) $companyId ? '' : (string) $companyId;
        $this->companyFilter = $next;
        $this->resetPage();
        if ($next !== '') {
            $this->dispatch('ksef-company-filtered');
        }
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
            'importBoard' => $this->importBoard(),
            'companies' => Company::query()->whereHas('ksefInvoices')->orderBy('name')->get(['id', 'name']),
            'typeOptions' => KsefInvoice::invoiceTypeLabels(),
            'environmentOptions' => KsefCredential::environmentLabels(),
            'currencies' => KsefInvoice::query()->distinct()->orderBy('currency')->pluck('currency'),
            'hasFilters' => $this->hasActiveFilters(),
            'periodLabel' => $this->periodLabel(),
            'isCurrentPeriod' => $this->period === now()->format('Y-m'),
            'canSyncKsef' => (bool) Auth::user()?->hasPermission('ksef-invoices.update'),
        ]);
    }

    /**
     * Stan importu KSeF dla spółek aktywnych dziś.
     * Połączenie bierzemy z ostatniego zapisu — wejście na listę nie loguje się do KSeF.
     *
     * @return array{
     *     rows: \Illuminate\Support\Collection<int, array<string, mixed>>,
     *     total: int,
     *     done: int,
     *     waiting: int,
     *     bad: int,
     *     line: string,
     *     tone: string
     * }
     */
    private function importBoard(): array
    {
        $this->normalizePeriod();
        $today = now()->toDateString();
        $companies = Company::query()
            ->activeDuring($today, $today)
            ->with(['ksefCredential' => function ($query) {
                $query->select(['id', 'company_id', 'status', 'environment', 'last_verified_at', 'last_error']);
            }])
            ->orderBy('name')
            ->get(['id', 'name', 'requires_ksef', 'country']);

        [$year, $month] = array_map('intval', explode('-', $this->period));
        $monthStart = CarbonImmutable::create($year, $month, 1)->startOfMonth()->toDateString();
        $monthEnd = CarbonImmutable::create($year, $month, 1)->endOfMonth()->toDateString();
        $companyIds = $companies->pluck('id');
        $counts = $companyIds->isEmpty()
            ? collect()
            : KsefInvoice::query()
                ->whereIn('company_id', $companyIds)
                ->whereYear('issue_date', $year)
                ->whereMonth('issue_date', $month)
                ->selectRaw('company_id, COUNT(*) as invoices, MAX(created_at) as imported_at')
                ->groupBy('company_id')
                ->get()
                ->keyBy('company_id');
        $runs = $companyIds->isEmpty()
            ? collect()
            : KsefSyncRun::query()
                ->whereIn('company_id', $companyIds)
                ->where('status', KsefSyncRun::STATUS_SUCCESS)
                ->whereDate('date_from', '<=', $monthEnd)
                ->whereDate('date_to', '>=', $monthStart)
                ->with('triggeredBy:id,name')
                ->orderByDesc('finished_at')
                ->orderByDesc('id')
                ->get()
                ->unique('company_id')
                ->keyBy('company_id');

        $rows = $companies->map(function (Company $company) use ($counts, $runs) {
            $credential = $company->ksefCredential;
            $connected = $credential?->status === KsefCredential::STATUS_CONNECTED;
            $count = (int) ($counts[$company->id]->invoices ?? 0);
            $importedAt = $counts[$company->id]->imported_at ?? null;
            $run = $runs[$company->id] ?? null;

            if (! $company->requiresKsef()) {
                $state = 'skip';
                $label = 'Poza KSeF';
                $detail = 'Spółka zagraniczna — bez obowiązku KSeF';
            } elseif (! $connected) {
                $state = 'bad';
                $label = 'Nie ok';
                $detail = $credential === null
                    ? 'Brak certyfikatu'
                    : ($credential->last_error ?: 'Ostatnie logowanie nie przeszło');
            } elseif ($count === 0) {
                $state = 'wait';
                $label = 'Importuj';
                $detail = 'Połączenie zapisane, w tym miesiącu faktur jeszcze nie ma';
            } else {
                $state = 'ok';
                $label = 'Zaimportowano';
                $detail = '';
            }

            return [
                'id' => $company->id,
                'name' => $company->name,
                'state' => $state,
                'label' => $label,
                'detail' => $detail,
                'checked_at' => $credential?->last_verified_at?->format('d.m.Y H:i'),
                'fetched_on' => $count > 0 ? $this->polishDay($run?->finished_at ?? $importedAt) : null,
                'fetched_by' => $run?->triggeredBy?->name,
                'fetched_word' => $this->fetchedWord($count),
                'invoices' => $count,
            ];
        })->values();

        $required = $rows->where('state', '!=', 'skip');
        $done = $required->where('state', 'ok')->count();
        $waiting = $required->where('state', 'wait')->count();
        $bad = $required->where('state', 'bad')->count();
        $skipped = $rows->where('state', 'skip')->count();
        $total = $required->count();

        return [
            'rows' => $rows,
            'total' => $total,
            'done' => $done,
            'waiting' => $waiting,
            'bad' => $bad,
            'skipped' => $skipped,
            'line' => $this->importLine($done, $waiting, $bad, $skipped, $total),
            'tone' => $bad > 0 ? 'gap' : ($waiting > 0 ? 'partial' : 'ok'),
        ];
    }

    private function importLine(int $done, int $waiting, int $bad, int $skipped, int $total): string
    {
        if ($total === 0 && $skipped === 0) {
            return '';
        }

        $month = $this->periodLabel();

        if ($total > 0 && $done === $total && $bad === 0 && $waiting === 0) {
            $line = 'Za '.$month.' wszystkie spółki objęte KSeF mają już faktury.';
            if ($skipped > 0) {
                $line .= ' '.$skipped.' poza KSeF.';
            }

            return $line;
        }

        if ($total === 0 && $skipped > 0) {
            return 'Za '.$month.' wszystkie aktywne spółki są poza KSeF.';
        }

        $parts = [];
        if ($bad > 0) {
            $parts[] = $bad.' bez połączenia';
        }
        if ($waiting > 0) {
            $parts[] = $waiting.' do importu';
        }
        if ($done > 0) {
            $parts[] = $done.' '.$this->importedWord($done);
        }
        if ($skipped > 0) {
            $parts[] = $skipped.' poza KSeF';
        }

        return 'Za '.$month.': '.implode(', ', $parts).'.';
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

    private function assertCanSync(): void
    {
        abort_unless(Auth::user()?->hasPermission('ksef-invoices.update'), 403);
    }

    private function fetchedWord(int $count): string
    {
        if ($count === 1) {
            return 'fakturę';
        }

        $mod10 = $count % 10;
        $mod100 = $count % 100;

        return ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) ? 'faktury' : 'faktur';
    }

    private function newInvoiceWord(int $count): string
    {
        if ($count === 1) {
            return 'nową';
        }

        $mod10 = $count % 10;
        $mod100 = $count % 100;

        return ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) ? 'nowe' : 'nowych';
    }

    private function polishDay(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return \Carbon\Carbon::parse($value)->locale('pl')->translatedFormat('j F');
    }

    private function clearImportNotice(): void
    {
        $this->importMessage = '';
        $this->importMessageTone = '';
        $this->importResult = null;
    }

    private function showImportResult(string $tone, string $company, int $found = 0, int $created = 0, ?string $error = null): void
    {
        $month = $this->periodLabel();
        $foundWord = $this->fetchedWord($found);
        $createdWord = $this->newInvoiceWord($created);
        $this->importMessageTone = $tone;
        $this->importResult = [
            'tone' => $tone,
            'company' => $company,
            'month' => $month,
            'found' => $found,
            'created' => $created,
            'found_word' => $foundWord,
            'created_word' => $createdWord,
            'error' => $error,
        ];
        $this->importMessage = $tone === 'success'
            ? "Pobieranie faktur spółki {$company} za {$month} zakończyło się powodzeniem. Pobrano {$found} {$foundWord}, w tym {$created} {$createdWord}."
            : trim("Pobieranie faktur spółki {$company} za {$month} zakończyło się błędem. {$error}");
    }

    private function importedWord(int $count): string
    {
        $mod10 = $count % 10;
        $mod100 = $count % 100;
        if ($count === 1) {
            return 'zaimportowana';
        }

        return ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) ? 'zaimportowane' : 'zaimportowanych';
    }

    private function filteredQuery(): Builder
    {
        $this->normalizePeriod();
        [$year, $month] = array_map('intval', explode('-', $this->period));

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
            ->whereYear('issue_date', $year)
            ->whereMonth('issue_date', $month)
            ->when($this->typeFilter !== '', fn (Builder $q) => $q->where('invoice_type', $this->typeFilter))
            ->when($this->currencyFilter !== '', fn (Builder $q) => $q->where('currency', $this->currencyFilter));
    }
}
