<div
    class="cr-root"
    x-data="{
        savedId: null, savedTimer: null, openBatches: {}, filtersOpen: false,
        async copyCode(element) {
            try {
                await navigator.clipboard.writeText(element.textContent);
                return true;
            } catch {
                window.getSelection().selectAllChildren(element);
                return false;
            }
        }
    }"
    x-on:cost-registry-saved.window="
        savedId = $event.detail.id;
        clearTimeout(savedTimer);
        savedTimer = setTimeout(() => savedId = null, 1400);
    "
>
    <div class="cr-summary">
        <span class="cr-summary__label">{{ $hasFilters ? 'Suma po filtrach' : 'Suma kosztów' }}</span>
        @forelse($summary['totals'] as $currency => $total)
            <span class="cr-summary__total font-mono">{{ number_format($total, 2, ',', ' ') }} <small>{{ $currency }}</small></span>
        @empty
            <span class="text-muted">—</span>
        @endforelse
    </div>

    @if($canUpdate && ($selectedCount > 0 || $errors->has('batch')))
        @php
            $selectedCountLabel = match (true) {
                $selectedCount === 1 => '1 pozycja',
                $selectedCount % 10 >= 2 && $selectedCount % 10 <= 4 && ($selectedCount % 100 < 12 || $selectedCount % 100 > 14) => $selectedCount.' pozycje',
                default => $selectedCount.' pozycji',
            };
        @endphp
        <div class="cr-zx-bar" wire:key="cr-transfer-selection">
            <span class="cr-zx-bar__mark" aria-hidden="true"><i class="bi bi-wallet2"></i></span>
            <div class="cr-zx-bar__copy" aria-live="polite">
                <span class="cr-zx-bar__title">{{ $selectedCountLabel }}</span>
                <span class="cr-zx-bar__meta">
                    @forelse($selectedTotals as $currency => $total)
                        <span class="font-mono">{{ number_format($total, 2, ',', ' ') }} {{ $currency }}</span>
                    @empty
                        <span class="text-muted">Zaznacz koszty, które mają iść razem</span>
                    @endforelse
                    @if($selectedCount === 1)
                        <span class="cr-zx-bar__hint">Zaznacz jeszcze jedną pozycję.</span>
                    @elseif(count($selectedTotals) > 1)
                        <span class="cr-zx-bar__hint">Wybierz koszty w jednej walucie.</span>
                    @else
                        <span>Utworzysz kod ZX. Przelew zlecisz w banku.</span>
                    @endif
                </span>
            </div>
            <div class="cr-zx-bar__actions">
                <button
                    type="button"
                    class="btn btn-sm btn-primary cr-zx-bar__pay"
                    wire:click="mergeSelectedIntoTransfer"
                    wire:loading.attr="disabled"
                    wire:target="mergeSelectedIntoTransfer"
                    @disabled($selectedCount < 2 || count($selectedTotals) !== 1)
                >
                    Zapłać jednym przelewem
                </button>
                <button
                    type="button"
                    class="cr-zx-bar__clear"
                    wire:click="clearSelectedIds"
                    aria-label="Wyczyść zaznaczenie"
                    data-tip="Wyczyść zaznaczenie"
                >
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            @error('batch')
                <span class="cr-zx-bar__error" role="alert">{{ $message }}</span>
            @enderror
        </div>
    @endif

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
                        data-tip="Pobierz pozycje z bieżącymi filtrami jako CSV"
                    >
                        Eksport CSV
                    </x-ui.button>
                </x-slot:actions>

                <div class="cr-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <x-ui.input type="search" name="search" id="cr-search" wire:model.live.debounce.300ms="search"
                        class="form-control-sm" placeholder="Nazwa, komentarz lub kwota" autocomplete="off" aria-label="Szukaj" />
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary cr-filter-toggle"
                    @click="filtersOpen = !filtersOpen" :aria-expanded="filtersOpen" aria-controls="cr-filters">
                    <i class="bi bi-sliders me-1" aria-hidden="true"></i>Filtry
                    <i class="bi bi-chevron-down ms-1" aria-hidden="true"></i>
                </button>
            </x-data-table-filters>

            <div id="cr-filters" class="cr-filters" x-cloak x-show="filtersOpen" @keydown.escape="filtersOpen = false">
                <x-ui.input type="select" name="categoryGroupFilter" wire:model.live="categoryGroupFilter" class="form-select-sm" aria-label="Grupa">
                    <option value="">Grupa</option>
                    @foreach($categoryGroupOptions as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </x-ui.input>

                <x-ui.input type="select" name="categoryFilter" wire:model.live="categoryFilter" class="form-select-sm" aria-label="Kategoria">
                    <option value="">Kategoria</option>
                    @foreach($categoryLeafOptions as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </x-ui.input>

                <x-ui.input type="select" name="yearFilter" wire:model.live="yearFilter" class="form-select-sm" aria-label="Rok">
                    <option value="">Rok</option>
                    @foreach($years as $year)
                        <option value="{{ $year }}">{{ $year }}</option>
                    @endforeach
                </x-ui.input>

                <x-ui.input type="select" name="monthFilter" wire:model.live="monthFilter" class="form-select-sm" aria-label="Miesiąc">
                    <option value="">Miesiąc</option>
                    @foreach($monthOptions as $num => $label)
                        <option value="{{ $num }}">{{ $label }}</option>
                    @endforeach
                </x-ui.input>

                <x-ui.input type="select" name="currencyFilter" wire:model.live="currencyFilter" class="form-select-sm" aria-label="Waluta">
                    <option value="">Waluta</option>
                    @foreach(['PLN', 'EUR', 'USD', 'GBP', 'CZK', 'NOK', 'SEK', 'DKK', 'CHF'] as $cur)
                        <option value="{{ $cur }}">{{ $cur }}</option>
                    @endforeach
                </x-ui.input>

                <x-ui.input type="select" name="statementFilter" wire:model.live="statementFilter" class="form-select-sm" aria-label="Wyciąg do mapowania">
                    <option value="">Wyciąg do mapowania</option>
                    @foreach($statements as $statement)
                        <option value="{{ $statement->id }}">{{ $statementLabels[$statement->id] ?? $statement->mappingLabel() }}</option>
                    @endforeach
                </x-ui.input>
                <div class="cr-card-sort">
                    <span class="small text-muted">Sortuj:</span>
                    @foreach(['name' => 'Nazwa', 'category' => 'Kategoria', 'period' => 'Okres'] as $field => $label)
                        <button type="button" class="rp-sort-btn" wire:click="sortBy('{{ $field }}')">
                            {{ $label }}
                            @if($sortField === $field)
                                <i class="bi bi-chevron-{{ $sortDirection === 'asc' ? 'up' : 'down' }}"></i>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>
            @if($canUpdate && $showDraft)
                @include('livewire.partials.cost-entry-draft-row')
            @endif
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
                <th class="cr-select-head"><span class="visually-hidden">Zaznacz</span></th>
                <th class="text-end cr-lp-head">LP</th>
                <th class="cr-zz-head" data-tip="Kod do tytułu przelewu bankowego">Kod</th>
                <x-livewire.sortable-header field="name" :sortField="$sortField" :sortDirection="$sortDirection">Nazwa</x-livewire.sortable-header>
                <x-livewire.sortable-header field="category" class="cr-category-head" :sortField="$sortField" :sortDirection="$sortDirection">Kategoria</x-livewire.sortable-header>
                <th class="text-start">Tagi</th>
                <th class="text-end cr-amount-head">Kwota / data</th>
                <th class="cr-ksef-head">KSeF</th>
                <th class="cr-bank-head">Bank</th>
            </tr>
        </x-slot:head>

        <x-slot:body>
            @php $shownBatches = []; @endphp
            @foreach($entries as $entry)
                @if($entry->payment_batch_id && $entry->paymentBatch)
                    @if(isset($shownBatches[$entry->payment_batch_id]))
                        @continue
                    @endif
                    @php $shownBatches[$entry->payment_batch_id] = true; @endphp
                    @include('livewire.partials.cost-payment-batch-row', [
                        'batch' => $entry->paymentBatch,
                        'canUpdate' => $canUpdate,
                        'lp' => ($entries->firstItem() ?? 1) + $loop->index,
                    ])
                @else
                    @include('livewire.partials.cost-entry-row', [
                        'entry' => $entry,
                        'canUpdate' => $canUpdate,
                        'lp' => ($entries->firstItem() ?? 1) + $loop->index,
                    ])
                @endif
            @endforeach
        </x-slot:body>

        <x-slot:cards>
            @php $shownBatchCards = []; @endphp
            @foreach($entries as $entry)
                @if($entry->payment_batch_id && $entry->paymentBatch)
                    @if(isset($shownBatchCards[$entry->payment_batch_id]))
                        @continue
                    @endif
                    @php $shownBatchCards[$entry->payment_batch_id] = true; @endphp
                    @include('livewire.partials.cost-payment-batch-card', [
                        'batch' => $entry->paymentBatch,
                        'canUpdate' => $canUpdate,
                        'lp' => ($entries->firstItem() ?? 1) + $loop->index,
                    ])
                @else
                    @include('livewire.partials.cost-entry-row-card', [
                        'entry' => $entry,
                        'canUpdate' => $canUpdate,
                        'lp' => ($entries->firstItem() ?? 1) + $loop->index,
                    ])
                @endif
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

    {{-- Vite bywa wyłączony — style krytyczne dla czytelności lokalnie. --}}
    <style>
        .cr-root { container: registry / inline-size; min-width: 0; }
        .cr-root [x-cloak] { display: none !important; }
        .cr-summary {
            display: flex; align-items: baseline; flex-wrap: wrap; gap: .35rem 1rem;
            padding: .25rem .25rem 1rem;
        }
        .cr-summary__label, .cr-summary__total small {
            color: var(--text-muted); font-size: .72rem; font-weight: 600;
            letter-spacing: .055em; text-transform: uppercase;
        }
        .cr-summary__total { font-size: 1.2rem; font-weight: 650; white-space: nowrap; }
        .cr-summary__total + .cr-summary__total { padding-left: 1rem; border-left: 1px solid var(--glass-border); }
        .cr-root .dt-filters-card, .cr-root .dt-table-card { padding: .75rem !important; min-width: 0; }
        .cr-root .dt-filters-card__body { padding: 0 !important; }
        .cr-root .dt-toolbar { flex-wrap: wrap; }
        .cr-root .dt-toolbar__fields { flex: 1 1 21rem; flex-wrap: nowrap; overflow: visible; }
        .cr-root .dt-toolbar__meta { flex-wrap: wrap; max-width: 100%; }
        .cr-root .dt-toolbar__count { order: -1; margin-right: .5rem; }
        .cr-search { position: relative; min-width: 0; flex: 1; }
        .cr-search i { position: absolute; left: .8rem; top: 50%; transform: translateY(-50%); color: var(--text-muted); pointer-events: none; }
        .cr-root .cr-search input.form-control {
            width: 100%; min-width: 0; max-width: none; padding-left: 2.25rem !important;
        }
        .cr-root .btn-sm { padding: .5rem .85rem !important; font-size: .82rem !important; }
        .cr-filter-toggle { white-space: nowrap; }
        .cr-filter-toggle[aria-expanded="true"] .bi-chevron-down::before { transform: rotate(180deg); }
        .cr-filters, .cr-draft {
            display: grid; gap: .65rem; margin-top: .75rem; padding-top: .75rem;
            border-top: 1px solid var(--glass-border);
        }
        .cr-filters { grid-template-columns: 1.4fr 2fr 6rem 8rem 7rem 2fr; }
        .cr-card-sort { display: none; grid-column: 1 / -1; flex-wrap: wrap; gap: .65rem; align-items: center; }
        .cr-draft { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .cr-draft__amount { display: grid; gap: .35rem; grid-template-columns: minmax(0, 1fr) 5.5rem; }
        .cr-draft__actions { display: flex; flex-wrap: wrap; align-items: center; align-self: end; gap: .45rem; }
        .cr-draft__actions, .cr-draft__comment { grid-column: span 2; }
        .cr-draft .form-label { display: block; font-size: .77rem; margin-bottom: .3rem; }
        .cr-root :is(.dt-toolbar, .cr-filters, .cr-draft) :is(.form-control, .form-select) {
            min-width: 0; height: 2.5rem; text-overflow: ellipsis;
            padding-block: .4rem !important; font-size: .83rem !important;
        }
        .cr-root :is(.cr-filters, .cr-draft) .form-select { padding-inline: .65rem 1.9rem !important; }
        .cr-root .cr-draft .form-control { padding-inline: .65rem !important; }
        .cr-root :is(.form-control, .form-select):focus {
            box-shadow: none !important; border-color: #c4b5fd !important;
        }
        .cr-root :is(button, a, .cr-select input):focus-visible {
            outline: 2px solid #c4b5fd; outline-offset: 2px;
        }
        .cr-lp-head, .cr-lp {
            width: 2rem; color: var(--text-muted); font-variant-numeric: tabular-nums;
            font-size: .78rem; white-space: nowrap;
        }
        .cr-table td.cr-lp { color: var(--text-muted) !important; }
        .cr-zz-head { width: 6.25rem; }
        .cr-category-head { width: 15%; }
        .cr-amount-head { width: 9rem; }
        .cr-ksef-head { width: 10%; }
        .cr-bank-head { width: 17%; }
        .cr-select-head { width: 2.4rem; }
        .cr-root .cr-select { justify-content: center; flex-shrink: 0; }
        .cr-root .cr-select input[type="checkbox"] { border-color: rgba(148,163,184,.48); box-shadow: none; }
        .cr-root .cr-select input[type="checkbox"]:checked { border-color: transparent; box-shadow: none; }
        .cr-table tbody tr:has(.cr-select input:checked), .cr-root .cr-card:has(.cr-select input:checked) {
            background: rgba(168,85,247,.11) !important; box-shadow: inset 3px 0 #c4b5fd;
        }
        .cr-zx-bar {
            position: sticky; top: .5rem; z-index: 45;
            display: flex; align-items: center; flex-wrap: wrap; gap: .65rem 1rem;
            margin: 0 0 .75rem;
            padding: .7rem .95rem .7rem .85rem;
            border: 1px solid rgba(168, 85, 247, .32);
            border-radius: 16px;
            background:
                linear-gradient(90deg, rgba(59, 130, 246, .10), rgba(168, 85, 247, .08) 42%, transparent), var(--bg-input);
            color: var(--text-main);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, .04);
        }
        .cr-zx-bar__mark {
            width: 2.15rem; height: 2.15rem; border-radius: 11px; flex-shrink: 0;
            display: inline-flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: #fff; font-size: 1rem;
        }
        .cr-zx-bar__copy { display: flex; flex-direction: column; gap: .12rem; min-width: 0; flex: 1 1 10rem; }
        .cr-zx-bar__title { font-size: .92rem; font-weight: 650; letter-spacing: -.01em; }
        .cr-zx-bar__meta {
            display: flex; flex-wrap: wrap; align-items: baseline; gap: .15rem .55rem;
            font-size: .78rem; color: var(--text-muted);
        }
        .cr-zx-bar__meta .font-mono { color: var(--text-main); font-weight: 650; }
        .cr-zx-bar__hint { color: #fcd34d; font-size: .72rem; font-weight: 600; }
        .cr-zx-bar__actions { display: flex; align-items: center; gap: .4rem; margin-left: auto; }
        .cr-zx-bar__pay { min-width: 0; }
        .cr-zx-bar__pay:disabled { opacity: .45; }
        .cr-zx-bar__clear {
            width: 2rem; height: 2rem; border-radius: 8px;
            border: 1px solid transparent; background: transparent;
            color: var(--text-muted); display: inline-flex; align-items: center; justify-content: center;
        }
        .cr-zx-bar__clear:hover { color: var(--text-main); background: rgba(255, 255, 255, .06); }
        .cr-zx-bar__error { flex: 1 1 100%; color: #f87171; font-size: .78rem; }
        .cr-zz {
            display: inline-flex; align-items: center; gap: .35rem; padding: .28rem .35rem; border-radius: 6px;
            border: 1px solid var(--glass-border); background: rgba(255,255,255,.035);
            color: var(--text-main); font-size: .75rem; font-weight: 600; user-select: all;
        }
        .cr-zz i { color: var(--text-muted); font-size: .7rem; }
        .cr-root :is(.cr-zz, .cr-link) > span,
        .cr-root :is(.cr-pay, .cr-source-link, .cr-batch-dissolve, .cr-bank-link__unlink) > i {
            color: inherit;
        }
        .cr-root .cr-zz .bi-check-lg { color: #86efac; }
        button.cr-zz:hover { border-color: var(--text-muted); }
        code.cr-zz { color: var(--text-muted); background: none; border-color: transparent; }
        .cr-zz--zx {
            border-style: solid;
            border-color: rgba(168, 85, 247, .5);
            background: linear-gradient(135deg, rgba(59, 130, 246, .22), rgba(168, 85, 247, .2));
            color: #f3e8ff;
            letter-spacing: .04em;
        }
        .cr-table tbody tr.cr-row--batch-head { background: rgba(168,85,247,.09) !important; }
        .cr-row--batch-head td:first-child { box-shadow: inset 3px 0 #c4b5fd; }
        .cr-row--batch-child td:first-child { box-shadow: inset 3px 0 rgba(168,85,247,.3); }
        .cr-batch-toggle {
            display: inline-flex; align-items: center; gap: .45rem;
            border: 0; background: transparent; color: var(--text-main);
            min-height: 2.25rem; max-width: 100%; padding: 0; font-weight: 650; font-size: .9rem; cursor: pointer;
            white-space: nowrap;
        }
        .cr-batch-toggle i { color: #c4b5fd; }
        .cr-batch-toggle[aria-expanded="false"] i { transform: rotate(-90deg); }
        .cr-batch-preview { color: var(--text-muted); font-size: .8rem; font-weight: 400; overflow: hidden; text-overflow: ellipsis; }
        .cr-batch-toggle__count {
            font-size: .68rem; font-weight: 650; color: #c4b5fd;
            padding: .08rem .4rem; border-radius: 999px;
            background: rgba(168, 85, 247, .16); border: 1px solid rgba(168, 85, 247, .28);
        }
        .cr-batch-dissolve {
            border: 0; background: transparent; color: var(--text-muted);
            font-size: .72rem; font-weight: 650; letter-spacing: .02em;
            padding: .2rem .35rem; border-radius: 6px; white-space: nowrap;
        }
        .cr-batch-dissolve:hover { color: #fca5a5; background: rgba(248, 113, 113, .08); }
        .cr-batch-mobile { display: flex; flex-direction: column; gap: .55rem; grid-column: 1 / -1; }
        .cr-batch-mobile__head {
            display: grid; grid-template-columns: 1fr auto; align-items: center; justify-items: start; gap: .4rem;
            padding: .7rem .85rem;
            border: 1px solid rgba(168, 85, 247, .32);
            border-radius: 14px;
            background: linear-gradient(90deg, rgba(59, 130, 246, .14), rgba(168, 85, 247, .1));
        }
        .cr-batch-mobile .cr-batch-dissolve { justify-self: end; }
        .cr-card--batch-child {
            margin-left: .55rem;
            border-color: rgba(168, 85, 247, .22) !important;
            box-shadow: inset 3px 0 0 rgba(168, 85, 247, .4);
        }
        .cr-bank-status { display: flex; flex-direction: column; align-items: flex-start; gap: .2rem; min-width: 0; max-width: 100%; }
        .cr-pay {
            display: inline-flex; align-items: center; gap: .28rem;
            font-size: .72rem; font-weight: 650; letter-spacing: .01em;
        }
        .cr-pay--yes { color: #86efac; }
        .cr-pay--no { color: #fcd34d; }
        .cr-bank-link { display: flex; align-items: center; gap: 0.2rem; min-width: 0; }
        .cr-bank-link .cr-link { min-width: 0; }
        .cr-bank-link__unlink {
            flex: 0 0 auto; border: 0; background: transparent; color: var(--text-muted);
            padding: .3rem; line-height: 1; font-size: .72rem;
        }
        .cr-bank-link__unlink:hover { color: #f87171; }
        .cr-map-btn {
            display: inline-flex; align-items: center; gap: 0.2rem;
            border: 1px solid var(--glass-border);
            background: transparent; color: var(--text-muted);
            font-size: 0.72rem; padding: 0.2rem 0.45rem; border-radius: 6px;
            width: fit-content;
        }
        .cr-map-btn:hover { color: var(--text-main); border-color: rgba(96, 165, 250, 0.55); }
        .cr-ksef { display: flex; flex-direction: column; align-items: flex-start; gap: .28rem; min-width: 0; }

        /* Tabela */
        .cr-root .cr-table { table-layout: fixed; border-spacing: 0 .25rem; }
        .cr-table td, .cr-table th { padding: .45rem .5rem !important; vertical-align: middle; }
        .cr-table thead th, .cr-table thead th button {
            color: var(--text-muted) !important; text-transform: uppercase; font-size: .69rem;
            letter-spacing: .045em; white-space: nowrap;
        }
        .cr-table thead th button:hover { color: var(--text-main) !important; }
        .cr-table thead th.text-end { text-align: end !important; }
        .cr-table tbody tr.cr-row--saved { background: rgba(34,197,94,.1) !important; }
        .cr-amount { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .cr-table .cr-amount { font-size: .87rem; }
        .cr-table .cr-amount.small { font-size: .69rem; }
        .cr-context { font-size: .81rem; color: var(--text-muted); overflow-wrap: anywhere; }
        .cr-date { white-space: nowrap; font-size: .72rem; color: var(--text-muted); margin-top: .2rem; }

        /* Pola inline: wyglądają jak tekst, ramka pojawia się na hover/focus */
        .cr-entry-fields > div { flex-wrap: wrap; }
        .cr-entry-fields .cr-inline.form-control {
            min-width: 0; min-height: 1.65rem; flex: 1; text-overflow: ellipsis;
            padding: .12rem .35rem !important;
            background: transparent !important;
            border-color: transparent !important;
            border-radius: 6px !important;
            box-shadow: none !important;
            transition: border-color 0.15s ease, background 0.15s ease;
        }
        .cr-entry-fields .cr-inline.form-control:enabled:hover { border-color: var(--glass-border) !important; }
        .cr-entry-fields .cr-inline.form-control:enabled:focus {
            background: var(--bg-input) !important;
            border-color: #c4b5fd !important;
        }
        .cr-entry-fields .cr-inline.is-invalid { border-color: #ef4444 !important; }
        .cr-inline:disabled { opacity: 1; cursor: default; }
        .cr-inline--name { font-weight: 600; }
        .cr-entry-fields .cr-inline--comment { font-size: .77rem !important; }
        .cr-entry-fields .cr-inline--comment:not(:focus) { color: var(--text-muted) !important; }
        .cr-inline-error { display: block; color: #f87171; font-size: 0.7rem; margin-top: 0.15rem; }

        .cr-source-link { padding: .25rem; font-size: .76rem; }
        .cr-links { display: flex; flex-direction: column; gap: .2rem; max-width: 100%; }
        .cr-link {
            display: inline-flex; align-items: center; gap: .3rem;
            font-size: .8rem; line-height: 1.35; max-width: 100%; overflow-wrap: anywhere;
        }
        .cr-link__text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cr-concern-cell .cr-link__text {
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; white-space: normal;
        }
        .cr-link i { flex: 0 0 auto; color: var(--text-muted); font-size: .72rem; }
        .cr-category { display: grid; gap: .2rem; min-width: 0; }
        .cr-cat-trigger {
            display: flex; flex-direction: column; justify-content: center; gap: .12rem;
            width: 100%; min-width: 0; text-align: left;
            padding: .2rem .65rem; border-radius: 12px; min-height: 2.5rem;
            border: 1px solid var(--glass-border); background: var(--bg-input); color: var(--text-main);
            cursor: pointer; transition: border-color 0.15s ease, background 0.15s ease;
        }
        .cr-cat-trigger:hover, .cr-cat-trigger:focus-visible {
            border-color: rgba(96, 165, 250, 0.45); background: rgba(255, 255, 255, 0.04); outline: none;
        }
        .cr-cat-trigger__group {
            font-size: .79rem; font-weight: 600;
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
        .concern-tags { display: flex; flex-wrap: wrap; gap: .22rem; align-items: center; max-width: 100%; }
        .concern-tag {
            display: inline-flex; align-items: center; gap: .12rem;
            max-width: 100%; padding: .08rem .38rem; border-radius: 999px;
            font-size: .72rem; line-height: 1.2; color: #fde68a;
            background: rgba(245, 158, 11, .14); border: 1px solid rgba(245, 158, 11, .28);
        }
        .concern-tag__link { color: inherit; text-decoration: none; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 11rem; }
        .concern-tag__x {
            border: 0; background: transparent; color: #fcd34d; padding: 0; line-height: 1;
            font-size: .82rem; cursor: pointer;
        }
        .concern-tag--add {
            cursor: pointer; color: #fbbf24; background: transparent; border-style: dashed;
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
        /* Szerokość rejestru uwzględnia też miejsce zajęte przez nawigację. */
        .cr-root .cr-card { padding: .9rem !important; min-width: 0; }
        .cr-card .dt-card__row { grid-template-columns: 5.25rem minmax(0, 1fr); gap: .6rem; }
        .cr-card .dt-card__value { overflow-wrap: anywhere; }
        .cr-card .cr-entry-fields { margin-bottom: .4rem; }
        .cr-card .cr-entry-fields .cr-inline:enabled { border-color: var(--glass-border) !important; min-height: 2.1rem; }
        .cr-card .cr-entry-fields .cr-inline--comment { margin-top: .3rem; }
        .cr-card .cr-bank-link__unlink { padding: .55rem; }
        .cr-card .cr-link__text { white-space: normal; }
        @container registry (max-width: 64rem) {
            .cr-root .dt-shell > .dt-table-card.d-md-block { display: none !important; }
            .cr-root .dt-shell > .d-md-none { display: block !important; }
            .cr-root .dt-cards { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .cr-card-sort { display: flex; }
            .cr-filters { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .cr-draft { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @container registry (max-width: 44rem) {
            .cr-root .dt-cards { grid-template-columns: minmax(0, 1fr); }
            .cr-root .dt-toolbar__fields, .cr-root .dt-toolbar__meta { width: 100%; flex-basis: 100%; }
            .cr-root .dt-toolbar__meta { justify-content: flex-start; margin-left: 0; }
            .cr-root .dt-toolbar__count { order: 1; margin: 0 0 0 auto; }
            .cr-root .dt-toolbar .btn-sm { padding-inline: .6rem !important; }
            .cr-summary__label { flex-basis: 100%; }
            .cr-summary__total { font-size: 1rem; }
            .cr-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .cr-zx-bar { gap: .3rem; padding: .6rem; }
            .cr-zx-bar__mark { display: none; }
            .cr-zx-bar__actions { width: 100%; }
            .cr-zx-bar__pay { flex: 1; white-space: normal; }
        }
        @container registry (max-width: 32rem) {
            .cr-draft { grid-template-columns: minmax(0, 1fr); }
            .cr-draft__actions, .cr-draft__comment { grid-column: auto; }
            .cr-filters select[name="statementFilter"] { grid-column: 1 / -1; }
            .cr-filters select[name="currencyFilter"] { grid-column: 1 / -1; }
            .cr-batch-mobile__head { grid-template-columns: auto minmax(0, 1fr); }
            .cr-batch-mobile__head .cr-amount { font-size: .8rem; }
        }
        .ksef-pick-dialog .cr-cat-picker-body { padding: 1.15rem 1.25rem 1.2rem; }
        .ksef-pick { display: flex; flex-direction: column; gap: 1rem; margin-bottom: 1rem; }
        .ksef-pick__amount { display: flex; flex-direction: column; gap: 0.35rem; }
        .ksef-pick__label {
            margin: 0 0 0.35rem;
            font-size: 0.68rem; font-weight: 700; letter-spacing: 0.06em;
            text-transform: uppercase; color: var(--text-muted);
        }
        .ksef-pick__slider { position: relative; height: 2rem; margin: 0.35rem 0.35rem 0; }
        .ksef-pick__track {
            position: absolute; left: 0; right: 0; top: 0.85rem; height: 4px; border-radius: 999px;
        }
        .ksef-pick__slider input[type="range"] {
            position: absolute; left: 0; top: 0.2rem; width: 100%; height: 1.6rem; margin: 0;
            background: none; pointer-events: none; -webkit-appearance: none; appearance: none;
        }
        .ksef-pick__slider input[type="range"]::-webkit-slider-runnable-track { background: transparent; height: 4px; }
        .ksef-pick__slider input[type="range"]::-moz-range-track { background: transparent; height: 4px; border: 0; }
        .ksef-pick__slider input[type="range"]::-webkit-slider-thumb {
            -webkit-appearance: none; pointer-events: auto; cursor: pointer;
            width: 18px; height: 18px; margin-top: -7px; border-radius: 50%;
            background: #e2e8f0; border: 2px solid #3b82f6;
        }
        .ksef-pick__slider input[type="range"]::-moz-range-thumb {
            pointer-events: auto; cursor: pointer;
            width: 18px; height: 18px; border-radius: 50%;
            background: #e2e8f0; border: 2px solid #3b82f6;
        }
        .ksef-pick__slider input[type="range"]:last-of-type::-webkit-slider-thumb { border-color: #a855f7; }
        .ksef-pick__slider input[type="range"]:last-of-type::-moz-range-thumb { border-color: #a855f7; }
        .ksef-pick__scale {
            display: flex; justify-content: space-between;
            margin: 0 0.15rem 0.85rem;
            font-size: 0.72rem; color: var(--text-muted);
            font-variant-numeric: tabular-nums;
        }
        .ksef-pick__fields { display: grid; grid-template-columns: 1fr 1fr; gap: 0.85rem; }
        .ksef-pick__fields label { display: flex; flex-direction: column; gap: 0.4rem; min-width: 0; margin: 0; }
        .ksef-pick__fields label span {
            font-size: 0.68rem; font-weight: 700; letter-spacing: 0.05em;
            text-transform: uppercase; color: var(--text-muted);
        }
        .ksef-pick__fields input,
        .ksef-pick__tools input {
            width: 100%; min-width: 0; height: 2.5rem;
            border: 1px solid rgba(255,255,255,0.14); border-radius: 10px;
            background: rgba(15, 23, 42, 0.72); color: var(--text-main);
            padding: 0.4rem 0.75rem !important; font-size: 0.84rem;
        }
        .ksef-pick__tools { display: flex; align-items: center; gap: 0.75rem; }
        .ksef-pick__free {
            flex: none; height: 2.5rem; margin: 0; padding: 0 1rem;
            border-radius: 10px; border: 1px solid rgba(255,255,255,0.16);
            background: rgba(255,255,255,0.04); color: var(--text-main);
            font-size: 0.82rem; font-weight: 650; line-height: 1; cursor: pointer;
        }
        .ksef-pick__free:hover { border-color: rgba(255,255,255,0.28); }
        .ksef-pick__free.is-on {
            color: #f5f3ff; border-color: rgba(168, 85, 247, 0.55);
            background: rgba(168, 85, 247, 0.2);
        }
        .ksef-pick__tools input { flex: 1; }
        .ksef-pick__tools input::placeholder { color: var(--text-muted); }
        .ksef-pick-dialog .bank-cost-list {
            display: flex; flex-direction: column; gap: 0.45rem;
            max-height: 16rem; overflow: auto; margin-top: 0.15rem; padding-right: 0.15rem;
        }
        .ksef-pick-dialog .bank-cost-row { width: 100%; text-align: left; padding: 0.7rem 0.8rem; }
        .ksef-pick-dialog .bank-cost-row__main { display: flex; align-items: baseline; justify-content: space-between; gap: 0.75rem; }
        .ksef-pick-dialog .bank-cost-row__name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ksef-pick-dialog .bank-cost-row__amt { flex-shrink: 0; font-size: 0.78rem; }
        .ksef-pick-dialog .bank-cost-row__meta {
            display: flex; gap: 0.5rem; margin-top: 0.25rem;
            font-size: 0.72rem; color: var(--text-muted);
        }
        .ksef-pick-dialog .bank-cost-row__src { color: #c4b5fd; font-weight: 650; letter-spacing: 0.02em; }
        .ksef-pick__empty { margin: 0.35rem 0 0.15rem; font-size: 0.84rem; color: var(--text-muted); }
        .ksef-pick-dialog .cr-cat-picker-body > .d-flex { margin-top: 1rem !important; padding-top: 0.85rem !important; }
    </style>

    @include('livewire.partials.cost-category-picker')
    @include('livewire.partials.cost-concernable-picker')
    @include('livewire.partials.cost-registry-bank-picker')
    @include('livewire.partials.cost-registry-ksef-picker')
</div>
