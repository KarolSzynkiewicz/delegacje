<div class="ksef-root" x-data="{ filtersOpen: false }" x-on:ksef-company-filtered.window="document.getElementById('ksef-ops')?.scrollIntoView({ behavior: 'smooth', block: 'start' })">
    @php $companyLabels = $companies->pluck('name', 'id'); @endphp

    <div class="bank-month-nav mb-3">
        <button type="button" class="bank-month-nav__btn" wire:click="previousMonth" title="Poprzedni miesiąc" aria-label="Poprzedni miesiąc">
            <i class="bi bi-chevron-left"></i>
        </button>
        <div class="bank-month-nav__label">
            <span class="bank-month-nav__hint">Faktury z miesiąca</span>
            <span class="bank-month-nav__value">{{ $periodLabel }}</span>
        </div>
        @if(! $isCurrentPeriod)
            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="goToCurrentMonth">
                Bieżący
            </button>
        @endif
        <button type="button" class="bank-month-nav__btn" wire:click="nextMonth" title="Następny miesiąc" aria-label="Następny miesiąc">
            <i class="bi bi-chevron-right"></i>
        </button>
    </div>

    @if($importResult)
        <div class="ksef-result is-{{ $importResult['tone'] }}" role="status">
            <span class="ksef-result__mark" aria-hidden="true">
                <i class="bi {{ $importResult['tone'] === 'success' ? 'bi-check2' : 'bi-exclamation-lg' }}"></i>
            </span>
            <div class="ksef-result__copy">
                <p class="ksef-result__lead">
                    Pobieranie faktur
                    @if($importResult['company'] !== '')
                        spółki <span class="ksef-result__key">{{ $importResult['company'] }}</span>
                    @endif
                    za <span class="ksef-result__key">{{ $importResult['month'] }}</span>
                    zakończyło się
                    <span class="ksef-result__status">{{ $importResult['tone'] === 'success' ? 'powodzeniem' : 'błędem' }}</span>.
                </p>
                @if($importResult['tone'] === 'success')
                    <p class="ksef-result__stats">
                        Pobrano <strong class="font-mono">{{ $importResult['found'] }}</strong> {{ $importResult['found_word'] }},
                        w tym <strong class="font-mono">{{ $importResult['created'] }}</strong> {{ $importResult['created_word'] }}.
                    </p>
                @elseif($importResult['error'])
                    <p class="ksef-result__stats">{{ $importResult['error'] }}</p>
                @endif
            </div>
        </div>
    @endif

    @if($importBoard['rows']->isNotEmpty())
        @php
            $importPerPage = 4;
            $importPages = max(1, (int) ceil($importBoard['rows']->count() / $importPerPage));
            $importPageSafe = min(max(1, (int) $importPage), $importPages);
            $importRows = $importBoard['rows']->forPage($importPageSafe, $importPerPage)->values();
            $importPct = $importBoard['total'] > 0
                ? (int) round($importBoard['done'] / $importBoard['total'] * 100)
                : 100;
        @endphp
        <section class="bank-coverage ksef-import mb-3 is-{{ $importBoard['tone'] }} {{ $importOpen ? 'is-open' : '' }}">
            <button
                type="button"
                class="bank-coverage__intro"
                wire:click="toggleImport"
                aria-expanded="{{ $importOpen ? 'true' : 'false' }}"
                x-data="{
                    booting: !window.__impekKsefBooted,
                    line: @js('Impek: '.$importBoard['line']),
                    typed: '',
                    timer: null,
                    tick() {
                        clearTimeout(this.timer);
                        const full = this.line;
                        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                        const finished = window.__impekKsefLine === full && (window.__impekKsefTyped || 0) >= full.length;
                        if (reduce || finished) {
                            this.booting = false;
                            this.typed = full;
                            window.__impekKsefBooted = true;
                            window.__impekKsefLine = full;
                            window.__impekKsefTyped = full.length;
                            return;
                        }
                        if (window.__impekKsefLine !== full) window.__impekKsefTyped = 0;
                        window.__impekKsefLine = full;
                        window.__impekKsefBooted = true;
                        this.booting = false;
                        const run = (window.__impekKsefRun = (window.__impekKsefRun || 0) + 1);
                        const step = () => {
                            if (window.__impekKsefRun !== run) return;
                            const i = (window.__impekKsefTyped || 0) + 1;
                            window.__impekKsefTyped = i;
                            this.typed = full.slice(0, i);
                            if (i >= full.length) return;
                            const ch = full.charAt(i - 1);
                            const delay = ch === ' ' ? 8 : ('.,—'.includes(ch) ? 70 : 18);
                            this.timer = setTimeout(step, delay);
                        };
                        this.typed = full.slice(0, window.__impekKsefTyped || 0);
                        step();
                    },
                }"
                x-init="booting ? setTimeout(() => tick(), 700) : tick()"
            >
                <span class="bank-coverage__impek" title="Impek">
                    <x-ask-chrono-bot variant="orb" :size="52" x-bind:class="booting ? 'ac-bot--thinking' : ''" />
                </span>
                <span class="bank-coverage__intro-copy">
                    <span class="bank-coverage__title">Import faktur KSeF</span>
                    <span class="bank-coverage__lead">
                        <span class="visually-hidden">Impek: {{ $importBoard['line'] }}</span>
                        <span aria-hidden="true" x-text="booting ? 'Impek sprawdza aktywne spółki…' : typed"></span><span class="bank-coverage__caret" aria-hidden="true" x-show="!booting && typed.length < line.length" x-cloak></span>
                    </span>
                    <span
                        class="bank-coverage__load"
                        :class="booting ? 'is-booting' : 'is-settled'"
                        style="--coverage-pct: {{ $importPct }}%"
                        role="progressbar"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="{{ $importPct }}"
                        aria-label="Spółki z zaimportowanymi fakturami"
                    >
                        <span></span>
                        <em class="font-mono">{{ $importBoard['done'] }}/{{ $importBoard['total'] }}</em>
                    </span>
                </span>
                <span class="bank-coverage__details">
                    {{ $importOpen ? 'Zwiń' : 'Zobacz szczegóły' }}
                    <span class="bank-coverage__chevron {{ $importOpen ? 'is-open' : '' }}" aria-hidden="true"></span>
                </span>
            </button>
            <div class="bank-coverage__board" @unless($importOpen) inert @endunless>
                <div class="bank-coverage__board-clip ksef-import__clip">
                    <div class="ksef-import__list">
                        <p class="bank-coverage__hint">Aktywne spółki. Połączenie z ostatniego zapisu, bez logowania do KSeF. Pobranie bierze {{ $periodLabel }}.</p>
                        <div class="ksef-import__cols">
                            <span>Spółka</span>
                            <span>Stan</span>
                            <span>Akcje</span>
                        </div>
                        @foreach($importRows as $row)
                            <div class="bank-coverage__row ksef-import__row is-{{ $row['state'] === 'ok' || $row['state'] === 'skip' ? 'ok' : ($row['state'] === 'wait' ? 'partial' : 'gap') }} {{ $companyFilter === (string) $row['id'] ? 'is-filtered' : '' }}" wire:key="ksef-import-{{ $row['id'] }}">
                                <div class="bank-coverage__account">
                                    <span class="bank-coverage__label">{{ $row['name'] }}</span>
                                </div>
                                <div class="bank-coverage__state">
                                    <div class="bank-coverage__state-line">
                                        <span class="bank-coverage__dot"></span>
                                        <span class="bank-coverage__state-title {{ $row['state'] === 'bad' ? 'is-missing' : '' }}">{{ $row['label'] }}</span>
                                        @if($row['state'] === 'ok')
                                            <span class="bank-coverage__count is-ok">{{ $row['invoices'] }}</span>
                                        @endif
                                    </div>
                                    <div class="bank-coverage__state-sub">
                                        @if($row['state'] === 'ok')
                                            <span class="ksef-import__meta">
                                                @if($row['fetched_on'])
                                                    <span class="ksef-import__when">{{ $row['fetched_on'] }}</span>
                                                @endif
                                                <span>pobrano <strong class="font-mono">{{ $row['invoices'] }}</strong> {{ $row['fetched_word'] }}</span>
                                                @if($row['fetched_by'])
                                                    <span class="ksef-import__who"><i class="bi bi-person"></i> importował {{ $row['fetched_by'] }}</span>
                                                @endif
                                            </span>
                                        @else
                                            {{ $row['detail'] }}
                                            @if($row['state'] !== 'skip' && $row['checked_at'])
                                                · sprawdzone {{ $row['checked_at'] }}
                                            @endif
                                        @endif
                                    </div>
                                </div>
                                <div class="bank-coverage__actions">
                                    <button
                                        type="button"
                                        class="bank-coverage__icon {{ $companyFilter === (string) $row['id'] ? 'is-on' : '' }}"
                                        wire:click="filterImportCompany({{ $row['id'] }})"
                                        title="Pokaż faktury tej spółki"
                                        aria-label="Pokaż faktury spółki {{ $row['name'] }}"
                                    >
                                        <i class="bi bi-list-ul"></i>
                                    </button>
                                    @if($row['state'] === 'skip')
                                        <a
                                            class="bank-coverage__icon"
                                            href="{{ route('companies.edit', $row['id']) }}"
                                            title="Edytuj wymóg KSeF w danych spółki"
                                            aria-label="Edytuj spółkę {{ $row['name'] }}"
                                        >
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @elseif($row['state'] === 'bad')
                                        <a
                                            class="bank-coverage__icon"
                                            href="{{ route('companies.ksef.show', $row['id']) }}"
                                            title="Połącz spółkę z KSeF"
                                            aria-label="Połącz spółkę {{ $row['name'] }} z KSeF"
                                        >
                                            <i class="bi bi-plug"></i>
                                        </a>
                                    @elseif($canSyncKsef)
                                        <button
                                            type="button"
                                            class="bank-coverage__icon"
                                            wire:click="downloadInvoices({{ $row['id'] }})"
                                            wire:loading.class="is-busy"
                                            wire:loading.attr="disabled"
                                            wire:target="downloadInvoices"
                                            title="Pobierz faktury kosztowe za {{ $periodLabel }}"
                                            aria-label="Pobierz faktury spółki {{ $row['name'] }}"
                                        >
                                            <i class="bi bi-download" wire:loading.remove wire:target="downloadInvoices"></i>
                                            <i class="bi bi-arrow-repeat" wire:loading wire:target="downloadInvoices"></i>
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                        @if($importPages > 1)
                            <div class="bank-coverage__pager">
                                <button type="button" wire:click="setImportPage({{ $importPageSafe - 1 }})" @disabled($importPageSafe <= 1) aria-label="Poprzednie spółki">‹</button>
                                <span class="font-mono">{{ ($importPageSafe - 1) * $importPerPage + 1 }}–{{ min($importPageSafe * $importPerPage, $importBoard['rows']->count()) }} z {{ $importBoard['rows']->count() }}</span>
                                <button type="button" wire:click="setImportPage({{ $importPageSafe + 1 }})" @disabled($importPageSafe >= $importPages) aria-label="Następne spółki">›</button>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </section>
    @endif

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

    <div id="ksef-ops">
    <x-data-table :paginator="$invoices" :has-filters="$hasFilters">
        <x-slot:filters>
            <x-data-table-filters :count="$invoices->total()">
                <div class="ksef-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <x-ui.input
                        type="search"
                        name="search"
                        id="ksef-search"
                        wire:model.live.debounce.300ms="search"
                        class="form-control-sm"
                        placeholder="Szukaj: numer, kontrahent, NIP, numer KSeF…"
                        autocomplete="off"
                        aria-label="Szukaj"
                    />
                </div>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary ksef-filter-toggle"
                    @click="filtersOpen = !filtersOpen"
                    :aria-expanded="filtersOpen"
                    aria-controls="ksef-filters"
                >
                    <i class="bi bi-sliders me-1" aria-hidden="true"></i>Filtry
                    <i class="bi bi-chevron-down ms-1" aria-hidden="true"></i>
                </button>
            </x-data-table-filters>

            <div id="ksef-filters" class="ksef-filters" x-cloak x-show="filtersOpen" @keydown.escape.window="filtersOpen = false">
                <select wire:model.live="companyFilter" class="form-select form-select-sm" aria-label="Spółka">
                    <option value="">Spółka</option>
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->name }}</option>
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
            </div>
        </x-slot:filters>

        <x-slot:activeFilters>
            @if($search !== '')
                <x-data-table-filter-chip label="Szukaj: {{ $search }}" wire:click="$set('search', '')" />
            @endif
            @if($companyFilter !== '')
                <x-data-table-filter-chip label="Spółka: {{ $companyLabels[(int) $companyFilter] ?? $companyFilter }}" wire:click="$set('companyFilter', '')" />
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
    </div>

    {{-- Vite bywa wyłączony — style krytyczne dla czytelności lokalnie. --}}
    <style>
        .ksef-root { min-width: 0; width: 100%; }
        .ksef-root [x-cloak] { display: none !important; }
        .ksef-root .dt-filters-card,
        .ksef-root .dt-table-card { min-width: 0; padding: .75rem !important; }
        .ksef-root .dt-filters-card__body { padding: 0 !important; }
        .ksef-root .dt-toolbar { flex-wrap: wrap; align-items: center; }
        .ksef-root .dt-toolbar__fields { flex: 1 1 21rem; flex-wrap: nowrap; overflow: visible; min-width: 0; }
        .ksef-root .dt-toolbar__meta { flex-wrap: wrap; max-width: 100%; }
        .ksef-search { position: relative; min-width: 0; flex: 1; }
        .ksef-search i { position: absolute; left: .8rem; top: 50%; transform: translateY(-50%); color: var(--text-muted); pointer-events: none; z-index: 2; }
        .ksef-root .ksef-search input.form-control {
            width: 100%; min-width: 0; max-width: none; height: 2.5rem;
            padding-left: 2.25rem !important; font-size: .83rem !important;
        }
        .ksef-root .ksef-filter-toggle { white-space: nowrap; padding: .5rem .85rem !important; font-size: .82rem !important; }
        .ksef-filter-toggle[aria-expanded="true"] .bi-chevron-down { transform: rotate(180deg); }
        .ksef-filters {
            display: grid; grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: .65rem; margin-top: .75rem; padding-top: .75rem;
            border-top: 1px solid var(--glass-border);
        }
        .ksef-root .ksef-filters .form-select {
            width: 100%; min-width: 0; max-width: none; height: 2.5rem;
            padding-block: .4rem !important; font-size: .83rem !important;
        }
        .ksef-root .table { width: 100%; }
        @media (max-width: 64rem) {
            .ksef-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 44rem) {
            .ksef-root .dt-toolbar__fields, .ksef-root .dt-toolbar__meta { width: 100%; flex-basis: 100%; }
            .ksef-root .dt-toolbar__meta { justify-content: flex-start; margin-left: 0; }
            .ksef-filters { grid-template-columns: minmax(0, 1fr); }
        }
        .bank-month-nav {
            display: flex; align-items: center; gap: 0.55rem; width: 100%;
            padding: 0.55rem 0.75rem;
            border: 1px solid var(--glass-border);
            border-radius: 16px;
            background: rgba(13, 18, 30, 0.45);
        }
        .bank-month-nav__btn {
            width: 2rem; height: 2rem; border-radius: 10px;
            border: 1px solid var(--glass-border);
            background: rgba(255, 255, 255, 0.04);
            color: var(--text-main);
            display: inline-flex; align-items: center; justify-content: center;
        }
        .bank-month-nav__btn:hover { border-color: rgba(96, 165, 250, 0.45); background: rgba(59, 130, 246, 0.12); }
        .bank-month-nav__label { display: flex; flex-direction: column; align-items: center; flex: 1; min-width: 0; padding: 0 0.25rem; text-align: center; }
        .bank-month-nav__hint {
            font-size: 0.62rem; font-weight: 650; letter-spacing: 0.06em;
            text-transform: uppercase; color: var(--text-muted); line-height: 1.2;
        }
        .bank-month-nav__value { font-size: 1.05rem; font-weight: 650; line-height: 1.2; }
        .ksef-result {
            display: flex; align-items: flex-start; gap: 0.85rem;
            margin-bottom: 0.75rem; padding: 0.9rem 1rem;
            border: 1px solid rgba(74, 222, 128, 0.35); border-radius: 16px;
            background: rgba(13, 18, 30, 0.72);
        }
        .ksef-result.is-danger { border-color: rgba(248, 113, 113, 0.45); }
        .ksef-result__mark {
            flex: none; width: 2.4rem; height: 2.4rem; border-radius: 12px; margin-top: 0.1rem;
            display: inline-flex; align-items: center; justify-content: center;
            background: rgba(74, 222, 128, 0.16); color: #4ade80; font-size: 1.15rem;
        }
        .ksef-result.is-danger .ksef-result__mark { background: rgba(248, 113, 113, 0.16); color: #fca5a5; }
        .ksef-result__copy { min-width: 0; }
        .ksef-result__lead { margin: 0; font-size: 1rem; font-weight: 500; line-height: 1.45; color: var(--text-main); }
        .ksef-result__key { font-weight: 700; color: #fff; }
        .ksef-result__status { font-weight: 700; color: #4ade80; }
        .ksef-result.is-danger .ksef-result__status { color: #fca5a5; }
        .ksef-result__stats { margin: 0.35rem 0 0; font-size: 0.95rem; line-height: 1.4; color: #e2e8f0; }
        .ksef-result__stats strong { font-size: 1.15rem; font-weight: 700; color: #fff; }
        .ksef-import__meta { display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem 0.55rem; color: #e2e8f0; }
        .ksef-import__when { font-weight: 700; color: #fff; }
        .ksef-import__meta strong { color: #fff; font-weight: 700; }
        .ksef-import__who {
            display: inline-flex; align-items: center; gap: 0.3rem;
            padding: 0.12rem 0.55rem; border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.18); background: rgba(255, 255, 255, 0.08);
            color: #fff; font-weight: 600;
        }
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
        .ksef-import.bank-coverage { display: flex; flex-direction: column; gap: 0.75rem; }
        .ksef-import .bank-coverage__intro {
            display: flex; align-items: center; justify-content: space-between; gap: 1rem;
            width: 100%; text-align: left; color: inherit; cursor: pointer;
            border: 1px solid var(--glass-border); border-radius: 16px;
            background: rgba(13, 18, 30, 0.45); padding: 0.75rem 1rem;
        }
        .ksef-import .bank-coverage__intro:hover { border-color: rgba(59, 130, 246, 0.45); }
        .ksef-import.bank-coverage.is-open { gap: 0; }
        .ksef-import.is-open .bank-coverage__intro { border-radius: 16px 16px 0 0; border-bottom-color: transparent; }
        .ksef-import .bank-coverage__intro-copy { min-width: 0; flex: 1; }
        .ksef-import .bank-coverage__impek { flex: none; display: flex; }
        .ksef-import .bank-coverage__title { margin: 0; font-size: 1.05rem; font-weight: 650; display: block; }
        .ksef-import .bank-coverage__lead { margin: 0.2rem 0 0; font-size: 0.88rem; color: #e2e8f0; display: block; line-height: 1.4; }
        .ksef-import .bank-coverage__load { display: flex; align-items: center; gap: 0.55rem; margin-top: 0.4rem; max-width: 16rem; }
        .ksef-import .bank-coverage__load > span { position: relative; flex: 1; height: 4px; border-radius: 999px; background: rgba(255,255,255,0.08); overflow: hidden; }
        .ksef-import .bank-coverage__load > span::after {
            content: ""; position: absolute; inset: 0 auto 0 0; width: var(--coverage-pct);
            border-radius: inherit; background: linear-gradient(135deg, var(--primary), var(--accent));
        }
        .ksef-import .bank-coverage__load.is-booting > span::after { width: 38%; animation: ksef-import-scan 0.9s ease-in-out infinite; }
        .ksef-import .bank-coverage__load em { font-style: normal; font-size: 0.78rem; color: #e2e8f0; }
        .ksef-import .bank-coverage__details {
            flex: none; display: inline-flex; align-items: center; gap: 0.4rem;
            border: 1px solid rgba(59, 130, 246, 0.5); border-radius: 999px;
            padding: 0.32rem 0.7rem; font-size: 0.72rem; font-weight: 650;
            color: var(--text-main); background: rgba(59, 130, 246, 0.14);
        }
        .ksef-import .bank-coverage__chevron {
            width: 0.5rem; height: 0.5rem; border-right: 2px solid var(--text-muted); border-bottom: 2px solid var(--text-muted);
            transform: rotate(-45deg);
        }
        .ksef-import .bank-coverage__chevron.is-open { transform: rotate(45deg); }
        .ksef-import .bank-coverage__caret {
            display: inline-block; width: 1px; height: 0.9em; margin-left: 1px;
            background: currentColor; vertical-align: text-bottom; animation: ksef-import-caret 0.85s steps(1) infinite;
        }
        .ksef-import .bank-coverage__board { display: grid; grid-template-rows: 0fr; transition: grid-template-rows 0.45s cubic-bezier(.2, .8, .2, 1); }
        .ksef-import.is-open .bank-coverage__board { grid-template-rows: 1fr; }
        .ksef-import .bank-coverage__board-clip { overflow: hidden; min-height: 0; border: 1px solid transparent; border-top: 0; border-radius: 0 0 16px 16px; background: rgba(13, 18, 30, 0.45); }
        .ksef-import.is-open .bank-coverage__board-clip { border-color: var(--glass-border); }
        .ksef-import .bank-coverage__hint { font-size: 0.86rem; color: #cbd5e1; line-height: 1.45; margin: 0 0 0.85rem; }
        .ksef-import .bank-coverage__row { padding: 0.75rem 0.15rem; border-top: 1px solid var(--glass-border); }
        .ksef-import.is-open .bank-coverage__row { animation: ksef-import-row 0.35s ease both; }
        .ksef-import .bank-coverage__label { font-size: 0.98rem; font-weight: 650; color: #fff; }
        .ksef-import .bank-coverage__state-line { display: flex; align-items: center; gap: 0.45rem; }
        .ksef-import .bank-coverage__dot { flex: none; width: 0.5rem; height: 0.5rem; border-radius: 999px; background: #f87171; }
        .ksef-import .bank-coverage__row.is-ok .bank-coverage__dot { background: #4ade80; }
        .ksef-import .bank-coverage__state-title { font-size: 0.95rem; font-weight: 650; color: #f8fafc; }
        .ksef-import .bank-coverage__row.is-ok .bank-coverage__state-title { color: #4ade80; }
        .ksef-import .bank-coverage__state-title.is-missing { color: #fca5a5; }
        .ksef-import .bank-coverage__state-sub { margin-top: 0.28rem; font-size: 0.86rem; line-height: 1.4; color: #cbd5e1; }
        .ksef-import .bank-coverage__count { font-size: 0.78rem; font-weight: 700; border-radius: 999px; padding: 0.08rem 0.5rem; background: rgba(74, 222, 128, 0.16); color: #bbf7d0; }
        .ksef-import .bank-coverage__actions { display: flex; justify-content: flex-end; align-items: center; gap: 0.35rem; }
        .ksef-import .bank-coverage__icon {
            width: 2rem; height: 2rem; border-radius: 10px; border: 1px solid var(--glass-border);
            background: rgba(255,255,255,0.03); color: var(--text-muted);
            display: inline-flex; align-items: center; justify-content: center; text-decoration: none; padding: 0;
        }
        .ksef-import .bank-coverage__icon:hover { color: var(--text-main); border-color: rgba(96, 165, 250, 0.55); }
        .ksef-import .bank-coverage__icon.is-on { color: #93c5fd; border-color: rgba(96, 165, 250, 0.7); background: rgba(59, 130, 246, 0.16); }
        .ksef-import .bank-coverage__icon.is-busy,
        .ksef-import .bank-coverage__icon:disabled {
            color: var(--text-main); border-color: rgba(96, 165, 250, 0.55);
            animation: ksef-import-act 0.7s ease;
        }
        @keyframes ksef-import-act {
            from { transform: scale(0.96); background: rgba(59, 130, 246, 0.16); }
            to { transform: none; background: transparent; }
        }
        .ksef-import .bank-coverage__row.is-filtered { background: rgba(59, 130, 246, 0.08); }
        .ksef-import .bank-coverage__pager { display: flex; align-items: center; justify-content: space-between; gap: 0.35rem; padding-top: 0.55rem; }
        .ksef-import .bank-coverage__pager button { border: 1px solid var(--glass-border); background: transparent; color: var(--text-muted); border-radius: 999px; width: 1.6rem; height: 1.6rem; padding: 0; }
        .ksef-import .bank-coverage__pager button:disabled { opacity: 0.35; }
        .ksef-import .bank-coverage__pager span { font-size: 0.68rem; color: var(--text-muted); }
        @keyframes ksef-import-scan { 0% { transform: translateX(-140%); } 100% { transform: translateX(280%); } }
        @keyframes ksef-import-caret { 50% { opacity: 0; } }
        @keyframes ksef-import-row { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) {
            .ksef-import .bank-coverage__board { transition: none; }
            .ksef-import .bank-coverage__load.is-booting > span::after,
            .ksef-import .bank-coverage__caret,
            .ksef-import.is-open .bank-coverage__row,
            .ksef-import .bank-coverage__icon.is-busy { animation: none; }
            .ksef-import .bank-coverage__load.is-booting > span::after { width: var(--coverage-pct); }
        }
        .ksef-import .bank-coverage__board-clip,
        .ksef-import__clip { display: block; }
        .ksef-import__list { padding: 0.85rem 1rem 0.7rem; }
        .ksef-import__cols, .ksef-import__row {
            display: grid;
            grid-template-columns: minmax(9rem, 1fr) minmax(12rem, 2fr) auto;
            gap: 0.5rem 0.8rem;
            align-items: center;
        }
        .ksef-import__cols {
            padding: 0 0.2rem 0.45rem;
            font-size: 0.72rem;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #cbd5e1;
        }
        .ksef-import .bank-coverage__row.is-gap .bank-coverage__dot { background: #f87171; }
        .ksef-import .bank-coverage__row.is-partial .bank-coverage__dot { background: #fcd34d; }
        .ksef-import .bank-coverage__row.is-partial .bank-coverage__state-title { color: #fde68a; }
        @media (max-width: 720px) {
            .ksef-import__cols { display: none; }
            .ksef-import__cols, .ksef-import__row { grid-template-columns: 1fr; }
            .ksef-import .bank-coverage__actions { justify-content: flex-start; }
        }
    </style>
</div>
