<div class="rp-filter-panel__inner">
    <div class="rp-filter-panel__header" x-show="filterMode === 'all'">
        <span class="rp-filter-panel__title">Zawężanie listy</span>
        <button type="button" wire:click="clearFilters" @click="closeFilters()" class="rp-filter-panel__clear">
            Wyczyść
        </button>
    </div>
    <div class="rp-filter-panel__header" x-show="filterMode !== 'all'" x-cloak>
        <span class="rp-filter-panel__title" x-text="filterLabels[filterMode] || 'Filtr'"></span>
        <button type="button" class="rp-filter-panel__clear"
                @click="$wire.clearColumnFilter(filterMode)">
            Wyczyść
        </button>
    </div>

    {{-- Kwota, strona i waluta — jeden filtr --}}
    <div class="rp-filter-section" x-show="filterMode === 'all' || filterMode === 'amount' || filterMode === 'currency'" data-bank-col-filter="amount">
        <button type="button" x-show="filterMode === 'all'" @click="openBank = !openBank" class="rp-filter-section__head">
            <span><i class="bi bi-arrow-left-right me-1 opacity-75"></i>Kwota i waluta</span>
            <i class="bi" :class="openBank ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <div
            class="rp-filter-section__body"
            x-show="filterMode === 'amount' || filterMode === 'currency' || (filterMode === 'all' && openBank)"
            wire:key="bank-amt-{{ $sideFilter }}-{{ $currencyFilter }}-{{ $amountMin }}-{{ $amountMax }}"
            x-data="{
                cap: 10000,
                side: @js($sideFilter),
                currency: @js($currencyFilter),
                minText: @js($amountMin),
                maxText: @js($amountMax),
                base: {
                    side: @js($sideFilter),
                    currency: @js($currencyFilter),
                    min: @js($amountMin),
                    max: @js($amountMax),
                },
                lo: 0,
                hi: 10000,
                parse(v) {
                    const s = String(v ?? '').trim().replace(/\s/g, '').replace(',', '.');
                    if (s === '' || Number.isNaN(Number(s))) return null;
                    return Math.max(0, Number(s));
                },
                format(n) {
                    return Number(n).toLocaleString('pl-PL', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },
                fromFields() {
                    const min = this.parse(this.minText);
                    const max = this.parse(this.maxText);
                    this.lo = min === null ? 0 : Math.min(this.cap, min);
                    this.hi = max === null ? this.cap : Math.min(this.cap, Math.max(this.lo, max));
                },
                onLo() {
                    if (this.lo > this.hi) this.lo = this.hi;
                    this.minText = this.lo <= 0 ? '' : this.format(this.lo);
                },
                onHi() {
                    if (this.hi < this.lo) this.hi = this.lo;
                    if (this.hi >= this.cap) {
                        const n = this.parse(this.maxText);
                        if (n === null || n < this.cap) this.maxText = '';
                    } else {
                        this.maxText = this.format(this.hi);
                    }
                },
                onMinInput() {
                    const n = this.parse(this.minText);
                    this.lo = n === null ? 0 : Math.min(this.hi, n);
                },
                onMaxInput() {
                    const n = this.parse(this.maxText);
                    this.hi = n === null ? this.cap : Math.min(this.cap, Math.max(this.lo, n));
                },
                track() {
                    const a = (this.lo / this.cap) * 100;
                    const b = (this.hi / this.cap) * 100;
                    return `linear-gradient(90deg, rgba(255,255,255,.14) ${a}%, #3b82f6 ${a}%, #60a5fa ${b}%, rgba(255,255,255,.14) ${b}%)`;
                },
                apply() {
                    const min = this.parse(this.minText);
                    const max = this.parse(this.maxText);
                    $wire.applyAmountFilter(
                        this.side,
                        this.currency,
                        min === null || min <= 0 ? '' : this.minText,
                        max === null ? '' : this.maxText,
                    );
                },
                cancel() {
                    this.side = this.base.side;
                    this.currency = this.base.currency;
                    this.minText = this.base.min;
                    this.maxText = this.base.max;
                    this.fromFields();
                },
            }"
            x-init="fromFields()"
        >
            <div class="bank-amt__label">Strona</div>
            <div class="bank-side" role="group" aria-label="Strona">
                <button type="button" class="bank-side__all" :class="side === '' ? 'is-on' : ''" @click="side = ''">Wszystkie</button>
                <div class="bank-side__pair">
                    <button type="button" class="bank-side__debit" :class="side === 'D' ? 'is-on' : ''" @click="side = 'D'">
                        <i class="bi bi-arrow-down" aria-hidden="true"></i> Obciążenie
                    </button>
                    <button type="button" class="bank-side__credit" :class="side === 'C' ? 'is-on' : ''" @click="side = 'C'">
                        <i class="bi bi-arrow-up" aria-hidden="true"></i> Uznanie
                    </button>
                </div>
            </div>

            <div class="bank-amt__label">Zakres kwot</div>
            <div class="bank-amt-slider">
                <div class="bank-amt-slider__track" :style="`background:${track()}`"></div>
                <input type="range" min="0" max="10000" step="1" x-model.number="lo" @input="onLo()" aria-label="Kwota od, suwak">
                <input type="range" min="0" max="10000" step="1" x-model.number="hi" @input="onHi()" aria-label="Kwota do, suwak">
            </div>
            <div class="bank-amt-slider__scale">
                <span>0,00</span>
                <span>10 000+</span>
            </div>

            <div class="bank-amt-fields">
                <label>
                    <span>Od</span>
                    <input type="text" inputmode="decimal" x-model="minText" @change="onMinInput()" placeholder="0,00" aria-label="Kwota od">
                </label>
                <label>
                    <span>Do</span>
                    <input type="text" inputmode="decimal" x-model="maxText" @change="onMaxInput()" placeholder="10 000+" aria-label="Kwota do">
                </label>
                <label>
                    <span>Waluta</span>
                    <select x-model="currency" aria-label="Waluta">
                        <option value="">Wszystkie</option>
                        @foreach($currencies as $currency)
                            <option value="{{ $currency }}">{{ $currency }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <div class="bank-amt__foot">
                <button type="button" class="bank-amt__cancel" @click="cancel(); if (filterMode !== 'all') closeFilters()">Anuluj</button>
                <button type="button" class="bank-amt__apply" @click="apply(); closeFilters()">Zastosuj</button>
            </div>
        </div>
    </div>

    {{-- Nazwa / rachunek --}}
    <div class="rp-filter-section" x-show="filterMode === 'all' || filterMode === 'name'" data-bank-col-filter="name">
        <button type="button" x-show="filterMode === 'all'" @click="openName = !openName" class="rp-filter-section__head">
            <span><i class="bi bi-building me-1 opacity-75"></i>Nazwa / rachunek</span>
            <i class="bi" :class="openName ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <div class="rp-filter-section__body" x-show="filterMode === 'name' || (filterMode === 'all' && openName)">
            <label class="bank-filter-field">
                <span class="rp-filter-hint">Spółka</span>
                <select wire:model.live="companyFilter" class="form-select form-select-sm" aria-label="Spółka">
                    <option value="">Wszystkie</option>
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="bank-filter-field">
                <span class="rp-filter-hint">Rachunek</span>
                <select wire:model.live="accountFilter" class="form-select form-select-sm" aria-label="Rachunek">
                    <option value="">Wszystkie</option>
                    @foreach($accounts as $account)
                        <option value="{{ $account->id }}">{{ $account->filterLabel() }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>

    {{-- Źródło: rodzaj pliku i bank --}}
    <div class="rp-filter-section" x-show="filterMode === 'all' || filterMode === 'source'" data-bank-col-filter="source">
        <button type="button" x-show="filterMode === 'all'" @click="openSource = !openSource" class="rp-filter-section__head">
            <span><i class="bi bi-file-earmark-arrow-down me-1 opacity-75"></i>Źródło</span>
            <i class="bi" :class="openSource ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <div class="rp-filter-section__body" x-show="filterMode === 'source' || (filterMode === 'all' && openSource)">
            <div class="bank-yn" role="group" aria-label="Rodzaj pliku">
                <div class="bank-yn__opts bank-yn__opts--start">
                    <button type="button" class="bank-yn__opt {{ $sourceKindFilter === '' ? 'is-on' : '' }}" wire:click="$set('sourceKindFilter', '')">Wszystkie</button>
                    @foreach($sourceKindOptions as $key => $label)
                        <button type="button" class="bank-yn__opt {{ $sourceKindFilter === $key ? 'is-on' : '' }}" wire:click="$set('sourceKindFilter', @js($key))">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            <label class="bank-filter-field">
                <span class="rp-filter-hint">Bank</span>
                <select wire:model.live="sourceBankFilter" class="form-select form-select-sm" aria-label="Bank źródła">
                    <option value="">Wszystkie</option>
                    @foreach($sourceBankOptions as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>

    {{-- Typ operacji z wyciągu --}}
    <div class="rp-filter-section" x-show="filterMode === 'all' || filterMode === 'type'" data-bank-col-filter="type">
        <button type="button" x-show="filterMode === 'all'" @click="openType = !openType" class="rp-filter-section__head">
            <span><i class="bi bi-signpost-split me-1 opacity-75"></i>Typ operacji</span>
            <i class="bi" :class="openType ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <div class="rp-filter-section__body" x-show="filterMode === 'type' || (filterMode === 'all' && openType)">
            <div class="bank-yn" role="group" aria-label="Typ operacji">
                <div class="bank-yn__opts bank-yn__opts--start">
                    <button type="button" class="bank-yn__opt {{ $typeFilter === '' ? 'is-on' : '' }}" wire:click="$set('typeFilter', '')">Wszystkie</button>
                    @foreach($typeFilterOptions as $key => $label)
                        <button
                            type="button"
                            class="bank-yn__opt {{ $typeFilter === $key ? 'is-on' : '' }}"
                            wire:click="$set('typeFilter', @js($key))"
                            @if($key === 'transfer') data-tip="SEPA, SEPA Instant i przelew" @endif
                        >{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- Kontrahent z wyciągu --}}
    <div class="rp-filter-section" x-show="filterMode === 'all' || filterMode === 'counterparty'" data-bank-col-filter="counterparty">
        <button type="button" x-show="filterMode === 'all'" @click="openParty = !openParty" class="rp-filter-section__head">
            <span><i class="bi bi-person me-1 opacity-75"></i>Kontrahent</span>
            <i class="bi" :class="openParty ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <div class="rp-filter-section__body" x-show="filterMode === 'counterparty' || (filterMode === 'all' && openParty)">
            <label class="bank-yn-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="counterpartyFilter"
                    placeholder="Nazwa, IBAN albo BIC…"
                    aria-label="Szukaj kontrahenta"
                >
            </label>
        </div>
    </div>

    {{-- Nazwa operacji --}}
    <div class="rp-filter-section" x-show="filterMode === 'all' || filterMode === 'title'" data-bank-col-filter="title">
        <button type="button" x-show="filterMode === 'all'" @click="openTitle = !openTitle" class="rp-filter-section__head">
            <span><i class="bi bi-card-text me-1 opacity-75"></i>Nazwa</span>
            <i class="bi" :class="openTitle ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <div class="rp-filter-section__body" x-show="filterMode === 'title' || (filterMode === 'all' && openTitle)">
            <label class="bank-yn-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="titleFilter"
                    placeholder="Tytuł z wyciągu…"
                    aria-label="Szukaj nazwy operacji"
                >
            </label>
        </div>
    </div>

    {{-- Kategoria --}}
    <div class="rp-filter-section" x-show="filterMode === 'all' || filterMode === 'category'" data-bank-col-filter="category">
        <button type="button" x-show="filterMode === 'all'" @click="openClassification = !openClassification" class="rp-filter-section__head">
            <span><i class="bi bi-tags me-1 opacity-75"></i>Kategoria</span>
            <i class="bi" :class="openClassification ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <div class="rp-filter-section__body" x-show="filterMode === 'category' || (filterMode === 'all' && openClassification)">
            <label class="bank-filter-field">
                <span class="rp-filter-hint">Grupa</span>
                <select wire:model.live="categoryGroupFilter" class="form-select form-select-sm" aria-label="Grupa">
                    <option value="">Wszystkie</option>
                    @foreach($categoryGroupOptions as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="bank-filter-field">
                <span class="rp-filter-hint">Kategoria</span>
                <select wire:model.live="categoryFilter" class="form-select form-select-sm" aria-label="Kategoria">
                    <option value="">Wszystkie</option>
                    @foreach($categoryLeafOptions as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="bank-filter-field">
                <span class="rp-filter-hint">Status klasyfikacji</span>
                <select wire:model.live="classificationFilter" class="form-select form-select-sm" aria-label="Klasyfikacja">
                    <option value="">Wszystkie</option>
                    <option value="missing">Bez kategorii</option>
                    <option value="done">Sklasyfikowane</option>
                </select>
            </label>
        </div>
    </div>

    {{-- Istotność --}}
    <div class="rp-filter-section" x-show="filterMode === 'all' || filterMode === 'irrelevant'" data-bank-col-filter="irrelevant">
        <button type="button" x-show="filterMode === 'all'" @click="openIrrelevant = !openIrrelevant" class="rp-filter-section__head">
            <span><i class="bi bi-toggle-on me-1 opacity-75"></i>Istotność</span>
            <i class="bi" :class="openIrrelevant ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <div class="rp-filter-section__body" x-show="filterMode === 'irrelevant' || (filterMode === 'all' && openIrrelevant)">
            @include('livewire.partials.bank-yn', [
                'model' => 'irrelevantFilter',
                'value' => $irrelevantFilter,
                'label' => 'Istotność',
                'yes' => 'Nieistotne',
                'no' => 'Istotne',
            ])
        </div>
    </div>

    {{-- Faktury: plik / KSeF / uzasadnienie / szukaj --}}
    <div class="rp-filter-section" x-show="filterMode === 'all' || filterMode === 'docs' || filterMode === 'invoice_file' || filterMode === 'ksef' || filterMode === 'notes'" data-bank-col-filter="docs">
        <button type="button" x-show="filterMode === 'all'" @click="openDocs = !openDocs" class="rp-filter-section__head">
            <span><i class="bi bi-file-earmark-text me-1 opacity-75"></i>Faktury / uzasadnienie</span>
            <i class="bi" :class="openDocs ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <div class="rp-filter-section__body" x-show="filterMode === 'docs' || filterMode === 'invoice_file' || filterMode === 'ksef' || filterMode === 'notes' || (filterMode === 'all' && openDocs)">
            <div class="bank-doc-checks" role="group" aria-label="Dokumenty">
                @foreach([
                    ['model' => 'invoiceFileFilter', 'value' => $invoiceFileFilter, 'label' => 'Plik FV'],
                    ['model' => 'ksefFilter', 'value' => $ksefFilter, 'label' => 'KSeF'],
                    ['model' => 'notesFilter', 'value' => $notesFilter, 'label' => 'Uzasadnienie'],
                ] as $docFilter)
                    <div class="bank-doc-check">
                        <span class="bank-doc-check__name">{{ $docFilter['label'] }}</span>
                        <label class="bank-doc-check__opt">
                            <input
                                type="checkbox"
                                @checked($docFilter['value'] === 'yes')
                                wire:click="$set('{{ $docFilter['model'] }}', '{{ $docFilter['value'] === 'yes' ? '' : 'yes' }}')"
                            >
                            <span>Jest</span>
                        </label>
                        <label class="bank-doc-check__opt">
                            <input
                                type="checkbox"
                                @checked($docFilter['value'] === 'no')
                                wire:click="$set('{{ $docFilter['model'] }}', '{{ $docFilter['value'] === 'no' ? '' : 'no' }}')"
                            >
                            <span>Brak</span>
                        </label>
                    </div>
                @endforeach
            </div>
            <label class="bank-yn-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="docsSearch"
                    placeholder="Szukaj w uzasadnieniu…"
                    aria-label="Szukaj w uzasadnieniu"
                >
            </label>
        </div>
    </div>

    {{-- Kontekst: rejestr kosztów --}}
    <div class="rp-filter-section" x-show="filterMode === 'all' || filterMode === 'cost'" data-bank-col-filter="cost">
        <button type="button" x-show="filterMode === 'all'" @click="openCost = !openCost" class="rp-filter-section__head">
            <span><i class="bi bi-link-45deg me-1 opacity-75"></i>Rejestr kosztów</span>
            <i class="bi" :class="openCost ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <div class="rp-filter-section__body" x-show="filterMode === 'cost' || (filterMode === 'all' && openCost)">
            @include('livewire.partials.bank-yn', [
                'model' => 'costLinkFilter',
                'value' => $costLinkFilter,
                'label' => 'Rekord z systemu',
            ])
        </div>
    </div>
</div>
