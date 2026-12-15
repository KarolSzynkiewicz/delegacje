<div
    class="cr-root"
    x-data="{ savedId: null, savedTimer: null }"
    x-on:cost-registry-saved.window="
        savedId = $event.detail.id;
        clearTimeout(savedTimer);
        savedTimer = setTimeout(() => savedId = null, 1400);
    "
>
    {{-- Rejestr = kontekst systemowy do matchingu. P&L / istotność / FV / spółka → wyciąg bankowy. --}}
    <div class="cr-kpis mb-2">
        <div class="cr-kpi cr-kpi--sum" title="Suma pozycji systemowych w bieżącym filtrze (nie dashboard P&L — ten buduje się z wyciągu).">
            <span class="cr-kpi__label">Suma (system)</span>
            <span class="cr-kpi__value">
                @forelse($summary['totals'] as $currency => $total)
                    <span class="font-mono">{{ number_format($total, 2, ',', ' ') }}<small>{{ $currency }}</small></span>
                @empty
                    <span class="font-mono text-muted">—</span>
                @endforelse
            </span>
        </div>

        <div class="cr-kpi">
            <span class="cr-kpi__label">Pozycje</span>
            <span class="cr-kpi__value font-mono">{{ $summary['count'] }}</span>
        </div>
    </div>

    <x-data-table :paginator="$entries" :has-filters="$hasFilters" class="cr-table">
        <x-slot:filters>
            <x-data-table-filters :count="$entries->total()">
                <x-slot:actions>
                    @php
                        $csvParams = array_filter([
                            'search' => $search,
                            'sourceTypeFilter' => $sourceTypeFilter,
                            'categoryGroupFilter' => $categoryGroupFilter,
                            'categoryFilter' => $categoryFilter,
                            'yearFilter' => $yearFilter,
                            'monthFilter' => $monthFilter,
                            'currencyFilter' => $currencyFilter,
                            'sortField' => $sortField !== 'period' ? $sortField : null,
                            'sortDirection' => $sortDirection !== 'desc' ? $sortDirection : null,
                        ], fn ($value) => $value !== null && $value !== '');
                    @endphp
                    @if($canUpdate && ! $showDraft)
                        <button type="button" class="btn btn-sm btn-primary" wire:click="startDraft">
                            + Dodaj koszt
                        </button>
                    @endif
                    <x-ui.button
                        variant="ghost"
                        class="btn-sm"
                        action="export"
                        routeName="cost-registry.export-csv"
                        :href="route('cost-registry.export-csv', $csvParams)"
                        title="Pobierz pozycje z bieżącymi filtrami jako CSV"
                    >
                        Eksport CSV
                    </x-ui.button>
                </x-slot:actions>

                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    class="form-control form-control-sm cr-filter--search"
                    placeholder="Szukaj: nazwa, komentarz, kwota…"
                    autocomplete="off"
                    aria-label="Szukaj"
                >

                <select wire:model.live="categoryGroupFilter" class="form-select form-select-sm" aria-label="Grupa">
                    <option value="">Grupa</option>
                    @foreach($categoryGroupOptions as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>

                <select wire:model.live="categoryFilter" class="form-select form-select-sm" aria-label="Kategoria">
                    <option value="">Kategoria</option>
                    @foreach($categoryLeafOptions as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>

                <select wire:model.live="yearFilter" class="form-select form-select-sm cr-filter--narrow" aria-label="Rok">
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

                <select wire:model.live="currencyFilter" class="form-select form-select-sm cr-filter--narrow" aria-label="Waluta">
                    <option value="">Waluta</option>
                    @foreach(['PLN', 'EUR', 'USD', 'GBP', 'CZK', 'NOK', 'SEK', 'DKK', 'CHF'] as $cur)
                        <option value="{{ $cur }}">{{ $cur }}</option>
                    @endforeach
                </select>

                <select wire:model.live="statementFilter" class="form-select form-select-sm cr-filter--statement" aria-label="Wyciąg do mapowania">
                    <option value="">Wyciąg do mapowania</option>
                    @foreach($statements as $statement)
                        <option value="{{ $statement->id }}">{{ $statementLabels[$statement->id] ?? $statement->mappingLabel() }}</option>
                    @endforeach
                </select>
            </x-data-table-filters>
        </x-slot:filters>

        <x-slot:activeFilters>
            @if($search !== '')
                <x-data-table-filter-chip label="Szukaj: {{ $search }}" wire:click="$set('search', '')" />
            @endif
            @if($categoryGroupFilter !== '')
                <x-data-table-filter-chip label="Grupa: {{ $categoryGroupOptions[$categoryGroupFilter] ?? $categoryGroupFilter }}" wire:click="$set('categoryGroupFilter', '')" />
            @endif
            @if($categoryFilter !== '')
                <x-data-table-filter-chip label="Kategoria: {{ $categoryLeafOptions[$categoryFilter] ?? $categoryFilter }}" wire:click="$set('categoryFilter', '')" />
            @endif
            @if($sourceTypeFilter !== '')
                <x-data-table-filter-chip label="Źródło: {{ $sourceTypeOptions[$sourceTypeFilter] ?? $sourceTypeFilter }}" wire:click="$set('sourceTypeFilter', '')" />
            @endif
            @if($yearFilter !== '')
                <x-data-table-filter-chip label="Rok: {{ $yearFilter }}" wire:click="$set('yearFilter', '')" />
            @endif
            @if($monthFilter !== '')
                <x-data-table-filter-chip label="Miesiąc: {{ $monthOptions[(int) $monthFilter] ?? $monthFilter }}" wire:click="$set('monthFilter', '')" />
            @endif
            @if($currencyFilter !== '')
                <x-data-table-filter-chip label="Waluta: {{ strtoupper($currencyFilter) }}" wire:click="$set('currencyFilter', '')" />
            @endif
            @if($statementFilter !== '')
                <x-data-table-filter-chip label="Wyciąg: {{ \Illuminate\Support\Str::limit($statementLabels[(int) $statementFilter] ?? $statementFilter, 48) }}" wire:click="$set('statementFilter', '')" />
            @endif
        </x-slot:activeFilters>

        <x-slot:head>
            <tr>
                <th class="text-end cr-lp-head">LP</th>
                <th class="text-start cr-zz-head" data-tip="Kod do tytułu przelewu bankowego">ZZ</th>
                <x-livewire.sortable-header field="name" :sortField="$sortField" :sortDirection="$sortDirection">Nazwa</x-livewire.sortable-header>
                <x-livewire.sortable-header field="category" :sortField="$sortField" :sortDirection="$sortDirection">Kat. / podkat.</x-livewire.sortable-header>
                <th class="text-start">Dotyczy</th>
                <th class="text-start">Data</th>
                <th class="text-end">Kwota</th>
                <th class="text-start">Komentarz</th>
                <th class="text-start">KSeF</th>
                <th class="text-start">Bank</th>
                <th class="text-end"><span class="visually-hidden">Źródło</span></th>
            </tr>
        </x-slot:head>

        <x-slot:body>
            @if($showDraft)
                @include('livewire.partials.cost-entry-draft-row')
            @endif
            @foreach($entries as $entry)
                @include('livewire.partials.cost-entry-row', [
                    'entry' => $entry,
                    'canUpdate' => $canUpdate,
                    'lp' => ($entries->firstItem() ?? 1) + $loop->index,
                ])
            @endforeach
        </x-slot:body>

        <x-slot:cards>
            @foreach($entries as $entry)
                @include('livewire.partials.cost-entry-row-card', [
                    'entry' => $entry,
                    'canUpdate' => $canUpdate,
                    'lp' => ($entries->firstItem() ?? 1) + $loop->index,
                ])
            @endforeach
        </x-slot:cards>

        <x-slot:empty>
            <x-ui.empty-state
                icon="receipt"
                :message="$hasFilters ? 'Brak kosztów spełniających kryteria.' : 'Brak kosztów. Dodaj pozycję przyciskiem „+ Dodaj koszt”.'"
                :has-filters="$hasFilters"
                clear-filters-action="wire:clearFilters"
            />
        </x-slot:empty>
    </x-data-table>

    @if(($canUpdate || $canLink) && $entries->count() > 0)
        <p class="cr-hint text-muted small mt-2 mb-0">
            <i class="bi bi-pencil-square me-1"></i>
            Wybierz wyciąg i przy pozycji użyj „+ Z wyciągu”, żeby spiąć koszt z obciążeniem — tak jak „+ Koszt z rejestru” na wyciągu.
        </p>
    @endif

    {{-- Vite bywa wyłączony — style krytyczne dla czytelności lokalnie. --}}
    <style>
        /* KPI */
        .cr-kpis {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
            gap: 0.5rem;
        }
        @media (max-width: 767.98px) {
            .cr-kpis { grid-template-columns: 1fr 1fr; }
            .cr-kpi--sum { grid-column: 1 / -1; }
        }
        .cr-kpi {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
            min-width: 0;
            padding: 0.6rem 0.9rem;
            border: 1px solid var(--glass-border);
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.03);
            color: var(--text-main);
            text-align: left;
        }
        .cr-kpi--btn { cursor: pointer; transition: border-color 0.15s ease, background 0.15s ease; }
        .cr-kpi--btn:hover { border-color: rgba(96, 165, 250, 0.45); background: rgba(255, 255, 255, 0.05); }
        .cr-kpi--active { border-color: var(--primary); background: rgba(59, 130, 246, 0.12); }
        .cr-kpi--warn .cr-kpi__value { color: #fbbf24; }
        .cr-kpi__label {
            font-size: 0.66rem;
            font-weight: 650;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--text-muted);
        }
        .cr-kpi__value {
            display: flex;
            flex-wrap: wrap;
            gap: 0.2rem 0.9rem;
            font-size: 1.15rem;
            font-weight: 600;
            line-height: 1.2;
            font-variant-numeric: tabular-nums;
        }
        .cr-kpi__value small {
            font-size: 0.68rem;
            font-weight: 600;
            color: var(--text-muted);
            margin-left: 0.3rem;
            letter-spacing: 0.04em;
        }

        /* Toolbar: pola wypełniają rząd i zawijają się zamiast poziomego scrolla */
        .cr-root .dt-toolbar__fields { flex-wrap: wrap; overflow: visible; }
        .cr-root .dt-toolbar__fields .form-control,
        .cr-root .dt-toolbar__fields .form-select { flex: 1 1 7.5rem; min-width: 7.5rem; max-width: none; }
        .cr-root .dt-toolbar__fields .cr-filter--search { flex: 2 1 12rem; min-width: 12rem; }
        .cr-root .dt-toolbar__fields .cr-filter--narrow { flex: 0 1 6rem; min-width: 6rem; }
        .cr-root .dt-toolbar__fields .cr-filter--statement { flex: 1.4 1 16rem; min-width: 14rem; max-width: 28rem; }
        .cr-lp-head, .cr-lp {
            width: 2.5rem; color: var(--text-muted); font-variant-numeric: tabular-nums;
            font-size: .78rem; white-space: nowrap;
        }
        .cr-lp { font-weight: 650; }
        .cr-zz-head {
            width: 4.5rem; min-width: 4.5rem; font-size: .68rem;
            letter-spacing: .04em; color: var(--text-muted);
        }
        .cr-zz-cell { white-space: nowrap; vertical-align: middle; }
        .cr-zz {
            display: inline-block; padding: .12rem .35rem; border-radius: 5px;
            border: 1px dashed rgba(148, 163, 184, .35);
            background: rgba(148, 163, 184, .08); color: #93c5fd;
            font-size: .72rem; font-weight: 650; letter-spacing: .02em; user-select: all;
        }
        .cr-bank-status { display: flex; flex-direction: column; align-items: flex-start; gap: .28rem; min-width: 0; }
        .cr-pay {
            display: inline-flex; align-items: center; gap: .28rem;
            font-size: .72rem; font-weight: 650; letter-spacing: .01em;
            padding: .12rem .45rem; border-radius: 999px;
            border: 1px solid transparent;
        }
        .cr-pay--yes {
            color: #86efac; background: rgba(34, 197, 94, .12);
            border-color: rgba(34, 197, 94, .28);
        }
        .cr-pay--no {
            color: #fcd34d; background: rgba(245, 158, 11, .1);
            border-color: rgba(245, 158, 11, .28);
        }
        .cr-bank-link { display: flex; align-items: center; gap: 0.2rem; min-width: 0; }
        .cr-bank-link .cr-link { min-width: 0; }
        .cr-bank-link__unlink {
            flex: 0 0 auto; border: 0; background: transparent; color: var(--text-muted);
            padding: 0 0.15rem; line-height: 1; font-size: 0.65rem;
        }
        .cr-bank-link__unlink:hover { color: #f87171; }
        .cr-map-btn {
            display: inline-flex; align-items: center; gap: 0.2rem;
            border: 1px dashed rgba(148, 163, 184, 0.35);
            background: transparent; color: var(--text-muted);
            font-size: 0.72rem; padding: 0.2rem 0.45rem; border-radius: 6px;
            width: fit-content;
        }
        .cr-map-btn:hover { color: var(--text-main); border-color: rgba(96, 165, 250, 0.55); }

        /* Tabela */
        .cr-table td { vertical-align: middle; }
        .cr-table td, .cr-table th { padding-left: 0.5rem !important; padding-right: 0.5rem !important; }
        .cr-table th.text-start, .cr-table th.text-end, .cr-table th.text-center { white-space: nowrap; }
        .cr-row { transition: background 0.4s ease; }
        .cr-row--saved { background: rgba(34, 197, 94, 0.12) !important; }
        .cr-row--irrelevant .cr-dim { opacity: 0.45; }
        .cr-row--irrelevant .cr-amount { text-decoration: line-through; }
        .cr-amount { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .cr-context { font-size: 0.72rem; color: var(--text-muted); white-space: nowrap; max-width: 14rem; overflow: hidden; text-overflow: ellipsis; }
        .cr-date { white-space: nowrap; font-size: 0.82rem; color: var(--text-muted); }

        /* Pola inline: wyglądają jak tekst, ramka pojawia się na hover/focus */
        .cr-inline.form-control, .cr-inline.form-select {
            background: transparent !important;
            border-color: transparent !important;
            border-radius: 8px !important;
            box-shadow: none !important;
            transition: border-color 0.15s ease, background 0.15s ease;
        }
        .cr-inline.form-select { padding-right: 1.6rem !important; background-position: right 0.4rem center !important; }
        .cr-table tr:hover .cr-inline.form-control,
        .cr-table tr:hover .cr-inline.form-select { border-color: var(--glass-border) !important; }
        .cr-inline.form-control:focus, .cr-inline.form-select:focus {
            background: var(--bg-input) !important;
            border-color: var(--primary) !important;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2) !important;
        }
        .cr-inline.is-invalid { border-color: #ef4444 !important; }
        .cr-inline:disabled { opacity: 1; color: var(--text-main) !important; -webkit-text-fill-color: var(--text-main) !important; cursor: default; }
        .cr-inline--name { min-width: 12rem; font-weight: 600; }
        .cr-inline--company { min-width: 8rem; }
        .cr-inline--period { min-width: 9rem; }
        .cr-inline--comment { min-width: 9rem; font-size: 0.8rem !important; color: var(--text-muted) !important; -webkit-text-fill-color: var(--text-muted) !important; }
        .cr-inline--comment:focus { color: var(--text-main) !important; -webkit-text-fill-color: var(--text-main) !important; }
        .cr-inline-error { display: block; color: #f87171; font-size: 0.7rem; margin-top: 0.15rem; }

        /* Toggle istotności */
        .cr-toggle {
            width: 2.1rem; height: 1.2rem;
            border-radius: 999px;
            border: 1px solid var(--glass-border);
            background: rgba(255, 255, 255, 0.08);
            position: relative;
            padding: 0;
            transition: background 0.15s ease, border-color 0.15s ease;
        }
        .cr-toggle::after {
            content: '';
            position: absolute; top: 2px; left: 2px;
            width: calc(1.2rem - 6px); height: calc(1.2rem - 6px);
            border-radius: 50%;
            background: var(--text-muted);
            transition: transform 0.15s ease, background 0.15s ease;
        }
        .cr-toggle--on { background: rgba(34, 197, 94, 0.25); border-color: rgba(34, 197, 94, 0.5); }
        .cr-toggle--on::after { transform: translateX(0.9rem); background: #22c55e; }
        .cr-toggle:disabled { cursor: default; opacity: 0.7; }
        .cr-source-link { color: var(--text-muted); }
        .cr-source-link:hover { color: var(--text-main); }
        .cr-links { display: flex; flex-direction: column; gap: 0.2rem; max-width: 12rem; }
        .cr-link {
            display: inline-flex; align-items: center; gap: 0.35rem;
            font-size: 0.75rem; line-height: 1.25; color: var(--primary);
            text-decoration: none; max-width: 100%;
        }
        .cr-link:hover { color: var(--accent); text-decoration: underline; }
        .cr-link__text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cr-link i { flex: 0 0 auto; opacity: 0.85; }
        .cr-manual-hint {
            font-size: 0.62rem; letter-spacing: 0.04em; text-transform: uppercase;
            color: var(--text-muted); padding-left: 0.35rem; margin-top: 0.1rem;
        }
        .cr-row--draft td { background: rgba(59, 130, 246, 0.08); vertical-align: top; }
        .cr-cat-cell { min-width: 9.5rem; max-width: 12rem; }
        .cr-cat-trigger {
            display: flex; flex-direction: column; align-items: flex-start; gap: 0.12rem;
            width: 100%; min-width: 0; text-align: left;
            padding: 0.35rem 0.5rem; border-radius: 8px;
            border: 1px solid transparent; background: transparent; color: var(--text-main);
            cursor: pointer; transition: border-color 0.15s ease, background 0.15s ease;
        }
        .cr-cat-trigger:hover, .cr-cat-trigger:focus-visible {
            border-color: rgba(96, 165, 250, 0.45); background: rgba(255, 255, 255, 0.04); outline: none;
        }
        .cr-cat-trigger--readonly { cursor: default; }
        .cr-cat-trigger__group {
            font-size: 0.72rem; font-weight: 650; letter-spacing: 0.02em;
            color: var(--text-main); line-height: 1.2;
        }
        .cr-cat-trigger__sub {
            font-size: 0.78rem; color: var(--text-muted); line-height: 1.25;
            max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }

        .cr-cat-picker-backdrop {
            position: fixed; inset: 0; z-index: 1080;
            display: flex; align-items: center; justify-content: center;
            padding: max(0.85rem, env(safe-area-inset-top)) 0.85rem max(0.85rem, env(safe-area-inset-bottom));
            background: rgba(2, 6, 14, 0.72);
            backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
        }
        .cr-cat-picker-panel {
            position: relative;
            width: min(720px, calc(100vw - 1.7rem));
            max-height: min(88vh, 780px);
            display: flex; flex-direction: column; overflow: hidden;
            border-radius: 16px;
            border: 1px solid rgba(148, 163, 184, 0.28);
            background: linear-gradient(180deg, rgba(30, 41, 59, 0.98), rgba(11, 16, 28, 0.98));
            box-shadow:
                0 0 0 1px rgba(255, 255, 255, 0.04) inset,
                0 24px 64px rgba(0, 0, 0, 0.55),
                0 8px 24px rgba(0, 0, 0, 0.35);
            color: var(--text-main);
        }
        .cr-cat-picker-panel::before {
            content: ''; position: absolute; left: 0; right: 0; top: 0; height: 2px;
            background: linear-gradient(90deg, var(--primary), var(--accent));
            pointer-events: none;
        }
        .cr-cat-picker-head {
            display: flex; align-items: flex-start; justify-content: space-between; gap: 0.75rem;
            padding: 1rem 1.05rem 0.85rem;
            border-bottom: 1px solid rgba(148, 163, 184, 0.18);
            flex-shrink: 0;
        }
        .cr-cat-picker-head__title { display: flex; align-items: center; gap: 0.65rem; min-width: 0; }
        .cr-cat-picker-head__icon {
            width: 2.1rem; height: 2.1rem; border-radius: 10px;
            display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.22), rgba(168, 85, 247, 0.18));
            border: 1px solid rgba(59, 130, 246, 0.28); color: #93c5fd; font-size: 1rem;
        }
        .cr-cat-picker-head h6 {
            margin: 0; font-size: 0.98rem; font-weight: 650; letter-spacing: -0.01em;
            line-height: 1.25; color: var(--text-main);
        }
        .cr-cat-picker-head__hint { font-size: 0.72rem; color: var(--text-muted); margin-top: 0.15rem; }
        .cr-cat-picker-body {
            padding: 0.85rem 1.05rem 1.05rem; overflow-y: auto; overscroll-behavior: contain; min-height: 0;
        }
        .cr-cat-picker-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.85rem 1rem;
        }
        .cr-cat-picker-col__title {
            font-size: 0.65rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase;
            color: var(--text-muted); padding-bottom: 0.45rem;
            border-bottom: 1px solid rgba(148, 163, 184, 0.18); margin-bottom: 0.45rem;
        }
        .cr-cat-picker-col__leaves { display: flex; flex-direction: column; gap: 0.28rem; }
        .cr-cat-picker-leaf {
            display: block; width: 100%; text-align: left;
            padding: 0.45rem 0.55rem; border-radius: 8px;
            border: 1px solid rgba(148, 163, 184, 0.16);
            background: rgba(255, 255, 255, 0.03); color: var(--text-main);
            font-size: 0.84rem; font-weight: 550; line-height: 1.25;
            cursor: pointer; transition: border-color 0.15s ease, background 0.15s ease;
        }
        .cr-cat-picker-leaf:hover {
            border-color: rgba(96, 165, 250, 0.45); background: rgba(59, 130, 246, 0.1);
        }
        .cr-cat-picker-leaf--on {
            border-color: rgba(59, 130, 246, 0.55); background: rgba(59, 130, 246, 0.16);
            box-shadow: 0 0 0 1px rgba(59, 130, 246, 0.2) inset;
        }
        @media (max-width: 767.98px) {
            .cr-cat-picker-backdrop { align-items: flex-end; padding: 0; }
            .cr-cat-picker-panel {
                width: 100%; max-width: 100%; max-height: min(88vh, 720px);
                border-radius: 16px 16px 0 0;
            }
            .cr-cat-picker-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 420px) {
            .cr-cat-picker-grid { grid-template-columns: 1fr; }
        }

        .cr-concern-panel { width: min(560px, calc(100vw - 1.7rem)); }
        .cr-concern-types { display: flex; flex-wrap: wrap; gap: 0.4rem; }
        .cr-concern-type {
            border: 1px solid rgba(148, 163, 184, 0.22);
            background: rgba(255, 255, 255, 0.03);
            color: var(--text-muted);
            border-radius: 999px;
            padding: 0.28rem 0.7rem;
            font-size: 0.75rem;
            font-weight: 650;
            cursor: pointer;
        }
        .cr-concern-type:hover { color: var(--text-main); border-color: rgba(96, 165, 250, 0.45); }
        .cr-concern-type--on {
            color: var(--text-main);
            border-color: rgba(59, 130, 246, 0.55);
            background: rgba(59, 130, 246, 0.16);
        }
        .cr-concern-list { display: flex; flex-direction: column; gap: 0.28rem; max-height: 18rem; overflow-y: auto; }
        .cr-concern-cell { position: relative; min-width: 8.5rem; max-width: 12rem; }
        .cr-concern-open {
            display: inline-flex; margin-top: 0.2rem; margin-left: 0.35rem;
            font-size: 0.75rem; color: var(--text-muted);
        }
        .cr-concern-open:hover { color: var(--text-main); }

        .cr-invoice { display: flex; align-items: center; gap: 0.35rem; min-width: 0; max-width: 11rem; }
        .cr-invoice__link, .cr-invoice__add {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            min-width: 0;
            color: var(--text-muted);
            font-size: 0.78rem;
            text-decoration: none;
            cursor: pointer;
        }
        .cr-invoice__link:hover, .cr-invoice__add:hover { color: var(--text-main); }
        .cr-invoice__name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cr-invoice__remove {
            flex: 0 0 auto;
            border: 0;
            background: transparent;
            color: var(--text-muted);
            padding: 0 0.15rem;
            line-height: 1;
            font-size: 0.7rem;
        }
        .cr-invoice__remove:hover { color: #f87171; }
        .cr-card .cr-invoice { max-width: none; }

        /* Karty mobilne */
        .dt-card.cr-card--irrelevant { opacity: 0.65; }
        .cr-card .cr-inline.form-control, .cr-card .cr-inline.form-select { border-color: var(--glass-border) !important; }
    </style>

    @include('livewire.partials.cost-category-picker')
    @include('livewire.partials.cost-concernable-picker')
    @include('livewire.partials.cost-registry-bank-picker')
</div>
