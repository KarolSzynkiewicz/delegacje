<div>
    @php $companyLabels = $companies->pluck('name', 'id'); @endphp

    <div class="ksef-totals mb-2">
        <div class="ksef-total ksef-total--count">
            <span class="ksef-total__label">Faktury</span>
            <span class="ksef-total__value font-mono">{{ $invoices->total() }}</span>
        </div>
        @forelse($totals as $row)
            <div class="ksef-total" title="Suma brutto {{ $row->invoices }} faktur w {{ $row->currency }}">
                <span class="ksef-total__label">Brutto {{ $row->currency }}</span>
                <span class="ksef-total__value font-mono">{{ number_format((float) $row->gross, 2, ',', ' ') }}</span>
            </div>
        @empty
            <div class="ksef-total">
                <span class="ksef-total__label">Brutto</span>
                <span class="ksef-total__value font-mono text-muted">—</span>
            </div>
        @endforelse
    </div>

    <x-data-table :paginator="$invoices" :has-filters="$hasFilters">
        <x-slot:filters>
            <x-data-table-filters :count="$invoices->total()">
                <x-data-table-search
                    wire:model.live.debounce.300ms="search"
                    placeholder="Szukaj: numer, kontrahent, NIP, numer KSeF…"
                    wide
                />

                <select wire:model.live="companyFilter" class="form-select form-select-sm" aria-label="Spółka">
                    <option value="">Spółka</option>
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->name }}</option>
                    @endforeach
                </select>

                <select wire:model.live="yearFilter" class="form-select form-select-sm" aria-label="Rok">
                    <option value="">Rok</option>
                    @foreach($years as $year)
                        <option value="{{ $year }}">{{ $year }}</option>
                    @endforeach
                </select>

                <select wire:model.live="monthFilter" class="form-select form-select-sm" aria-label="Miesiąc">
                    <option value="">Miesiąc</option>
                    @foreach($monthOptions as $num => $label)
                        <option value="{{ $num }}">{{ $label }}</option>
                    @endforeach
                </select>

                <select wire:model.live="typeFilter" class="form-select form-select-sm" aria-label="Rodzaj">
                    <option value="">Rodzaj</option>
                    @foreach($typeOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>

                <select wire:model.live="currencyFilter" class="form-select form-select-sm" aria-label="Waluta">
                    <option value="">Waluta</option>
                    @foreach($currencies as $currency)
                        <option value="{{ $currency }}">{{ $currency }}</option>
                    @endforeach
                </select>

                <select wire:model.live="environmentFilter" class="form-select form-select-sm" aria-label="Środowisko">
                    <option value="">Środowisko</option>
                    @foreach($environmentOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </x-data-table-filters>
        </x-slot:filters>

        <x-slot:activeFilters>
            @if($search !== '')
                <x-data-table-filter-chip label="Szukaj: {{ $search }}" wire:click="$set('search', '')" />
            @endif
            @if($companyFilter !== '')
                <x-data-table-filter-chip label="Spółka: {{ $companyLabels[(int) $companyFilter] ?? $companyFilter }}" wire:click="$set('companyFilter', '')" />
            @endif
            @if($yearFilter !== '')
                <x-data-table-filter-chip label="Rok: {{ $yearFilter }}" wire:click="$set('yearFilter', '')" />
            @endif
            @if($monthFilter !== '')
                <x-data-table-filter-chip label="Miesiąc: {{ $monthOptions[(int) $monthFilter] ?? $monthFilter }}" wire:click="$set('monthFilter', '')" />
            @endif
            @if($typeFilter !== '')
                <x-data-table-filter-chip label="Rodzaj: {{ $typeOptions[$typeFilter] ?? $typeFilter }}" wire:click="$set('typeFilter', '')" />
            @endif
            @if($currencyFilter !== '')
                <x-data-table-filter-chip label="Waluta: {{ $currencyFilter }}" wire:click="$set('currencyFilter', '')" />
            @endif
            @if($environmentFilter !== '')
                <x-data-table-filter-chip label="Środowisko: {{ $environmentOptions[$environmentFilter] ?? $environmentFilter }}" wire:click="$set('environmentFilter', '')" />
            @endif
        </x-slot:activeFilters>

        <x-slot:head>
            <tr>
                <x-livewire.sortable-header field="issue_date" :sortField="$sortField" :sortDirection="$sortDirection">Wystawiona</x-livewire.sortable-header>
                <x-livewire.sortable-header field="invoice_number" :sortField="$sortField" :sortDirection="$sortDirection">Numer</x-livewire.sortable-header>
                <x-livewire.sortable-header field="seller_name" :sortField="$sortField" :sortDirection="$sortDirection">Sprzedawca</x-livewire.sortable-header>
                <th class="text-start">Spółka</th>
                <th class="text-start">Rodzaj</th>
                <th class="text-end">Netto</th>
                <x-livewire.sortable-header field="gross_amount" :sortField="$sortField" :sortDirection="$sortDirection">Brutto</x-livewire.sortable-header>
                <th class="text-start">XML</th>
            </tr>
        </x-slot:head>

        <x-slot:body>
            @foreach($invoices as $invoice)
                @include('livewire.partials.ksef-invoice-row', ['invoice' => $invoice])
            @endforeach
        </x-slot:body>

        <x-slot:cards>
            @foreach($invoices as $invoice)
                @include('livewire.partials.ksef-invoice-row-card', ['invoice' => $invoice])
            @endforeach
        </x-slot:cards>

        <x-slot:empty>
            <x-ui.empty-state
                icon="file-earmark-text"
                :message="$hasFilters ? 'Brak faktur spełniających kryteria.' : 'Nie pobrano jeszcze faktur. Wejdź w spółkę → KSeF, wgraj certyfikat i pobierz okres.'"
                :has-filters="$hasFilters"
                clear-filters-action="wire:clearFilters"
            />
        </x-slot:empty>
    </x-data-table>

    {{-- Vite bywa wyłączony — style krytyczne dla czytelności lokalnie. --}}
    <style>
        .ksef-totals {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .ksef-total {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
            min-width: 9rem;
            padding: 0.6rem 0.9rem;
            border: 1px solid var(--glass-border);
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.03);
        }
        .ksef-total__label {
            font-size: 0.66rem;
            font-weight: 650;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--text-muted);
        }
        .ksef-total__value { font-size: 1.15rem; font-weight: 600; }
        .ksef-row-link { color: var(--text-main); text-decoration: none; }
        .ksef-row-link:hover { color: var(--primary); }
    </style>
</div>
