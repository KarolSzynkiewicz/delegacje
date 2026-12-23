<div
    class="cr-root bank-ops-ux"
    x-data="{
        savedId: null,
        savedTimer: null,
        collapsedSplits: {},
        splitReveal: {},
        toggleSplit(id) {
            const expanding = !!this.collapsedSplits[id];
            this.collapsedSplits[id] = !this.collapsedSplits[id];
            if (!expanding || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            this.splitReveal[id] = true;
            this.$nextTick(() => {
                clearTimeout(this._splitRevealTimers?.[id]);
                this._splitRevealTimers = this._splitRevealTimers || {};
                this._splitRevealTimers[id] = setTimeout(() => { this.splitReveal[id] = false }, 280);
            });
        },
        isSplitCollapsed(id) { return !!this.collapsedSplits[id] },
        isSplitRevealing(id) { return !!this.splitReveal[id] },
        lastKsef: null,
        showKsefProposal(tx = null) {
            const cards = Array.from(document.querySelectorAll('#bank-ops [data-ksef-link]'))
                .filter(card => (!tx || Number(card.dataset.ksefTx) === tx)
                    && card.closest('.bank-ops-table, .cr-card')?.offsetWidth);
            if (!cards.length) return;
            const previous = cards.findIndex(card => card.dataset.ksefLink === this.lastKsef);
            const card = cards[(previous + 1) % cards.length];
            this.lastKsef = card.dataset.ksefLink;
            if (this.isSplitCollapsed(card.dataset.ksefTx)) this.toggleSplit(card.dataset.ksefTx);
            this.$nextTick(() => {
                const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
                const { top, bottom } = card.getBoundingClientRect();
                card.focus({ preventScroll: true });
                if (top < 80 || bottom > innerHeight) {
                    card.scrollIntoView({ block: 'center', behavior: 'instant' });
                }
                if (reduce) return;
                card.classList.add('is-landed');
                const landing = card.getAnimations().find(a => a.animationName === 'ksef-land');
                if (landing) landing.onfinish = landing.oncancel = () => card.classList.remove('is-landed');
                else card.classList.remove('is-landed');
            });
        },
        filterOpen: false,
        filterMode: 'all',
        filterTop: 0,
        filterLeft: 0,
        filterWidth: 420,
        openBank: true,
        openCurrency: false,
        openName: false,
        openTitle: false,
        openParty: false,
        openType: true,
        openSource: false,
        openClassification: false,
        openIrrelevant: false,
        openDocs: false,
        openCost: false,
        filterLabels: {
            amount: 'Kwota i waluta',
            currency: 'Kwota i waluta',
            name: 'Nazwa / rachunek',
            title: 'Nazwa',
            counterparty: 'Kontrahent',
            type: 'Typ operacji',
            source: 'Źródło',
            category: 'Kategoria',
            irrelevant: 'Istotność',
            docs: 'Faktury / uzasadnienie',
            invoice_file: 'Plik FV',
            ksef: 'KSeF',
            notes: 'Uzasadnienie',
            cost: 'Rejestr kosztów',
        },
        closeFilters() {
            this.filterOpen = false;
            this.filterMode = 'all';
        },
        toggleAllFilters(el) {
            if (this.filterOpen && this.filterMode === 'all') {
                this.closeFilters();
                return;
            }
            const r = el.getBoundingClientRect();
            const pw = Math.min(420, window.innerWidth - 24);
            this.filterTop = r.bottom + 4;
            this.filterLeft = Math.max(4, Math.min(r.left, window.innerWidth - pw - 4));
            this.filterWidth = pw;
            this.filterMode = 'all';
            this.filterOpen = true;
        },
        openColumnFilter(detail) {
            const wide = detail.key === 'amount' || detail.key === 'currency';
            const pw = Math.min(wide ? 440 : 360, window.innerWidth - 24);
            this.filterTop = detail.top;
            this.filterLeft = Math.max(4, Math.min(detail.left, window.innerWidth - pw - 4));
            this.filterWidth = pw;
            this.filterMode = detail.key;
            this.filterOpen = true;
        },
        openColFilter(el, key) {
            const r = el.getBoundingClientRect();
            this.openColumnFilter({ key, top: r.bottom + 4, left: r.left });
        },
    }"
    @keydown.escape.window="closeFilters()"
    x-on:coverage-account-filtered.window="$nextTick(() => document.getElementById('bank-ops')?.scrollIntoView({ behavior: 'smooth', block: 'start' }))"
    x-on:bank-tx-saved.window="
        savedId = $event.detail.id;
        clearTimeout(savedTimer);
        savedTimer = setTimeout(() => savedId = null, 1400);
    "
>
    @php
        $companyLabels = $companies->pluck('name', 'id');
        $accountLabels = $accounts->mapWithKeys(fn ($a) => [$a->id => $a->filterLabel()]);
    @endphp

    <div class="bank-month-nav mb-3" data-cl-reveal-items>
        <button type="button" class="bank-month-nav__btn" wire:click="previousMonth" data-tip="Poprzedni miesiąc" aria-label="Poprzedni miesiąc">
            <i class="bi bi-chevron-left"></i>
        </button>
        <div class="bank-month-nav__label">
            <span class="bank-month-nav__hint">Operacje z miesiąca</span>
            <span class="bank-month-nav__value">{{ $periodLabel }}</span>
        </div>
        @if(! $isCurrentPeriod)
            <button type="button" class="btn btn-sm btn-outline-secondary bank-month-nav__today" wire:click="goToCurrentMonth">
                Bieżący
            </button>
        @endif
        <button type="button" class="bank-month-nav__btn" wire:click="nextMonth" data-tip="Następny miesiąc" aria-label="Następny miesiąc">
            <i class="bi bi-chevron-right"></i>
        </button>
        <button
            type="button"
            class="btn btn-sm btn-outline-secondary bank-month-nav__csv"
            wire:click="exportCsv"
            wire:loading.attr="disabled"
            data-tip="Eksport CSV operacji z {{ $periodLabel }} (z aktywnymi filtrami)"
        >
            <span wire:loading.remove wire:target="exportCsv">
                <i class="bi bi-download me-1"></i>CSV {{ $period }}
            </span>
            <span wire:loading wire:target="exportCsv">Eksportuję…</span>
        </button>
        @if($canUpdate && ($proposedOnPage ?? 0) > 0)
            <button
                type="button"
                class="bank-proposal-bulk"
                wire:click="confirmVisibleProposals"
                wire:loading.attr="disabled"
                wire:target="confirmVisibleProposals"
                data-tip="Zatwierdź wszystkie propozycje Ediego na tej stronie"
            >
                <span class="bank-edi-light" aria-hidden="true"></span>
                <x-ask-chrono-bot variant="visor" :size="28" />
                <span wire:loading.remove wire:target="confirmVisibleProposals">Zatwierdź propozycje</span>
                <span wire:loading wire:target="confirmVisibleProposals">Zatwierdzam…</span>
                <span class="bank-proposal-bulk__count font-mono">{{ $proposedOnPage }}</span>
            </button>
        @endif
    </div>

    @include('livewire.partials.bank-proposal-motion')

    @if(($coverageCompanies ?? collect())->isNotEmpty())
        @php
            $coverageIsPast = $period < now()->format('Y-m');
            $accountsByCompany = ($accountCoverage ?? collect())->groupBy('company_id');
            $coverageCards = $coverageCompanies->map(function ($company) use ($accountsByCompany, $coverageIsPast) {
                $accounts = $accountsByCompany->get($company->id, collect())->values();
                $missing = $accounts->where('tone', '!=', 'ok')->count();
                $noAccounts = $accounts->isEmpty();
                if ($noAccounts) {
                    $tone = $coverageIsPast ? 'gap' : 'partial';
                } elseif ($accounts->contains(fn (array $row) => $row['tone'] === 'gap')) {
                    $tone = 'gap';
                } elseif ($missing > 0) {
                    $tone = 'partial';
                } else {
                    $tone = 'ok';
                }

                return [
                    'id' => (int) $company->id,
                    'name' => $company->name,
                    'missing' => $noAccounts ? 1 : $missing,
                    'total' => $accounts->count(),
                    'covered' => $accounts->where('tone', 'ok')->count(),
                    'no_accounts' => $noAccounts,
                    'tone' => $tone,
                    'accounts' => $accounts,
                ];
            })->values();
            $coverageScopeName = $coverageScope === 'all' ? 'all' : 'gaps';
            $coverageGapCards = $coverageCards->where('missing', '>', 0)->values();
            $coverageSelectedId = ($coverageCompanyId && $coverageCards->contains(fn (array $card) => $card['id'] === (int) $coverageCompanyId))
                ? (int) $coverageCompanyId
                : (int) ($coverageGapCards->first()['id'] ?? $coverageCards->first()['id'] ?? 0);
            $coverageVisible = $coverageScopeName === 'all'
                ? $coverageCards
                : $coverageCards->filter(fn (array $card) => $card['missing'] > 0 || $card['id'] === $coverageSelectedId)->values();
            $coverageSelected = $coverageCards->firstWhere('id', $coverageSelectedId);
            $coverageRows = collect();
            if ($coverageSelected) {
                $coverageRows = ($coverageScopeName === 'gaps' && $coverageSelected['missing'] > 0)
                    ? $coverageSelected['accounts']->where('tone', '!=', 'ok')->values()
                    : $coverageSelected['accounts'];
            }
            $coverageCompaniesDone = $coverageCards->where('missing', 0)->count();
            $coverageMissing = (int) $coverageCards->sum('missing');
            $coveragePerPage = 4;
            $coverageCompanyPages = max(1, (int) ceil($coverageVisible->count() / $coveragePerPage));
            $coverageCompanyPageSafe = min(max(1, (int) $coverageCompanyPage), $coverageCompanyPages);
            $coverageVisiblePage = $coverageVisible->forPage($coverageCompanyPageSafe, $coveragePerPage)->values();
            $coverageAccountPages = max(1, (int) ceil($coverageRows->count() / $coveragePerPage));
            $coverageAccountPageSafe = min(max(1, (int) $coverageAccountPage), $coverageAccountPages);
            $coverageRowsPage = $coverageRows->forPage($coverageAccountPageSafe, $coveragePerPage)->values();
            $coverageProgress = $coverageSelected && $coverageSelected['total'] > 0
                ? (int) round($coverageSelected['covered'] / $coverageSelected['total'] * 100)
                : 0;
            $brakWord = function (int $n): string {
                $mod10 = $n % 10;
                $mod100 = $n % 100;
                if ($n === 1) {
                    return 'brak';
                }

                return ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) ? 'braki' : 'braków';
            };
            $coveragePct = $coverageSummary['total'] > 0
                ? (int) round($coverageSummary['covered'] / $coverageSummary['total'] * 100)
                : ($coverageMissing === 0 ? 100 : 0);
            $leftWord = $brakWord($coverageMissing);
            $leftVerb = ($coverageMissing === 1 || $leftWord === 'braków') ? 'zostało' : 'zostały';
            if ($coverageMissing === 0) {
                $impekLine = 'Wszystkie rachunki za '.$periodLabel.' są już w systemie.';
            } elseif ($coverageSummary['tone'] === 'gap') {
                $impekLine = 'Za '.$periodLabel.' '.$leftVerb.' jeszcze '.$coverageMissing.' '.$leftWord.'. Kliknij, pokażę które.';
            } else {
                $impekLine = $periodLabel.' jeszcze trwa — do domknięcia '.$leftVerb.' '.$coverageMissing.' '.$leftWord.'.';
            }
        @endphp
        <section class="bank-coverage mb-3 is-{{ $coverageSummary['tone'] }} {{ $coverageOpen ? 'is-open' : '' }}" data-cl-reveal-items>
            <button
                type="button"
                class="bank-coverage__intro"
                wire:click="toggleCoverage"
                aria-expanded="{{ $coverageOpen ? 'true' : 'false' }}"
                x-data="{
                    booting: !window.__impekBankBooted,
                    line: @js('Impek: '.$impekLine),
                    typed: '',
                    timer: null,
                    tick() {
                        clearTimeout(this.timer);
                        const full = this.line;
                        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                        const finished = window.__impekBankLine === full && (window.__impekBankTyped || 0) >= full.length;
                        if (reduce || finished) {
                            this.booting = false;
                            this.typed = full;
                            window.__impekBankBooted = true;
                            window.__impekBankLine = full;
                            window.__impekBankTyped = full.length;
                            return;
                        }
                        if (window.__impekBankLine !== full) window.__impekBankTyped = 0;
                        window.__impekBankLine = full;
                        window.__impekBankBooted = true;
                        this.booting = false;
                        const run = (window.__impekBankRun = (window.__impekBankRun || 0) + 1);
                        const step = () => {
                            if (window.__impekBankRun !== run) return;
                            const i = (window.__impekBankTyped || 0) + 1;
                            window.__impekBankTyped = i;
                            this.typed = full.slice(0, i);
                            if (i >= full.length) return;
                            const ch = full.charAt(i - 1);
                            const delay = ch === ' ' ? 8 : ('.,—'.includes(ch) ? 70 : 18);
                            this.timer = setTimeout(step, delay);
                        };
                        this.typed = full.slice(0, window.__impekBankTyped || 0);
                        step();
                    },
                }"
                x-init="booting ? setTimeout(() => tick(), 700) : tick()"
            >
                <span class="bank-coverage__impek" data-tip="Impek">
                    <x-ask-chrono-bot
                        variant="orb"
                        :size="52"
                        x-bind:class="booting ? 'ac-bot--thinking' : ''"
                    />
                </span>
                <span class="bank-coverage__intro-copy">
                    <span class="bank-coverage__title">Import wyciągów <span class="font-mono">{{ $period }}</span></span>
                    <span class="bank-coverage__lead is-{{ $coverageSummary['tone'] }}">
                        <span class="visually-hidden">Impek: {{ $impekLine }}</span>
                        <span aria-hidden="true" x-text="booting ? @js('Impek liczy wyciągi za '.$periodLabel.'…') : typed"></span><span class="bank-coverage__caret" aria-hidden="true" x-show="!booting && typed.length < line.length" x-cloak></span>
                    </span>
                    <span
                        class="bank-coverage__load"
                        :class="booting ? 'is-booting' : 'is-settled'"
                        style="--coverage-pct: {{ $coveragePct }}%"
                        role="progressbar"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="{{ $coveragePct }}"
                        aria-label="Postęp domknięcia miesiąca"
                    >
                        <span></span>
                        <em class="font-mono">{{ $coverageSummary['covered'] }}/{{ $coverageSummary['total'] }}</em>
                    </span>
                </span>
                <span class="bank-coverage__details">
                    {{ $coverageOpen ? 'Zwiń' : 'Zobacz szczegóły' }}
                    <span class="bank-coverage__chevron {{ $coverageOpen ? 'is-open' : '' }}" aria-hidden="true"></span>
                </span>
            </button>
            <div class="bank-coverage__board" @unless($coverageOpen) inert @endunless>
                <div class="bank-coverage__board-clip">
                <aside class="bank-coverage__side">
                    <div class="bank-coverage__side-label">Spółki</div>
                    <div class="bank-coverage__scope">
                        <button type="button" class="{{ $coverageScopeName === 'gaps' ? 'is-active' : '' }}" wire:click="setCoverageScope('gaps')">
                            Braki <span class="font-mono">({{ $coverageMissing }})</span>
                        </button>
                        <button type="button" class="{{ $coverageScopeName === 'all' ? 'is-active' : '' }}" wire:click="setCoverageScope('all')">
                            Wszystkie <span class="font-mono">({{ $coverageCards->count() }})</span>
                        </button>
                    </div>
                    @forelse($coverageVisiblePage as $card)
                        <button
                            type="button"
                            class="bank-coverage__company is-{{ $card['tone'] }} {{ $card['id'] === $coverageSelectedId ? 'is-active' : '' }}"
                            wire:click="selectCoverageCompany({{ $card['id'] }})"
                        >
                            <span>{{ $card['name'] }}</span>
                            @if($card['no_accounts'])
                                <span class="bank-coverage__badge">brak rachunku</span>
                            @else
                                <span class="bank-coverage__badge {{ $card['missing'] === 0 ? 'is-ok' : '' }}" data-tip="{{ $card['covered'] }} z {{ $card['total'] }} rachunków domknięte">{{ $card['covered'] }}/{{ $card['total'] }}</span>
                            @endif
                        </button>
                    @empty
                        <p class="bank-coverage__hint">Wszystkie spółki domknięte.</p>
                    @endforelse
                    @if($coverageCompanyPages > 1)
                        <div class="bank-coverage__pager">
                            <button type="button" wire:click="setCoverageCompanyPage({{ $coverageCompanyPageSafe - 1 }})" @disabled($coverageCompanyPageSafe <= 1) aria-label="Poprzednie spółki">‹</button>
                            <span class="font-mono">{{ ($coverageCompanyPageSafe - 1) * $coveragePerPage + 1 }}–{{ min($coverageCompanyPageSafe * $coveragePerPage, $coverageVisible->count()) }} z {{ $coverageVisible->count() }}</span>
                            <button type="button" wire:click="setCoverageCompanyPage({{ $coverageCompanyPageSafe + 1 }})" @disabled($coverageCompanyPageSafe >= $coverageCompanyPages) aria-label="Następne spółki">›</button>
                        </div>
                    @endif
                </aside>
                <div class="bank-coverage__main">
                    @if($coverageSelected)
                        <div class="bank-coverage__main-head">
                            <div class="bank-coverage__main-title">
                                <strong>{{ $coverageSelected['name'] }}</strong>
                                <div class="bank-coverage__meter">
                                    <span style="width: {{ $coverageProgress }}%"></span>
                                </div>
                                <span class="font-mono">
                                    @if($coverageSelected['no_accounts'])
                                        Brak rachunku
                                    @else
                                        {{ $coverageSelected['covered'] }} z {{ $coverageSelected['total'] }} rachunków
                                    @endif
                                </span>
                            </div>
                        </div>
                        @if($coverageSelected['no_accounts'])
                            <p class="bank-coverage__hint mb-0">Brak aktywnego rachunku. <a href="{{ route('bank-statements.import', ['company' => $coverageSelected['id']]) }}">Wgraj wyciąg</a>, a rachunek powstanie z numeru w pliku.</p>
                        @else
                        <div class="bank-coverage__cols">
                            <span>Rachunek</span>
                            <span>Status i ostatnia akcja</span>
                            <span>Akcje</span>
                        </div>
                        @foreach($coverageRowsPage as $row)
                            @php
                                $txCount = (int) $row['transactions'];
                                $openAccount = $row['tone'] !== 'ok';
                                $opsMod10 = $txCount % 10;
                                $opsMod100 = $txCount % 100;
                                $opsWord = $txCount === 1
                                    ? 'operacja'
                                    : (($opsMod10 >= 2 && $opsMod10 <= 4 && ($opsMod100 < 12 || $opsMod100 > 14)) ? 'operacje' : 'operacji');
                                $confirmedEmpty = $txCount === 0 && $row['latest_outcome'] === \App\Models\BankImportAttempt::EMPTY;
                                $rawWhen = $txCount > 0 ? ($row['last_import_at'] ?: $row['latest_at']) : $row['latest_at'];
                                $whenLabel = $rawWhen ? \Carbon\Carbon::parse($rawWhen)->format('d.m, H:i') : null;
                                $who = $txCount > 0 ? ($row['last_import_by'] ?: $row['latest_by']) : $row['latest_by'];
                                $filtered = $accountFilter === (string) $row['id'];
                            @endphp
                            <div class="bank-coverage__row is-{{ $row['tone'] }} {{ $filtered ? 'is-filtered' : '' }}" wire:key="coverage-row-{{ $row['id'] }}">
                                <div class="bank-coverage__account">
                                    <span class="bank-coverage__label">{{ $row['bank'] }}</span>
                                    <span class="bank-coverage__meta font-mono">
                                        @if($row['currency']){{ $row['currency'] }} / @endif{{ $row['iban'] }}
                                    </span>
                                </div>
                                <div class="bank-coverage__state">
                                    <div class="bank-coverage__state-line">
                                        <span class="bank-coverage__dot"></span>
                                        @if($txCount > 0)
                                            <span class="bank-coverage__state-title">Zaimportowano</span>
                                            <span class="bank-coverage__count is-ok">{{ $txCount }} {{ $opsWord }}</span>
                                        @elseif($confirmedEmpty)
                                            <span class="bank-coverage__state-title">Pusty wyciąg</span>
                                            <span class="bank-coverage__count">0 operacji</span>
                                        @else
                                            <span class="bank-coverage__state-title is-missing">Brak wyciągu</span>
                                        @endif
                                    </div>
                                    <div class="bank-coverage__state-sub">
                                        @if($txCount > 0 && ($who || $whenLabel))
                                            <i class="bi bi-person"></i>
                                            Zaimportował@if($who) {{ $who }}@endif@if($whenLabel) · {{ $whenLabel }}@endif
                                        @elseif($confirmedEmpty && ($who || $whenLabel))
                                            <i class="bi bi-check2-circle"></i>
                                            Potwierdził@if($who) {{ $who }}@endif@if($whenLabel) · {{ $whenLabel }}@endif
                                        @else
                                            <i class="bi bi-file-earmark"></i>
                                            Nie zaimportowano jeszcze żadnego pliku
                                        @endif
                                    </div>
                                </div>
                                <div class="bank-coverage__actions">
                                    <button
                                        type="button"
                                        class="bank-coverage__icon {{ $filtered ? 'is-on' : '' }}"
                                        wire:click="filterCoverageAccount({{ $row['id'] }})"
                                        data-tip="{{ $filtered ? 'Zdejmij filtr rachunku' : 'Pokaż operacje tego rachunku' }}"
                                        aria-label="Pokaż operacje tego rachunku"
                                    >
                                        <i class="bi bi-list-ul"></i>
                                    </button>
                                    @if($openAccount && $canRecordImport && $txCount === 0)
                                        <button
                                            type="button"
                                            class="bank-coverage__icon"
                                            wire:click="recordImportCheck({{ $row['id'] }}, 'empty')"
                                            wire:loading.class="is-busy"
                                            wire:loading.attr="disabled"
                                            wire:target="recordImportCheck"
                                            data-tip="Potwierdź brak operacji"
                                            aria-label="Potwierdź brak operacji"
                                        >
                                            <i class="bi bi-file-earmark-x"></i>
                                        </button>
                                    @endif
                                    <a
                                        class="bank-coverage__icon"
                                        href="{{ route('bank-statements.import', ['company' => $row['company_id'], 'account' => $row['id']]) }}"
                                        x-data
                                        x-on:click="$el.classList.add('is-busy')"
                                        data-tip="Importuj"
                                        aria-label="Importuj"
                                    >
                                        <i class="bi bi-upload"></i>
                                    </a>
                                </div>
                            </div>
                        @endforeach
                        @if($coverageAccountPages > 1)
                            <div class="bank-coverage__pager">
                                <button type="button" wire:click="setCoverageAccountPage({{ $coverageAccountPageSafe - 1 }})" @disabled($coverageAccountPageSafe <= 1) aria-label="Poprzednie rachunki">‹</button>
                                <span class="font-mono">{{ ($coverageAccountPageSafe - 1) * $coveragePerPage + 1 }}–{{ min($coverageAccountPageSafe * $coveragePerPage, $coverageRows->count()) }} z {{ $coverageRows->count() }}</span>
                                <button type="button" wire:click="setCoverageAccountPage({{ $coverageAccountPageSafe + 1 }})" @disabled($coverageAccountPageSafe >= $coverageAccountPages) aria-label="Następne rachunki">›</button>
                            </div>
                        @endif
                        @endif
                    @endif
                </div>
                </div>
            </div>
        </section>
    @endif

    <div id="bank-ops">
    @if($canUpdate && $selectedCount > 0)
        @php
            $selectedCountLabel = match (true) {
                $selectedCount === 1 => '1 pozycja',
                $selectedCount % 10 >= 2 && $selectedCount % 10 <= 4 && ($selectedCount % 100 < 12 || $selectedCount % 100 > 14) => $selectedCount.' pozycje',
                default => $selectedCount.' pozycji',
            };
        @endphp
        <div class="bank-select-bar" wire:key="bank-category-selection">
            <div class="bank-select-bar__copy" aria-live="polite">
                <span class="bank-select-bar__title">{{ $selectedCountLabel }}</span>
                <span class="bank-select-bar__hint">
                    @if($selectedCount === 1)
                        Zaznacz jeszcze jedną pozycję. Kategoria ustawiona na zaznaczonych trafi na wszystkie.
                    @else
                        Kategoria ustawiona na jednej zaznaczonej pozycji trafi na wszystkie.
                    @endif
                </span>
            </div>
            <button
                type="button"
                class="bank-select-bar__clear"
                wire:click="clearSelectedIds"
                aria-label="Wyczyść zaznaczenie"
                data-tip="Wyczyść zaznaczenie"
            >
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    @endif
    <x-data-table :paginator="$transactions" :has-filters="$hasFilters" class="cr-table bank-ops-table{{ $canUpdate ? ' bank-ops-table--select' : '' }}">
        <x-slot:filters>
            <x-data-table-filters :count="$transactions->total()">
                <x-data-table-search
                    wire:model.live.debounce.300ms="search"
                    placeholder="Szukaj: tytuł, kontrahent, IBAN, kwota…"
                    wide
                />

                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary bank-quiet-btn {{ $activeFilterCount > 0 ? 'is-on' : '' }}"
                    @click.stop="toggleAllFilters($el)"
                    :aria-expanded="filterOpen && filterMode === 'all' ? 'true' : 'false'"
                >
                    <i class="bi bi-sliders me-1"></i>Filtry
                    @if($activeFilterCount > 0)
                        <span class="bank-quiet-count">{{ $activeFilterCount }}</span>
                    @endif
                </button>

                @if($ksefProposedOnPage > 0)
                    <button type="button" class="bank-ksef-jump bank-ksef-jump--page"
                            @click="showKsefProposal()"
                            data-tip="Przejdź do kolejnej propozycji KSeF na tej stronie">
                        <i class="bi bi-file-earmark-text-fill" aria-hidden="true"></i>
                        Propozycje KSeF
                        <strong class="font-mono">{{ $ksefProposedOnPage }}</strong>
                        <i class="bi bi-arrow-down" aria-hidden="true"></i>
                    </button>
                @endif

                <template x-teleport="body">
                    <div
                        x-show="filterOpen"
                        x-cloak
                        @click.outside="if (!$event.target.closest('.bank-quiet-btn, .bank-col-filter, .bank-col-sort')) closeFilters()"
                        :style="`position:fixed;top:${filterTop}px;left:${filterLeft}px;width:${filterWidth}px;z-index:999990;`"
                        class="rp-filter-panel bank-filter-panel"
                    >
                        @include('livewire.partials.bank-filter-panel')
                    </div>
                </template>
            </x-data-table-filters>
        </x-slot:filters>

        <x-slot:activeFilters>
            @if($search !== '')
                <x-data-table-filter-chip label="Szukaj: {{ $search }}" wire:click="$set('search', '')" />
            @endif
            @if($companyFilter !== '')
                <x-data-table-filter-chip label="Spółka: {{ $companyLabels[(int) $companyFilter] ?? $companyFilter }}" wire:click="$set('companyFilter', '')" />
            @endif
            @if($accountFilter !== '')
                <span
                    class="bank-account-chip"
                    x-data="{ on: false }"
                    x-on:coverage-account-filtered.window="on = true; setTimeout(() => on = false, 1600)"
                    :class="on && 'is-flash'"
                >
                    <x-data-table-filter-chip label="Konto: {{ $accountLabels[(int) $accountFilter] ?? $accountFilter }}" wire:click="$set('accountFilter', '')" />
                </span>
            @endif
            @if($sideFilter !== '')
                <x-data-table-filter-chip label="{{ $sideFilter === 'D' ? 'Obciążenie' : 'Uznanie' }}" wire:click="$set('sideFilter', '')" />
            @endif
            @if($amountMin !== '' || $amountMax !== '')
                <x-data-table-filter-chip label="Kwota: {{ $amountMin !== '' ? $amountMin : '…' }}–{{ $amountMax !== '' ? $amountMax : '…' }}" wire:click="$set('amountMin', ''); $set('amountMax', '')" />
            @endif
            @if($categoryGroupFilter !== '')
                <x-data-table-filter-chip label="Grupa: {{ $categoryGroupOptions[$categoryGroupFilter] ?? $categoryGroupFilter }}" wire:click="$set('categoryGroupFilter', '')" />
            @endif
            @if($categoryFilter !== '')
                <x-data-table-filter-chip label="Kategoria: {{ $categoryLeafOptions[$categoryFilter] ?? $categoryFilter }}" wire:click="$set('categoryFilter', '')" />
            @endif
            @if($irrelevantFilter !== '')
                <x-data-table-filter-chip label="{{ $irrelevantFilter === 'yes' ? 'Nieistotne' : 'Tylko istotne' }}" wire:click="$set('irrelevantFilter', '')" />
            @endif
            @if($classificationFilter !== '')
                <x-data-table-filter-chip label="{{ $classificationFilter === 'missing' ? 'Bez kategorii' : 'Sklasyfikowane' }}" wire:click="$set('classificationFilter', '')" />
            @endif
            @if($currencyFilter !== '')
                <x-data-table-filter-chip label="Waluta: {{ $currencyFilter }}" wire:click="$set('currencyFilter', '')" />
            @endif
            @if($typeFilter !== '')
                <x-data-table-filter-chip label="Typ: {{ $typeFilterOptions[$typeFilter] ?? $typeFilter }}" wire:click="$set('typeFilter', '')" />
            @endif
            @if($counterpartyFilter !== '')
                <x-data-table-filter-chip label="Kontrahent: {{ $counterpartyFilter }}" wire:click="$set('counterpartyFilter', '')" />
            @endif
            @if($titleFilter !== '')
                <x-data-table-filter-chip label="Nazwa: {{ $titleFilter }}" wire:click="$set('titleFilter', '')" />
            @endif
            @if($sourceKindFilter !== '')
                <x-data-table-filter-chip label="Źródło: {{ $sourceKindOptions[$sourceKindFilter] ?? $sourceKindFilter }}" wire:click="$set('sourceKindFilter', '')" />
            @endif
            @if($sourceBankFilter !== '')
                <x-data-table-filter-chip label="Bank: {{ $sourceBankOptions[$sourceBankFilter] ?? $sourceBankFilter }}" wire:click="$set('sourceBankFilter', '')" />
            @endif
            @if($invoiceFileFilter !== '')
                <x-data-table-filter-chip label="Plik FV: {{ $invoiceFileFilter === 'yes' ? 'jest' : 'brak' }}" wire:click="$set('invoiceFileFilter', '')" />
            @endif
            @if($ksefFilter !== '')
                <x-data-table-filter-chip label="KSeF: {{ $ksefFilter === 'yes' ? 'jest' : 'brak' }}" wire:click="$set('ksefFilter', '')" />
            @endif
            @if($notesFilter !== '')
                <x-data-table-filter-chip label="Uzasadnienie: {{ $notesFilter === 'yes' ? 'jest' : 'brak' }}" wire:click="$set('notesFilter', '')" />
            @endif
            @if($docsSearch !== '')
                <x-data-table-filter-chip label="Uzasadnienie: {{ $docsSearch }}" wire:click="$set('docsSearch', '')" />
            @endif
            @if($costLinkFilter !== '')
                <x-data-table-filter-chip label="Rejestr: {{ $costLinkFilter === 'yes' ? 'tak' : 'nie' }}" wire:click="$set('costLinkFilter', '')" />
            @endif
        </x-slot:activeFilters>

        <x-slot:head>
            {{-- Warstwa 1: grupy stref (bez sort/filtr) --}}
            <tr class="bank-ops-head bank-ops-head--zones">
                @if($canUpdate)
                    <th class="bank-select-cell bank-select-cell--head"><span class="visually-hidden">Zaznacz</span></th>
                @endif
                <th class="bank-zone bank-zone--bank bank-zone--head bank-zone--group">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone-head">
                        <i class="bi bi-bank" aria-hidden="true"></i> Bank
                    </div>
                </th>
                <th class="bank-zone bank-zone--sys bank-zone--head bank-zone--group">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone-head">
                        <i class="bi bi-link-45deg" aria-hidden="true"></i> Kontekst
                    </div>
                </th>
                <th class="bank-zone bank-zone--pnl bank-zone--head bank-zone--group">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone-head">
                        <i class="bi bi-tags" aria-hidden="true"></i> Klasyfikacja
                        <span class="bank-zone-head__hint">P&amp;L</span>
                    </div>
                </th>
                <th class="bank-zone bank-zone--docs bank-zone--head bank-zone--group">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone-head">
                        <i class="bi bi-receipt" aria-hidden="true"></i> Faktury
                    </div>
                </th>
            </tr>
            {{-- Warstwa 2: nazwy kolumn + sort/filtr --}}
            <tr class="bank-ops-head bank-ops-head--cols">
                @if($canUpdate)
                    <th class="bank-select-cell bank-select-cell--head">
                        <input
                            type="checkbox"
                            class="form-check-input"
                            wire:click="toggleSelectPage"
                            @checked($pageAllSelected)
                            aria-label="Zaznacz wszystkie operacje na stronie"
                        >
                    </th>
                @endif
                <th class="bank-zone bank-zone--bank bank-zone--head bank-zone--cols">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone__body bank-zone__body--cols">
                        <div class="bank-bank-grid bank-col-head-grid">
                            <div class="bank-col-head">
                                <button type="button" class="bank-col-sort {{ $sortField === 'value_date' ? 'is-on' : '' }}" wire:click="sortBy('value_date')" data-tip="Sortuj po dacie">
                                    Data
                                    @if($sortField === 'value_date')
                                        <i class="bi bi-arrow-{{ $sortDirection === 'asc' ? 'up' : 'down' }}" aria-hidden="true"></i>
                                    @else
                                        <i class="bi bi-arrow-down-up bank-col-sort__idle" aria-hidden="true"></i>
                                    @endif
                                </button>
                            </div>
                            <div class="bank-col-head bank-col-head--amount">
                                <button type="button" class="bank-col-sort {{ $sortField === 'amount' ? 'is-on' : '' }}" wire:click="sortBy('amount')" data-tip="Sortuj po kwocie">
                                    Kwota
                                    @if($sortField === 'amount')
                                        <i class="bi bi-arrow-{{ $sortDirection === 'asc' ? 'up' : 'down' }}" aria-hidden="true"></i>
                                    @else
                                        <i class="bi bi-arrow-down-up bank-col-sort__idle" aria-hidden="true"></i>
                                    @endif
                                </button>
                                <button
                                    type="button"
                                    class="bank-col-label bank-col-filter {{ ($colFiltered['amount'] || $colFiltered['currency']) ? 'is-on' : '' }}"
                                    data-tip="{{ ($colFiltered['amount'] || $colFiltered['currency']) ? 'Filtr kwoty lub waluty aktywny' : 'Filtruj kwotę i walutę' }}"
                                    aria-label="Filtruj kwotę i walutę"
                                    @click.stop="openColFilter($el, 'amount')"
                                >
                                    <i class="bi bi-funnel{{ ($colFiltered['amount'] || $colFiltered['currency']) ? '-fill' : '' }}" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="bank-col-head bank-col-head--parts">
                                <span class="bank-col-label bank-col-label--static" data-tip="Liczba podpozycji P&amp;L">Poz.</span>
                            </div>
                            <div class="bank-col-head">
                                <button
                                    type="button"
                                    class="bank-col-label bank-col-filter {{ $colFiltered['name'] ? 'is-on' : '' }}"
                                    data-tip="{{ $colFiltered['name'] ? 'Filtr spółki / rachunku aktywny' : 'Filtruj spółkę / rachunek' }}"
                                    aria-label="Filtruj spółkę i rachunek"
                                    @click.stop="openColFilter($el, 'name')"
                                >
                                    Spółka<span class="bank-account-header"> / rachunek</span>
                                    <i class="bi bi-funnel{{ $colFiltered['name'] ? '-fill' : '' }}" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="bank-col-head">
                                <button
                                    type="button"
                                    class="bank-col-label bank-col-filter {{ $colFiltered['source'] ? 'is-on' : '' }}"
                                    data-tip="{{ $colFiltered['source'] ? 'Filtr źródła aktywny' : 'Filtruj źródło' }}"
                                    aria-label="Filtruj źródło"
                                    @click.stop="openColFilter($el, 'source')"
                                >
                                    Źródło
                                    <i class="bi bi-funnel{{ $colFiltered['source'] ? '-fill' : '' }}" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="bank-col-head">
                                <button type="button" class="bank-col-sort {{ $sortField === 'transaction_type' ? 'is-on' : '' }}" wire:click="sortBy('transaction_type')" data-tip="Sortuj typ A–Z">
                                    Typ
                                    @if($sortField === 'transaction_type')
                                        <i class="bi bi-arrow-{{ $sortDirection === 'asc' ? 'up' : 'down' }}" aria-hidden="true"></i>
                                    @else
                                        <i class="bi bi-arrow-down-up bank-col-sort__idle" aria-hidden="true"></i>
                                    @endif
                                </button>
                                <button
                                    type="button"
                                    class="bank-col-label bank-col-filter {{ $colFiltered['type'] ? 'is-on' : '' }}"
                                    data-tip="{{ $colFiltered['type'] ? 'Filtr typu aktywny' : 'Filtruj typ operacji' }}"
                                    aria-label="Filtruj typ operacji"
                                    @click.stop="openColFilter($el, 'type')"
                                >
                                    <i class="bi bi-funnel{{ $colFiltered['type'] ? '-fill' : '' }}" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="bank-col-head">
                                <button
                                    type="button"
                                    class="bank-col-label bank-col-filter {{ $colFiltered['counterparty'] ? 'is-on' : '' }}"
                                    data-tip="{{ $colFiltered['counterparty'] ? 'Filtr kontrahenta aktywny' : 'Filtruj kontrahenta' }}"
                                    aria-label="Filtruj kontrahenta"
                                    @click.stop="openColFilter($el, 'counterparty')"
                                >
                                    Kontrahent
                                    <i class="bi bi-funnel{{ $colFiltered['counterparty'] ? '-fill' : '' }}" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="bank-col-head">
                                <button
                                    type="button"
                                    class="bank-col-label bank-col-filter {{ $colFiltered['title'] ? 'is-on' : '' }}"
                                    data-tip="{{ $colFiltered['title'] ? 'Filtr nazwy aktywny' : 'Filtruj nazwę' }}"
                                    aria-label="Filtruj nazwę"
                                    @click.stop="openColFilter($el, 'title')"
                                >
                                    Nazwa
                                    <i class="bi bi-funnel{{ $colFiltered['title'] ? '-fill' : '' }}" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </th>
                <th class="bank-zone bank-zone--sys bank-zone--head bank-zone--cols">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone__body bank-zone__body--cols">
                        <div class="bank-col-head">
                            <button
                                type="button"
                                class="bank-col-label bank-col-filter {{ $colFiltered['cost'] ? 'is-on' : '' }}"
                                data-tip="{{ $colFiltered['cost'] ? 'Filtr rejestru aktywny' : 'Filtruj rekord z systemu' }}"
                                aria-label="Filtruj rejestr kosztów"
                                @click.stop="openColFilter($el, 'cost')"
                            >
                                Rejestr kosztów
                                <i class="bi bi-funnel{{ $colFiltered['cost'] ? '-fill' : '' }}" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </th>
                <th class="bank-zone bank-zone--pnl bank-zone--head bank-zone--cols">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone__body bank-zone__body--cols">
                        <div class="bank-pnl-stack bank-col-head-grid">
                            <div class="bank-col-head">
                                <button
                                    type="button"
                                    class="bank-col-label bank-col-filter {{ $colFiltered['category'] ? 'is-on' : '' }}"
                                    data-tip="{{ $colFiltered['category'] ? 'Filtr kategorii aktywny' : 'Filtruj kategorię' }}"
                                    aria-label="Filtruj kategorię"
                                    @click.stop="openColFilter($el, 'category')"
                                >
                                    Kategoria
                                    <i class="bi bi-funnel{{ $colFiltered['category'] ? '-fill' : '' }}" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="bank-col-head">
                                <span class="bank-col-label bank-col-label--static">MPK</span>
                            </div>
                            <div class="bank-col-head">
                                <span class="bank-col-label bank-col-label--static">Okres</span>
                            </div>
                            <div class="bank-col-head">
                                <button
                                    type="button"
                                    class="bank-col-label bank-col-filter {{ $colFiltered['irrelevant'] ? 'is-on' : '' }}"
                                    data-tip="{{ $colFiltered['irrelevant'] ? 'Filtr istotności aktywny' : 'Filtruj istotność' }}"
                                    aria-label="Filtruj istotność"
                                    @click.stop="openColFilter($el, 'irrelevant')"
                                >
                                    Istotny
                                    <i class="bi bi-funnel{{ $colFiltered['irrelevant'] ? '-fill' : '' }}" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </th>
                <th class="bank-zone bank-zone--docs bank-zone--head bank-zone--cols">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone__body bank-zone__body--cols">
                        <div class="bank-col-head bank-col-head--docs">
                            <button
                                type="button"
                                class="bank-col-label bank-col-filter {{ $colFiltered['docs'] ? 'is-on' : '' }}"
                                data-tip="{{ $colFiltered['docs'] ? 'Filtr dokumentów aktywny' : 'Filtruj FV, KSeF lub uzasadnienie' }}"
                                aria-label="Filtruj dokumenty"
                                @click.stop="openColFilter($el, 'docs')"
                            >
                                FV, KSeF i notatki
                                <i class="bi bi-funnel{{ $colFiltered['docs'] ? '-fill' : '' }}" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </th>
            </tr>
        </x-slot:head>

        <x-slot:body>
            @foreach($transactions as $transaction)
                @include('livewire.partials.bank-transaction-row', [
                    'transaction' => $transaction,
                    'canUpdate' => $canUpdate,
                    'categoryGroupOptions' => $categoryGroupOptions,
                    'concernableTypeOptions' => $concernableTypeOptions,
                ])
            @endforeach
        </x-slot:body>

        <x-slot:cards>
            @foreach($transactions as $transaction)
                @include('livewire.partials.bank-transaction-row-card', [
                    'layout' => 'card',
                    'transaction' => $transaction,
                    'canUpdate' => $canUpdate,
                    'categoryGroupOptions' => $categoryGroupOptions,
                    'concernableTypeOptions' => $concernableTypeOptions,
                ])
            @endforeach
        </x-slot:cards>

        <x-slot:empty>
            <x-ui.empty-state
                icon="bank"
                :message="$hasFilters ? 'Brak operacji spełniających kryteria.' : 'Brak wyciągów. Zaimportuj plik MT940 ze swojego banku.'"
                :has-filters="$hasFilters"
                clear-filters-action="wire:clearFilters"
            />
        </x-slot:empty>
    </x-data-table>
    </div>

    <style>
        .bank-ops-ux {
            --edi-ink: color-mix(in srgb, var(--warning) 50%, var(--text-main));
            --edi-edge: color-mix(in srgb, var(--warning) 58%, transparent);
            --edi-wash: color-mix(in srgb, var(--warning) 13%, transparent);
        }
        .bank-month-nav {
            display: flex; flex-wrap: wrap; align-items: center; gap: 0.55rem; width: 100%;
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
        .bank-month-nav__label { display: flex; flex-direction: column; align-items: center; flex: 1 0 8rem; padding: 0 0.25rem; text-align: center; }
        .bank-month-nav__hint {
            font-size: 0.62rem; font-weight: 650; letter-spacing: 0.06em;
            text-transform: uppercase; color: var(--text-muted); line-height: 1.2;
        }
        .bank-month-nav__value { font-size: 1.05rem; font-weight: 650; line-height: 1.2; }
        .bank-proposal-bulk {
            display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
            padding: .17rem .55rem; border-radius: 11px; position: relative;
            font-size: .82rem; font-weight: 650;
            color: var(--edi-ink); border: 1px solid var(--edi-edge); background: var(--edi-wash);
        }
        .bank-proposal-bulk__count {
            min-width: 1.55rem; line-height: 1.45rem; padding: 0 .32rem;
            color: var(--bg-body); background: var(--edi-ink); border-radius: 7px;
        }
        @media (max-width: 767.98px) {
            .bank-month-nav__today, .bank-month-nav__csv { order: 1; flex: 1 1 auto; }
            .bank-proposal-bulk { order: 2; flex: 1 0 100%; }
        }
        @media (max-width: 575.98px) {
            .bank-month-nav { display: grid; grid-template-columns: auto 1fr 1fr auto; }
            .bank-month-nav__label { grid-column: 2 / 4; }
            .bank-month-nav__today { grid-column: 1 / 3; }
            .bank-month-nav__csv, .bank-proposal-bulk { grid-column: 1 / -1; }
            .bank-month-nav__today ~ .bank-month-nav__csv { grid-column: 3 / -1; }
            .bank-month-nav .btn { padding-inline: .35rem; }
        }

        .bank-row-link { color: var(--text-main); text-decoration: none; }
        .bank-row-link:hover { color: var(--primary); }
        button.bank-row-link {
            border: 0; background: none; padding: 0; text-align: left; cursor: pointer;
        }
        .bank-amount--debit { color: #f87171; }
        .bank-amount--credit { color: #4ade80; }
        .bank-op-cell { max-width: 16rem; min-width: 10rem; }
        .bank-op-title {
            display: block;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .bank-op-type {
            display: block; margin-top: 0.15rem;
            font-size: 0.68rem; color: var(--text-muted); line-height: 1.25;
            max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .bank-account-cell { max-width: 11rem; }
        .bank-account-cell__name {
            font-weight: 550; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .bank-account-cell__sub {
            font-size: 0.68rem; line-height: 1.2;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .bank-coverage { display: flex; flex-direction: column; gap: 0.75rem; }
        .bank-coverage__intro {
            display: flex; align-items: center; justify-content: space-between; gap: 1rem;
            width: 100%; text-align: left; color: inherit; cursor: pointer;
            border: 1px solid var(--glass-border); border-radius: 16px;
            background: rgba(13, 18, 30, 0.45); padding: 0.75rem 1rem;
        }
        .bank-coverage__intro:hover { border-color: rgba(59, 130, 246, 0.45); }
        .bank-coverage.is-open { gap: 0; }
        .bank-coverage.is-open .bank-coverage__intro {
            border-radius: 16px 16px 0 0; border-bottom-color: transparent;
        }
        .bank-coverage.is-open .bank-coverage__board-clip { border-radius: 0 0 16px 16px; }
        .bank-coverage__intro-copy { min-width: 0; flex: 1; }
        .bank-coverage__impek { flex: none; display: flex; }
        .bank-coverage__load {
            display: flex; align-items: center; gap: 0.55rem;
            margin-top: 0.4rem; max-width: 16rem;
        }
        .bank-coverage__load > span {
            position: relative; flex: 1; height: 4px; border-radius: 999px;
            background: rgba(255,255,255,0.08); overflow: hidden;
        }
        .bank-coverage__load > span::after {
            content: ""; position: absolute; inset: 0 auto 0 0; width: var(--coverage-pct);
            border-radius: inherit;
            background: linear-gradient(135deg, var(--primary), var(--accent));
        }
        .bank-coverage__load.is-booting > span::after {
            width: 38%;
            animation: bank-coverage-scan 0.9s ease-in-out infinite;
        }
        .bank-coverage__load em { font-style: normal; font-size: 0.68rem; color: var(--text-muted); }
        @keyframes bank-coverage-scan {
            0% { transform: translateX(-140%); }
            100% { transform: translateX(280%); }
        }
        @media (prefers-reduced-motion: reduce) {
            .bank-coverage__load.is-booting > span::after { animation: none; width: var(--coverage-pct); }
        }
        .bank-coverage__details {
            flex: none; display: inline-flex; align-items: center; gap: 0.4rem;
            border: 1px solid rgba(59, 130, 246, 0.5); border-radius: 999px;
            padding: 0.32rem 0.7rem; font-size: 0.72rem; font-weight: 650;
            color: var(--text-main); background: rgba(59, 130, 246, 0.14);
        }
        .bank-coverage__intro:hover .bank-coverage__details {
            background: linear-gradient(135deg, var(--primary), var(--accent));
            border-color: transparent; color: #fff;
        }
        .bank-coverage__intro:hover .bank-coverage__chevron { border-color: #fff; }
        .bank-coverage__chevron {
            flex: none; width: 0.5rem; height: 0.5rem; margin-right: 0.2rem;
            border-right: 2px solid var(--text-muted); border-bottom: 2px solid var(--text-muted);
            transform: rotate(-45deg);
        }
        .bank-coverage__chevron.is-open { transform: rotate(45deg); }
        .bank-coverage__title { margin: 0; font-size: 1.05rem; font-weight: 650; display: block; }
        .bank-coverage__title span { color: var(--text-muted); font-weight: 500; margin-left: 0.35rem; }
        .bank-coverage__lead { margin: 0.2rem 0 0; font-size: 0.8rem; color: var(--text-muted); max-width: 62rem; display: block; }
        .bank-coverage__caret {
            display: inline-block; width: 1px; height: 0.9em; margin-left: 1px;
            background: currentColor; vertical-align: text-bottom;
            animation: bank-coverage-caret 0.85s steps(1) infinite;
        }
        @keyframes bank-coverage-caret { 50% { opacity: 0; } }
        @media (prefers-reduced-motion: reduce) {
            .bank-coverage__caret { animation: none; }
        }
        .bank-coverage__board {
            display: grid;
            grid-template-rows: 0fr;
            transition: grid-template-rows 0.45s cubic-bezier(.2, .8, .2, 1);
        }
        .bank-coverage.is-open .bank-coverage__board { grid-template-rows: 1fr; }
        .bank-coverage__board-clip {
            overflow: hidden; min-height: 0;
            display: grid;
            grid-template-columns: minmax(13rem, 17rem) minmax(0, 1fr);
            border: 1px solid transparent;
            border-top: 0;
            border-radius: 0 0 16px 16px;
            background: rgba(13, 18, 30, 0.45);
        }
        .bank-coverage.is-open .bank-coverage__board-clip { border-color: var(--glass-border); }
        @keyframes bank-coverage-row {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: none; }
        }
        .bank-coverage__side {
            display: flex; flex-direction: column; gap: 0.25rem;
            padding: 0.75rem; border-right: 1px solid var(--glass-border);
        }
        .bank-coverage__side-label {
            font-size: 0.62rem; font-weight: 700; letter-spacing: 0.08em;
            text-transform: uppercase; color: var(--text-muted); margin-bottom: 0.2rem;
        }
        .bank-coverage__scope { display: flex; gap: 0.3rem; margin-bottom: 0.35rem; }
        .bank-coverage__scope button {
            border: 1px solid var(--glass-border); background: transparent;
            color: var(--text-muted); border-radius: 999px;
            padding: 0.2rem 0.55rem; font-size: 0.72rem; font-weight: 650;
        }
        .bank-coverage__scope button.is-active {
            color: var(--text-main); border-color: rgba(59, 130, 246, 0.55);
            background: rgba(59, 130, 246, 0.16);
        }
        .bank-coverage__company {
            display: flex; align-items: center; justify-content: space-between; gap: 0.4rem;
            width: 100%; text-align: left; color: var(--text-main);
            border: 0; border-left: 3px solid transparent; border-radius: 10px;
            background: transparent; padding: 0.45rem 0.5rem; font-size: 0.82rem; font-weight: 550;
        }
        .bank-coverage__company.is-active { background: rgba(59, 130, 246, 0.14); border-left-color: #60a5fa; }
        .bank-coverage__badge {
            flex: none; font-size: 0.66rem; font-weight: 650;
            padding: 0.08rem 0.4rem; border-radius: 999px;
            background: rgba(248, 113, 113, 0.16); color: #fca5a5;
        }
        .bank-coverage__badge.is-ok { background: rgba(34, 197, 94, 0.14); color: #86efac; }
        .bank-coverage__main { padding: 0.85rem 1rem 0.5rem; min-width: 0; }
        .bank-coverage__main-head {
            display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;
            margin-bottom: 0.75rem;
        }
        .bank-coverage__main-title { display: flex; align-items: center; gap: 0.7rem; min-width: 0; flex: 1; font-size: 0.78rem; color: var(--text-muted); }
        .bank-coverage__main-title strong { color: var(--text-main); font-size: 0.95rem; white-space: nowrap; }
        .bank-coverage__meter { flex: 1; max-width: 8rem; height: 4px; border-radius: 999px; background: rgba(255,255,255,0.08); }
        .bank-coverage__meter > span { display: block; height: 100%; border-radius: inherit; background: linear-gradient(135deg, var(--primary), var(--accent)); }
        .bank-coverage__cols, .bank-coverage__row {
            display: grid;
            grid-template-columns: minmax(11rem, 1.15fr) minmax(14rem, 1.8fr) auto;
            gap: 0.5rem 0.8rem; align-items: center;
        }
        .bank-coverage__cols {
            padding: 0 0.2rem 0.35rem; font-size: 0.66rem; letter-spacing: 0.04em;
            text-transform: uppercase; color: var(--text-muted);
        }
        .bank-coverage__row {
            padding: 0.55rem 0.2rem; border-top: 1px solid var(--glass-border);
        }
        .bank-coverage.is-open .bank-coverage__row { animation: bank-coverage-row 0.35s ease both; }
        .bank-coverage__account {
            display: flex; flex-direction: column; align-items: flex-start; min-width: 0;
            border: 0; background: transparent; color: inherit; text-align: left; padding: 0;
        }
        .bank-coverage__label { font-size: 0.86rem; font-weight: 600; }
        .bank-coverage__meta { font-size: 0.68rem; color: var(--text-muted); word-break: break-all; }
        .bank-coverage__account.is-filtered .bank-coverage__label { text-decoration: underline; }
        .bank-coverage__row.is-filtered { background: rgba(59, 130, 246, 0.08); }
        .bank-coverage__state { min-width: 0; }
        .bank-coverage__state-line { display: flex; align-items: center; gap: 0.4rem; min-width: 0; }
        .bank-coverage__dot {
            flex: none; width: 0.45rem; height: 0.45rem; border-radius: 999px;
            background: #f87171;
        }
        .bank-coverage__row.is-ok .bank-coverage__dot { background: #4ade80; }
        .bank-coverage__row.is-ok:has(.bank-coverage__count:not(.is-ok)) .bank-coverage__dot { background: #94a3b8; }
        .bank-coverage__row.is-partial .bank-coverage__dot { background: #fcd34d; }
        .bank-coverage__row.is-partial .bank-coverage__state-title.is-missing { color: #fcd34d; }
        .bank-coverage__state-title { font-size: 0.84rem; font-weight: 650; }
        .bank-coverage__state-title.is-missing { color: #fca5a5; }
        .bank-coverage__count {
            font-size: 0.68rem; font-weight: 650; border-radius: 999px;
            padding: 0.05rem 0.4rem; background: rgba(148, 163, 184, 0.16); color: #cbd5e1;
        }
        .bank-coverage__count.is-ok { background: rgba(34, 197, 94, 0.16); color: #86efac; }
        .bank-coverage__state-sub {
            margin-top: 0.15rem; font-size: 0.72rem; color: var(--text-muted);
            display: flex; align-items: center; gap: 0.3rem;
        }
        .bank-coverage__actions { display: flex; justify-content: flex-end; align-items: center; gap: 0.35rem; }
        .bank-coverage__icon {
            width: 2rem; height: 2rem; border-radius: 10px;
            border: 1px solid var(--glass-border); background: rgba(255,255,255,0.03);
            color: var(--text-muted); display: inline-flex; align-items: center; justify-content: center;
            text-decoration: none; padding: 0;
        }
        .bank-coverage__icon:hover { color: var(--text-main); border-color: rgba(96, 165, 250, 0.55); }
        .bank-coverage__icon.is-on { color: #93c5fd; border-color: rgba(96, 165, 250, 0.7); background: rgba(59, 130, 246, 0.16); }
        .bank-coverage__icon.is-busy, .bank-coverage__icon:disabled {
            color: var(--text-main); border-color: rgba(96, 165, 250, 0.55);
            animation: bank-coverage-act 0.7s ease;
        }
        .bank-account-chip { display: inline-flex; border-radius: 999px; }
        .bank-account-chip.is-flash { animation: bank-account-flash 1.6s ease; }
        @keyframes bank-account-flash {
            0%, 100% { box-shadow: 0 0 0 0 rgba(96, 165, 250, 0); }
            30% { box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.45); }
        }
        @keyframes bank-coverage-act {
            from { transform: scale(0.96); background: rgba(59, 130, 246, 0.16); }
            to { transform: none; background: transparent; }
        }
        .bank-coverage__hint a { color: var(--text-main); text-underline-offset: 0.15em; }
        .bank-coverage__hint a:hover { color: var(--primary); }
        .bank-coverage__hint { font-size: 0.78rem; color: var(--text-muted); margin: 0.4rem 0; }
        .bank-coverage__pager {
            display: flex; align-items: center; justify-content: space-between; gap: 0.35rem;
            margin-top: auto; padding-top: 0.45rem;
        }
        .bank-coverage__pager button {
            border: 1px solid var(--glass-border); background: transparent; color: var(--text-muted);
            border-radius: 999px; width: 1.6rem; height: 1.6rem; padding: 0; line-height: 1;
        }
        .bank-coverage__pager button:disabled { opacity: 0.35; }
        .bank-coverage__pager span { font-size: 0.68rem; color: var(--text-muted); }
        @media (prefers-reduced-motion: reduce) {
            .bank-coverage__board { transition: none; }
            .bank-coverage__row, .bank-coverage__icon.is-busy, .bank-account-chip.is-flash { animation: none; }
        }
        @media (max-width: 860px) {
            .bank-coverage__board-clip { grid-template-columns: 1fr; }
            .bank-coverage__side { border-right: 0; border-bottom: 1px solid var(--glass-border); }
            .bank-coverage__cols { display: none; }
            .bank-coverage__row { grid-template-columns: 1fr; }
            .bank-coverage__actions { justify-content: flex-start; }
        }

        /* 5-strefowy grid — bez poziomego scrolla */
        .dt-table-card:has(.bank-ops-table) { padding: 0.55rem !important; }
        .dt-table-card:has(.bank-ops-table) .table-responsive {
            overflow: visible;
            container: operations / inline-size;
        }
        .bank-ops-table, .bank-ops-table > thead, .bank-ops-table > tbody { display: block; width: 100%; }
        .bank-ops-table {
            --bank-date-width: 46px;
            --bank-amount-width: clamp(8.6rem, 10.8cqi, 11.25rem);
            --bank-gutter: clamp(9px, 3cqi - 24px, 18px);
            --bank-zone-pad: clamp(12px, 1.1cqi, 20px);
            --bank-split-gap: clamp(16px, 1.5cqi, 26px);
        }
        .bank-ops-ux .bank-quiet-btn {
            background: rgba(255, 255, 255, 0.03) !important;
            border: 1px solid rgba(255, 255, 255, 0.08) !important;
            color: var(--text-muted, #94a3b8) !important;
            box-shadow: none !important;
        }
        .bank-ops-ux .bank-quiet-btn:hover {
            background: rgba(255, 255, 255, 0.07) !important;
            border-color: rgba(255, 255, 255, 0.14) !important;
            color: var(--text-main, #f1f5f9) !important;
        }
        .bank-ops-ux .bank-quiet-btn.is-on {
            background: rgba(168, 85, 247, 0.10) !important;
            border-color: rgba(168, 85, 247, 0.28) !important;
            color: #e2e8f0 !important;
        }
        .bank-quiet-count {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 1.2em; padding: 0 0.3rem; margin-left: 0.3rem;
            border-radius: 999px; font-size: 0.62rem; font-weight: 600;
            font-family: 'JetBrains Mono', ui-monospace, monospace;
            background: rgba(255, 255, 255, 0.08); color: inherit; opacity: 0.85;
        }
        .bank-filter-panel .bank-filter-field {
            display: flex; flex-direction: column; gap: 0.2rem; margin-bottom: 0.55rem;
        }
        .bank-filter-panel .bank-filter-field:last-child { margin-bottom: 0; }
        /* Alpine x-show przegrywa z display:flex !important na nagłówkach sekcji. */
        .bank-filter-panel [style*="display: none"],
        .bank-filter-panel [style*="display:none"] {
            display: none !important;
        }
        .bank-amt__label {
            margin: 0.15rem 0 0.4rem;
            font-size: 0.62rem; font-weight: 700; letter-spacing: 0.06em;
            text-transform: uppercase; color: var(--text-muted);
        }
        .bank-side { display: flex; align-items: center; gap: 0.45rem; margin-bottom: 0.85rem; }
        .bank-side__all, .bank-side__debit, .bank-side__credit {
            border: 0; background: transparent; cursor: pointer;
            font-size: 0.78rem; font-weight: 650; line-height: 1;
            color: var(--text-muted);
        }
        .bank-side__all {
            border-radius: 10px; padding: 0.45rem 0.85rem;
        }
        .bank-side__all.is-on { background: var(--primary); color: #fff; }
        .bank-side__pair {
            display: flex; flex: 1; min-width: 0;
            border: 1px solid rgba(255,255,255,0.12); border-radius: 10px; overflow: hidden;
        }
        .bank-side__debit, .bank-side__credit { flex: 1; padding: 0.45rem 0.4rem; }
        .bank-side__debit { border-right: 1px solid rgba(255,255,255,0.1); }
        .bank-side__debit.is-on { color: #f87171; background: rgba(248, 113, 113, 0.12); }
        .bank-side__credit.is-on { color: #4ade80; background: rgba(74, 222, 128, 0.12); }
        .bank-amt-slider { position: relative; height: 28px; margin: 0 0.15rem; }
        .bank-amt-slider__track {
            position: absolute; left: 0; right: 0; top: 12px; height: 4px; border-radius: 999px;
        }
        .bank-amt-slider input[type="range"] {
            position: absolute; left: 0; top: 4px; width: 100%; height: 20px; margin: 0;
            background: none; pointer-events: none; -webkit-appearance: none; appearance: none;
        }
        .bank-amt-slider input[type="range"]::-webkit-slider-runnable-track {
            background: transparent; height: 4px;
        }
        .bank-amt-slider input[type="range"]::-moz-range-track {
            background: transparent; height: 4px; border: 0;
        }
        .bank-amt-slider input[type="range"]::-webkit-slider-thumb {
            -webkit-appearance: none; pointer-events: auto; cursor: pointer;
            width: 16px; height: 16px; border-radius: 50%;
            background: #e2e8f0; border: 2px solid var(--primary);
        }
        .bank-amt-slider input[type="range"]::-moz-range-thumb {
            pointer-events: auto; cursor: pointer;
            width: 16px; height: 16px; border-radius: 50%;
            background: #e2e8f0; border: 2px solid var(--primary);
        }
        .bank-amt-slider__scale {
            display: flex; justify-content: space-between;
            margin: 0.15rem 0 0.7rem;
            font-size: 0.68rem; color: var(--text-muted);
            font-variant-numeric: tabular-nums;
        }
        .bank-amt-fields {
            display: grid; grid-template-columns: 1fr 1fr 0.9fr; gap: 0.45rem;
            margin-bottom: 0.85rem;
        }
        .bank-amt-fields label { display: flex; flex-direction: column; gap: 0.2rem; min-width: 0; }
        .bank-amt-fields label span {
            font-size: 0.62rem; font-weight: 700; letter-spacing: 0.05em;
            text-transform: uppercase; color: var(--text-muted);
        }
        .bank-amt-fields input, .bank-amt-fields select {
            width: 100%; min-width: 0; height: 34px;
            border: 1px solid rgba(255,255,255,0.12); border-radius: 8px;
            background-color: #0f172a; color: var(--text-main);
            padding: 0 0.5rem; font-size: 0.8rem;
        }
        .bank-amt-fields select {
            color-scheme: dark;
            appearance: none; -webkit-appearance: none;
            padding-right: 1.5rem;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%2394a3b8' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M2 5l6 6 6-6'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 0.45rem center;
            background-size: 12px;
        }
        .bank-amt-fields select option {
            background-color: #0f172a;
            color: #f1f5f9;
        }
        .bank-amt__foot {
            display: flex; justify-content: flex-end; align-items: center; gap: 0.85rem;
            padding-top: 0.35rem; border-top: 1px solid rgba(255,255,255,0.06);
        }
        .bank-amt__cancel {
            border: 0; background: transparent; color: var(--text-muted);
            font-size: 0.8rem; font-weight: 650; cursor: pointer;
        }
        .bank-amt__cancel:hover { color: var(--text-main); }
        .bank-amt__apply {
            border: 0; border-radius: 999px; cursor: pointer;
            padding: 0.4rem 0.9rem;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: #fff;
            font-size: 0.8rem; font-weight: 650;
            box-shadow: 0 4px 14px rgba(59, 130, 246, 0.28);
        }
        .bank-amt__apply:hover { filter: brightness(1.12); }
        .bank-yn-search {
            display: flex; align-items: center; gap: 0.4rem;
            margin: 0 0 0.55rem;
            padding: 0.28rem 0.55rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.03);
        }
        .bank-yn-search i { color: var(--text-muted); font-size: 0.78rem; }
        .bank-yn-search input {
            flex: 1; min-width: 0; border: 0; background: transparent;
            color: var(--text-main); font-size: 0.8rem; outline: none;
        }
        .bank-yn-search input::placeholder { color: var(--text-muted); }

        .bank-ops-table > thead > tr.bank-ops-head,
        .bank-ops-table > tbody > tr.bank-ops-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) clamp(8.5rem, 11cqi, 13rem) minmax(30rem, 36rem) clamp(10rem, 12cqi, 15rem);
            align-items: stretch;
        }
        .bank-ops-table--select > thead > tr.bank-ops-head,
        .bank-ops-table--select > tbody > tr.bank-ops-row {
            grid-template-columns: 2.15rem minmax(0, 1fr) clamp(8.5rem, 11cqi, 13rem) minmax(30rem, 36rem) clamp(10rem, 12cqi, 15rem);
        }
        .bank-select-cell {
            display: flex !important;
            align-items: center;
            justify-content: center;
            padding: .35rem 0 !important;
        }
        .bank-select-cell--card { padding: .15rem 0 0 !important; }
        .bank-ops-ux .bank-select { justify-content: center; flex-shrink: 0; margin: 0; }
        .bank-ops-ux .bank-select input[type="checkbox"],
        .bank-select-cell--head input[type="checkbox"] {
            border-color: rgba(148,163,184,.48);
            box-shadow: none;
            margin: 0;
        }
        .bank-ops-table--select > tbody > tr.bank-ops-row:has(.bank-select input:checked) {
            background: rgba(168,85,247,.11);
            box-shadow: inset 3px 0 #c4b5fd;
        }
        .bank-ops-ux .cr-card:has(.bank-select input:checked) {
            box-shadow: inset 3px 0 #c4b5fd;
        }
        .bank-select-bar {
            position: sticky; top: .5rem; z-index: 45;
            display: flex; align-items: center; gap: .75rem;
            margin: 0 0 .75rem;
            padding: .65rem .85rem;
            border: 1px solid rgba(168, 85, 247, .32);
            border-radius: 12px;
            background: rgba(13, 18, 30, .92);
        }
        .bank-select-bar__copy { display: flex; flex-direction: column; gap: .1rem; min-width: 0; flex: 1; }
        .bank-select-bar__title { font-size: .92rem; font-weight: 650; }
        .bank-select-bar__hint { color: #fcd34d; font-size: .72rem; font-weight: 600; }
        .bank-select-bar__clear {
            border: 0; background: transparent; color: var(--text-muted);
            width: 2rem; height: 2rem; border-radius: 8px;
        }
        .bank-select-bar__clear:hover { color: var(--text-main); background: rgba(255, 255, 255, .06); }
        .bank-ops-table > thead > tr.bank-ops-head > th,
        .bank-ops-table > tbody > tr.bank-ops-row > td {
            display: block;
            width: auto !important;
            min-width: 0;
            padding: 0 !important;
            border: 0 !important;
            vertical-align: middle;
            position: relative;
        }
        .bank-ops-table > tbody > tr.bank-ops-row {
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        }
        .bank-ops-table > tbody > tr.bank-ops-row:hover {
            z-index: 4;
        }
        .bank-ops-table > tbody > tr.bank-ops-row:focus-within {
            z-index: 8;
        }
        .bank-zone--bank { --zone: 96, 165, 250; --zone-ink: #bfdbfe; }
        .bank-zone--sys { --zone: 129, 140, 248; --zone-ink: #c7d2fe; }
        .bank-zone--pnl { --zone: 245, 158, 11; --zone-ink: #fcd88a; }
        .bank-zone--docs { --zone: 168, 85, 247; --zone-ink: #e9d5ff; }
        .bank-zone__fade {
            position: absolute; inset: 0; pointer-events: none;
            background: linear-gradient(90deg, rgba(var(--zone), .075), rgba(var(--zone), .015));
            border-left: 1px solid rgba(var(--zone), .17);
        }
        .bank-zone__body {
            position: relative; z-index: 1;
            padding: .5rem var(--bank-zone-pad);
            min-width: 0;
            height: 100%;
            display: flex;
            align-items: flex-start;
        }
        .bank-zone--group .bank-zone__fade {
            background: linear-gradient(105deg, rgba(var(--zone), .21), rgba(var(--zone), .08));
            border-top: 2px solid rgba(var(--zone), .85);
            border-bottom: 1px solid rgba(var(--zone), .22);
        }
        .bank-zone--group:first-child .bank-zone__fade { border-top-left-radius: 12px; }
        .bank-zone--group:last-child .bank-zone__fade { border-top-right-radius: 12px; }
        .bank-zone-head {
            position: relative;
            display: flex; align-items: center; gap: .5rem;
            min-height: 42px; padding: .55rem var(--bank-zone-pad);
            font-size: .92rem; font-weight: 700; letter-spacing: -.015em;
            text-transform: none; color: var(--zone-ink);
        }
        .bank-zone-head i { font-size: 1rem; }
        .bank-zone-head__hint {
            font-size: .64rem; letter-spacing: .04em; margin-left: auto;
            border: 1px solid rgba(var(--zone), .35); padding: .05rem .35rem; border-radius: 5px;
        }
        .bank-ops-head--cols { border-bottom: 1px solid var(--glass-border); }
        .bank-zone__body--cols {
            min-height: 34px;
            padding-block: .25rem;
        }
        .bank-col-head-grid { align-items: center; }
        .bank-col-head {
            display: inline-flex; align-items: center; gap: 0.15rem; flex-wrap: wrap; min-width: 0;
        }
        .bank-col-head--amount {
            justify-content: center;
        }
        .bank-col-head--docs {
            display: flex; align-items: center; flex-wrap: wrap; gap: 0.15rem;
            width: 100%;
        }
        .bank-yn {
            display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;
            margin-bottom: 0.55rem;
        }
        .bank-yn__label {
            font-size: 0.68rem; font-weight: 650; letter-spacing: 0.04em;
            text-transform: uppercase; color: var(--text-muted); flex-shrink: 0;
        }
        .bank-yn__opts { display: inline-flex; gap: 0.2rem; flex-wrap: wrap; justify-content: flex-end; }
        .bank-yn__opts--start { display: flex; width: 100%; justify-content: flex-start; }
        .bank-yn__opt {
            appearance: none; border: 1px solid rgba(255,255,255,0.1);
            background: rgba(255,255,255,0.03); color: var(--text-muted);
            border-radius: 999px; padding: 0.12rem 0.5rem;
            font-size: 0.72rem; font-weight: 650; cursor: pointer; line-height: 1.3;
        }
        .bank-yn__opt:hover { color: var(--text-main); border-color: rgba(255,255,255,0.2); }
        .bank-yn__opt.is-on {
            color: #e9d5ff; border-color: rgba(168, 85, 247, 0.45);
            background: rgba(168, 85, 247, 0.16);
        }
        .bank-cost-pick { display: flex; flex-direction: column; gap: 0.45rem; margin-bottom: 0.65rem; }
        .bank-cost-pick__range { display: flex; align-items: flex-end; gap: 0.4rem; }
        .bank-cost-pick__range label { display: flex; flex-direction: column; gap: 0.15rem; flex: 1; min-width: 0; }
        .bank-cost-pick__range label span {
            font-size: 0.62rem; font-weight: 650; letter-spacing: 0.04em;
            text-transform: uppercase; color: var(--text-muted);
        }
        .bank-cost-pick__sources { display: flex; flex-wrap: wrap; gap: 0.25rem; }
        .bank-cost-list { max-height: 16rem; overflow: auto; }
        .bank-cost-row { width: 100%; text-align: left; }
        .bank-cost-row__main { display: flex; align-items: baseline; justify-content: space-between; gap: 0.6rem; }
        .bank-cost-row__name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .bank-cost-row__amt { flex-shrink: 0; font-size: 0.78rem; }
        .bank-cost-row__meta {
            display: flex; gap: 0.45rem; margin-top: 0.1rem;
            font-size: 0.68rem; color: var(--text-muted);
        }
        .bank-cost-row__src {
            color: #c4b5fd; font-weight: 650; letter-spacing: 0.02em;
        }
        .bank-col-sort,
        .bank-col-label {
            appearance: none; border: 0; background: transparent;
            color: #a9b6cb; font-size: .68rem; font-weight: 600;
            padding: .3rem .15rem; border-radius: 5px; cursor: pointer;
            letter-spacing: .005em; text-transform: none; white-space: nowrap;
            display: inline-flex; align-items: center; gap: 0.15rem;
            line-height: 1.2;
        }
        .bank-col-sort:hover,
        .bank-col-label:hover { color: var(--text-main); background: rgba(255, 255, 255, 0.06); }
        .bank-col-sort.is-on,
        .bank-col-filter.is-on {
            color: #e9d5ff; background: rgba(168, 85, 247, 0.14);
        }
        .bank-col-sort i,
        .bank-col-label i { font-size: 0.58rem; opacity: 0.85; }
        .bank-col-sort__idle { opacity: 0.35 !important; }
        .bank-col-label--static { cursor: default; }
        .bank-col-label--static:hover { background: transparent; color: var(--text-muted); }
        .bank-col-filter i { margin-left: 0.05rem; }

        .cr-row { transition: background 0.4s ease; }
        .cr-row--saved .bank-zone__body { outline: 1px solid rgba(34, 197, 94, 0.35); border-radius: 8px; }
        .bank-ops-row--irrelevant { opacity: 0.62; }
        .cr-card--irrelevant { opacity: 0.65; }

        .bank-bank-grid {
            display: grid;
            grid-template-columns: var(--bank-date-width) var(--bank-amount-width) 4.5rem minmax(56px, 1fr) 54px minmax(44px, .55fr) minmax(80px, 1.12fr) minmax(0, 1.4fr);
            gap: var(--bank-gutter);
            align-items: center;
            width: 100%;
            min-width: 0;
        }
        .bank-bank-parts {
            display: flex; align-items: center; justify-content: center; min-width: 0;
        }
        .bank-col-head--parts { justify-content: center; }
        .bank-split-parts {
            display: inline-flex; align-items: center; justify-content: center; min-width: 0;
        }
        .bank-split-parts__empty { font-size: .72rem; }
        .bank-split-cta { grid-column: 1 / -1; justify-self: start; }
        .bank-split-modal__hint {
            margin: -.35rem 0 .75rem; font-size: .74rem; color: var(--text-muted); line-height: 1.35;
        }
        .bank-split-modal__row {
            display: flex; align-items: center; gap: .55rem; margin-bottom: .35rem;
        }
        .bank-split-modal__n {
            width: 4.5rem !important; text-align: center; font-weight: 650;
            font-size: .95rem !important; padding: .45rem .5rem !important;
        }
        .bank-split-modal__presets { display: inline-flex; gap: .3rem; }
        .bank-split-modal__chip {
            min-width: 2.2rem; height: 2rem; border-radius: 8px;
            border: 1px solid rgba(148, 163, 184, .28); background: rgba(255,255,255,.04);
            color: var(--text-main); font-size: .78rem; font-weight: 650; cursor: pointer;
        }
        .bank-split-modal__chip:hover { border-color: rgba(96, 165, 250, .55); background: rgba(59, 130, 246, .12); }
        .bank-split-modal__modes { display: flex; flex-direction: column; gap: .4rem; margin: .85rem 0 .15rem; }
        .bank-split-modal__mode {
            display: flex; flex-direction: column; align-items: flex-start; gap: .12rem;
            width: 100%; text-align: left; cursor: pointer;
            padding: .55rem .65rem; border-radius: 10px;
            border: 1px solid rgba(148, 163, 184, .22);
            background: rgba(255, 255, 255, .03); color: var(--text-main);
        }
        .bank-split-modal__mode:hover { border-color: rgba(96, 165, 250, .45); background: rgba(59, 130, 246, .08); }
        .bank-split-modal__mode.is-on {
            border-color: rgba(59, 130, 246, .55); background: rgba(59, 130, 246, .14);
            box-shadow: 0 0 0 1px rgba(59, 130, 246, .18) inset;
        }
        .bank-split-modal__mode-title { font-size: .82rem; font-weight: 650; line-height: 1.25; }
        .bank-split-modal__mode-hint { font-size: .68rem; color: var(--text-muted); line-height: 1.3; }
        .bank-split-modal__start {
            margin-top: .75rem; padding-top: .65rem;
            border-top: 1px solid rgba(255, 255, 255, .08);
        }
        .bank-split-modal__start-label {
            margin-bottom: .4rem;
            font-size: .62rem; font-weight: 700; letter-spacing: .06em;
            text-transform: uppercase; color: var(--text-muted);
        }
        .bank-split-modal .bank-cal__yearbar { margin-bottom: .35rem; }
        .bank-split-modal .bank-cal__months { gap: .28rem; }
        .bank-split-modal .bank-cal__m { padding: .42rem 0; font-size: .78rem; }
        .bank-mark--other {
            display: inline-flex; align-items: center; justify-content: center;
            border-radius: 20%; border: 1px solid var(--glass-border);
            background: rgba(148, 163, 184, .1); color: #93c5fd; font-size: .72rem;
        }
        /* Ciemne tipy nad gęstą siatką — bez natywnego białego title. */
        .bank-ops-ux [data-tip]:not([data-tip=""])::after {
            white-space: pre-line;
            text-align: left;
            max-width: min(22rem, 72vw);
        }
        .bank-ops-ux :is(.bank-proposal__action, .bank-month-nav__csv, .bank-proposal-bulk)[data-tip]::after {
            left: auto; right: 0; transform: none;
        }
        @media (max-width: 767.98px) {
            /* Niewidoczne podpowiedzi przy krawędzi nie mogą poszerzać ekranu. */
            .bank-ops-ux [data-tip]:not(:hover, :focus-visible)::after { content: none; }
            .bank-ops-ux .bank-proposal__by[data-tip]::after { left: 0; transform: none; }
        }
        .bank-ops-table > tbody > tr.bank-ops-row:has([data-tip]:hover),
        .bank-ops-table > tbody > tr.bank-ops-row:has([data-tip]:focus-visible),
        .bank-ops-ux .cr-card:has([data-tip]:hover),
        .bank-ops-ux .cr-card:has([data-tip]:focus-visible) {
            z-index: 30;
        }
        .bank-zone__body:has([data-tip]:hover),
        .bank-zone__body:has([data-tip]:focus-visible),
        .bank-bank-grid:has([data-tip]:hover),
        .bank-bank-parts:has([data-tip]:hover) {
            overflow: visible;
            z-index: 31;
        }
        .bank-ops-ux .bank-split-badge[data-tip],
        .bank-ops-ux .bank-split-fork[data-tip],
        .bank-ops-ux .bank-doc-ico[data-tip],
        .bank-ops-ux .bank-cat-chip[data-tip],
        .bank-ops-ux .bank-concern-line[data-tip],
        .bank-ops-ux .bank-istotny[data-tip],
        .bank-ops-ux .bank-cal__leaf[data-tip],
        .bank-ops-ux .bank-child-index[data-tip],
        .bank-ops-ux .bank-child-share[data-tip],
        .bank-ops-ux .bank-child-remove[data-tip],
        .bank-ops-ux .bank-ctx__add[data-tip],
        .bank-ops-ux .bank-ctx-card__title[data-tip],
        .bank-ops-ux .bank-ctx-card__unlink[data-tip],
        .bank-ops-ux .bank-note-preview[data-tip],
        .bank-ops-ux .bank-bank-type[data-tip],
        .bank-ops-ux .bank-bank-source[data-tip],
        .bank-ops-ux .bank-bank-party[data-tip],
        .bank-ops-ux .bank-account-info[data-tip],
        .bank-ops-ux .bank-col-sort[data-tip],
        .bank-ops-ux .bank-col-filter[data-tip],
        .bank-ops-ux .bank-month-nav__btn[data-tip] {
            position: relative;
        }
        .bank-account-info { min-width: 0; }
        .bank-bank-co,
        .bank-bank-acct {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 0.74rem;
            line-height: 1.2;
        }
        .bank-bank-acct { margin-top: .15rem; font-size: 0.65rem; color: var(--text-muted); }
        .bank-bank-type,
        .bank-bank-party,
        .bank-bank-source {
            min-width: 0; overflow: visible;
            display: flex; align-items: center;
        }
        .bank-bank-grid .bank-bank-source { justify-content: center; }
        .bank-bank-party { flex-direction: column; align-items: stretch; }
        .bank-bank-type {
            display: inline-flex; align-items: center; gap: 0.28rem;
            max-width: 100%;
            font-size: 0.72rem; font-weight: 650; line-height: 1.15;
            color: var(--text-main);
        }
        .bank-bank-type i { font-size: 0.82rem; color: var(--text-muted); flex-shrink: 0; }
        .bank-bank-type span {
            min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .bank-bank-source__bank {
            display: block;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
            line-height: 1.2;
            font-size: 0.72rem;
        }
        .bank-bank-party__name {
            font-size: 0.74rem; line-height: 1.2;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .bank-bank-party__meta {
            margin-top: 0.08rem;
            font-size: 0.64rem; line-height: 1.25; color: var(--text-muted);
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .bank-bank-party__dot { margin: 0 0.2rem; }
        .bank-bank-amount {
            display: flex; flex-direction: column; align-items: flex-end; justify-content: center;
            width: 100%; min-width: 0; gap: .05rem;
        }
        .bank-bank-amount__val {
            font-size: .84rem; line-height: 1.25; overflow-wrap: anywhere;
            text-align: right;
            font-variant-numeric: tabular-nums;
            min-width: 0;
        }
        .bank-bank-amount__ccy {
            font-size: 0.68rem; color: var(--text-muted); font-weight: 500;
            letter-spacing: 0.02em;
            text-align: right;
            white-space: nowrap;
        }
        .bank-bank-title { position: relative; min-width: 0; }
        .bank-op-title { font-size: 0.84rem; line-height: 1.2; }
        .bank-ops-ux .bank-title-input {
            width: 100%; font-size: .77rem !important; font-weight: 550;
            padding: .22rem .3rem !important; text-overflow: ellipsis;
        }
        .bank-ops-ux .bank-title-input:not(:hover, :focus, .is-invalid) {
            border-color: transparent !important; background: transparent !important;
        }
        .bank-bank-title .bank-op-type { padding-left: .35rem; }
        .bank-op-type { margin-top: 0.08rem; font-size: 0.68rem; line-height: 1.2; }
        .bank-doc-checks {
            display: flex; flex-direction: column; gap: 0.4rem;
            margin-bottom: 0.55rem;
        }
        .bank-doc-check {
            display: grid; grid-template-columns: minmax(0, 1fr) auto auto;
            align-items: center; gap: 0.65rem;
            font-size: 0.78rem; color: var(--text-main);
        }
        .bank-doc-check__name { min-width: 0; }
        .bank-doc-check__opt {
            display: inline-flex; align-items: center; gap: 0.28rem;
            margin: 0; cursor: pointer;
            font-size: 0.72rem; color: var(--text-muted);
        }
        .bank-doc-check__opt input {
            width: 15px; height: 15px; margin: 0;
            accent-color: #a855f7; cursor: pointer;
        }
        .bank-doc-icons {
            position: relative;
            display: flex;
            width: 100%; min-width: 0;
            align-items: center;
            gap: 0.28rem;
            flex-wrap: wrap;
        }
        .bank-note-preview {
            flex: 0 0 100%; min-width: 0;
            display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2;
            overflow: hidden; overflow-wrap: anywhere; white-space: normal;
            text-align: left; padding: 0 0 0 .45rem;
            border: 0; border-left: 2px solid rgba(192, 132, 252, .6);
            background: none; color: #d6cee8; font-size: .72rem; line-height: 1.3;
        }
        .bank-note-preview:hover, .bank-note-preview:focus-visible {
            color: #fff; border-color: #d8b4fe;
        }
        .bank-doc-ico-wrap { position: relative; display: inline-flex; }
        .bank-doc-ico {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.18rem;
            height: 28px; padding: 0 .32rem;
            border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            background: rgba(255, 255, 255, 0.03);
            color: var(--text-muted);
            font-size: 0.66rem; font-weight: 700; letter-spacing: 0.02em;
            text-decoration: none; cursor: pointer; line-height: 1;
        }
        .bank-doc-ico i { font-size: 0.78rem; }
        .bank-doc-ico--note { width: 28px; padding: 0; }
        .bank-doc-ico.is-inherited { cursor: help; border-style: dashed; }
        .bank-doc-ico.is-on {
            color: #e9d5ff;
            border-color: rgba(168, 85, 247, 0.55);
            background: rgba(168, 85, 247, 0.2);
        }
        .bank-doc-ico:hover { color: var(--text-main); }
        .bank-doc-ico:disabled { cursor: default; opacity: 0.55; }
        .bank-doc-ico__count {
            font-size: 0.58rem; line-height: 1;
            padding: 0.05rem 0.22rem; border-radius: 999px;
            background: rgba(168, 85, 247, 0.35);
        }
        .bank-doc-ico__x {
            position: absolute; top: -5px; right: -5px;
            width: 14px; height: 14px; padding: 0;
            border: 0; border-radius: 999px;
            background: #1e293b; color: #fda4af;
            font-size: 0.68rem; line-height: 14px; text-align: center;
            opacity: 0; cursor: pointer;
        }
        .bank-doc-ico-wrap:hover .bank-doc-ico__x,
        .bank-doc-ico-wrap:focus-within .bank-doc-ico__x { opacity: 1; }
        .bank-note-pop {
            position: absolute; top: calc(100% + 0.35rem); right: 0; z-index: 12;
            width: min(18rem, 70vw);
            padding: 0.5rem 0.55rem;
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            background: rgba(13, 18, 30, 0.98);
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.45);
        }
        .bank-note-pop__label {
            margin-bottom: 0.3rem;
            font-size: 0.62rem; font-weight: 650; letter-spacing: 0.05em;
            text-transform: uppercase; color: var(--text-muted);
        }
        .bank-note-pop__input {
            width: 100%; min-height: 4.2rem; resize: vertical;
            border: 1px solid var(--glass-border);
            background: rgba(255, 255, 255, 0.03);
            color: var(--text-main);
            border-radius: 8px;
            padding: 0.35rem 0.45rem;
            font-size: 0.78rem;
        }
        .bank-detail-modal {
            position: fixed; inset: 0; z-index: 1060;
            display: flex; align-items: center; justify-content: center;
            padding: clamp(.45rem, 2vw, 1.25rem);
        }
        body:has(.bank-detail-modal) { overflow: hidden; }
        .bank-detail-modal__backdrop {
            position: absolute; inset: 0;
            background: rgba(2, 6, 16, .76);
        }
        .bank-detail-modal__card {
            position: relative; z-index: 1;
            width: min(75vw, 100%); min-width: 0;
            max-height: min(92dvh, 100%);
            display: flex; flex-direction: column;
            border: 1px solid rgba(164, 182, 233, .22);
            border-radius: 18px;
            background:
                linear-gradient(180deg, color-mix(in srgb, var(--primary) 8%, transparent), transparent 7rem),
                #0d1322;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.5);
        }
        .bank-detail-modal__head {
            display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;
            padding: .75rem clamp(.8rem, 2vw, 1.1rem);
            border-bottom: 1px solid var(--glass-border);
        }
        .bank-detail-modal__title {
            display: flex; align-items: center; gap: .55rem;
            font-size: .9rem; font-weight: 700; line-height: 1.25;
        }
        .bank-detail-modal__title i { color: #a7c6ff; }
        .bank-detail-modal__actions { display: flex; align-items: center; gap: 0.45rem; flex-shrink: 0; }
        .bank-detail-modal__match {
            display: inline-flex; align-items: center; gap: .35rem;
            max-width: min(18rem, 46vw);
            color: #fff; text-decoration: none; font-size: 0.76rem; font-weight: 650;
            padding: .4rem .7rem; border-radius: 9px; border: 0; cursor: pointer;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .bank-detail-modal__match:hover { filter: brightness(1.08); color: #fff; }
        .bank-detail-modal__close {
            border: 1px solid var(--glass-border); background: transparent; color: var(--text-muted);
            display: grid; place-items: center; width: 2.05rem; height: 2.05rem; border-radius: 9px;
        }
        .bank-detail-modal__close:hover { color: var(--text-main); }
        .bank-detail-modal__body {
            overflow: auto; overscroll-behavior: contain;
            padding: clamp(.7rem, 2vw, 1rem);
        }
        .bank-note-modal {
            position: fixed; inset: 0; z-index: 1200;
            display: flex; align-items: center; justify-content: center;
            padding: 1.25rem;
        }
        .bank-note-modal__backdrop {
            position: absolute; inset: 0;
            background: rgba(2, 6, 16, 0.62);
        }
        .bank-note-modal__card {
            position: relative; z-index: 1;
            width: min(36rem, 100%);
            padding: 1rem 1.05rem 0.85rem;
            border: 1px solid var(--glass-border);
            border-radius: 16px;
            background: rgba(13, 18, 30, 0.98);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.5);
        }
        .bank-note-modal__head {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 0.65rem;
            font-size: 0.95rem; font-weight: 650;
        }
        .bank-note-modal__close {
            border: 0; background: transparent; color: var(--text-muted);
            font-size: 1.25rem; line-height: 1; cursor: pointer; padding: 0 0.2rem;
        }
        .bank-note-modal__close:hover { color: var(--text-main); }
        .bank-note-modal__input {
            width: 100%; min-height: 11rem; resize: vertical;
            border: 1px solid var(--glass-border);
            background: rgba(255, 255, 255, 0.04);
            color: var(--text-main);
            border-radius: 12px;
            padding: 0.75rem 0.85rem;
            font-size: 0.95rem; line-height: 1.45;
        }
        .bank-note-modal__input:focus {
            outline: none;
            border-color: rgba(168, 85, 247, 0.55);
        }
        .bank-note-modal__foot {
            display: flex; justify-content: flex-end; margin-top: 0.7rem;
        }
        .bank-note-modal__done {
            border: 0; border-radius: 999px; cursor: pointer;
            padding: 0.4rem 0.9rem;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: #fff; font-size: 0.8rem; font-weight: 650;
        }
        .bank-doc-pop { display: flex; flex-direction: column; gap: 0.25rem; width: min(16rem, 70vw); }
        .bank-doc-pop__row { display: flex; align-items: center; justify-content: space-between; gap: 0.35rem; min-width: 0; }
        .bank-doc-pop__link {
            min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
            color: var(--text-main); font-size: 0.75rem; text-decoration: none;
        }
        .bank-doc-pop__add {
            align-self: flex-start;
            border: 0; background: transparent; color: #d8b4fe;
            font-size: 0.72rem; padding: 0.15rem 0; cursor: pointer;
        }

        .bank-split-fork {
            width: 28px; height: 28px;
            display: inline-flex; align-items: center; justify-content: center;
            border: 1px solid rgba(96, 165, 250, .3);
            border-radius: 8px;
            background: transparent;
            color: #93c5fd;
            opacity: .8;
            padding: 0; line-height: 1;
            cursor: pointer;
            transition: opacity 0.15s ease, background 0.15s ease, border-color 0.15s ease;
        }
        .bank-ops-row:hover .bank-split-fork, .bank-split-fork:focus-visible {
            opacity: 1;
            background: rgba(59, 130, 246, .16);
            border-color: rgba(96, 165, 250, .55);
        }
        .bank-split-badge {
            display: inline-flex; align-items: center; gap: 0.15rem;
            border: 1px solid rgba(96, 165, 250, .45);
            background: rgba(59, 130, 246, .16);
            color: #bfdbfe; border-radius: 8px;
            font-size: 0.68rem; font-weight: 700;
            padding: .35rem .55rem; min-height: 28px; line-height: 1.2;
            cursor: pointer; white-space: nowrap;
            max-width: 100%;
            transition: background .15s ease, border-color .15s ease, color .15s ease;
        }
        .bank-split-badge:hover, .bank-split-badge:focus-visible {
            background: rgba(59, 130, 246, .24);
            border-color: rgba(96, 165, 250, .65);
            color: #fff;
        }
        .bank-split-badge:disabled { cursor: default; opacity: 0.85; }
        .bank-split-badge__caret { font-size: 0.58rem; opacity: 0.85; }
        .bank-split-badge--ctx {
            gap: .35rem;
            font-size: .7rem;
            max-width: min(100%, 16rem);
        }
        .bank-split-badge--ctx svg { width: 12px; height: 12px; flex-shrink: 0; opacity: .9; }
        .bank-ctx .bank-split-badge--ctx { margin-bottom: .35rem; }

        .bank-pnl-stack {
            display: grid;
            grid-template-columns: minmax(7.25rem, 9.5rem) minmax(0, 1fr) 48px 60px;
            gap: clamp(8px, .8cqi, 12px);
            align-items: start;
            width: 100%;
            min-width: 0;
        }
        .bank-pnl-mpk { display: flex; align-items: stretch; justify-content: stretch; min-width: 0; }
        .bank-mpk-chip {
            display: flex; align-items: center; width: 100%; min-width: 0; min-height: 42px;
            border: 1px solid rgba(129, 140, 248, 0.32);
            background: rgba(129, 140, 248, 0.1);
            color: var(--text-main); border-radius: 10px;
            padding: .28rem .5rem; font-size: .74rem; font-weight: 600; line-height: 1.2;
            text-align: left; cursor: pointer;
        }
        .bank-mpk-chip__value {
            display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3;
            max-width: 100%; overflow: hidden; overflow-wrap: anywhere; word-break: normal;
        }
        .bank-mpk-chip--empty {
            border-style: dashed; border-color: rgba(96, 165, 250, 0.45);
            background: transparent; color: #93c5fd;
        }
        .bank-mpk-chip--readonly { cursor: default; }
        .bank-pnl-cat { display: flex; flex-direction: column; gap: 0.15rem; align-items: flex-start; min-width: 0; }
        .bank-cat-chip {
            display: inline-flex; flex-direction: column; align-items: flex-start; gap: 0.02rem;
            width: auto; max-width: 100%; text-align: left;
            padding: 0.28rem 0.55rem; border-radius: 10px;
            border: 1px solid rgba(245, 158, 11, 0.35);
            background: rgba(245, 158, 11, 0.1);
            color: var(--text-main); font-size: 0.74rem; font-weight: 600;
            cursor: pointer; line-height: 1.15;
        }
        .bank-cat-chip--empty {
            border-style: dashed; border-color: rgba(96, 165, 250, 0.45);
            background: transparent; color: #93c5fd;
            flex-direction: row; padding: .28rem .35rem;
        }
        .bank-cat-chip--readonly { cursor: default; }
        .bank-cat-chip__group { font-size: 0.58rem; text-transform: uppercase; letter-spacing: 0.05em; color: #fbbf24; }
        .bank-cat-chip__leaf {
            font-size: 0.74rem; line-height: 1.15; max-width: 100%;
            display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 1;
            overflow: hidden; word-break: break-word;
        }
        .bank-concern-line {
            border: 0; background: transparent; padding: 0; text-align: left;
            font-size: 0.68rem; color: var(--text-muted); cursor: pointer; line-height: 1.2;
            max-width: 100%;
            display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 1;
            overflow: hidden; word-break: break-word;
        }
        .bank-concern-line:hover { color: #93c5fd; }
        .bank-concern-line--readonly { cursor: default; }
        .concern-tags { display: flex; flex-wrap: wrap; gap: .22rem; align-items: center; max-width: 100%; }
        .concern-tag {
            display: inline-flex; align-items: center; gap: .12rem;
            max-width: 100%; padding: .08rem .38rem; border-radius: 999px;
            font-size: .66rem; line-height: 1.2; color: #fde68a;
            background: rgba(245, 158, 11, .14); border: 1px solid rgba(245, 158, 11, .28);
        }
        .concern-tag__link { color: inherit; text-decoration: none; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 9.5rem; }
        .concern-tag__link:hover { color: #fef3c7; }
        .concern-tag__x {
            border: 0; background: transparent; color: #fcd34d; padding: 0; line-height: 1;
            font-size: .78rem; cursor: pointer;
        }
        .concern-tag--add {
            cursor: pointer; color: var(--text-muted); background: transparent;
            border-style: dashed; border-color: rgba(148, 163, 184, 0.35);
        }
        .concern-tag--add:hover {
            color: #93c5fd; border-color: rgba(96, 165, 250, 0.5);
            background: rgba(96, 165, 250, 0.08);
        }
        .bank-pnl-period, .bank-pnl-flag {
            display: flex; align-items: center; justify-content: center; min-width: 0;
            align-self: center; min-height: 42px;
        }
        .bank-pnl-period { min-width: 48px; }
        .bank-pnl-cat .concern-tags { width: 100%; }
        .bank-pnl-cat .concern-tag { max-width: 100%; }
        .bank-pnl-cat .concern-tag__link {
            max-width: calc(100% - 1.1rem); white-space: normal; overflow: visible;
            text-overflow: unset; overflow-wrap: anywhere;
        }
        .bank-pnl-stack .bank-col-head:not(:first-child) { justify-content: center; }
        .bank-ops-row--parent .bank-pnl-period { visibility: hidden; }
        .bank-cal { position: relative; }
        .bank-cal__leaf {
            box-sizing: border-box; flex-shrink: 0;
            width: 46px; height: 42px; padding: 0; border-radius: 8px;
            overflow: visible; cursor: pointer;
            display: flex; flex-direction: column;
            border: 1px solid rgba(148, 163, 184, .24);
            background: rgba(148, 163, 184, .05);
        }
        .bank-cal__leaf .bank-cal__year,
        .bank-cal__leaf .bank-cal__month { border-radius: 0; }
        .bank-cal__leaf .bank-cal__year { border-radius: 8px 8px 0 0; overflow: hidden; }
        .bank-cal__leaf .bank-cal__month { border-radius: 0 0 8px 8px; overflow: hidden; }
        .bank-cal__leaf:disabled { cursor: default; }
        button.bank-cal__leaf:is(:hover, :focus-visible, [aria-expanded="true"]):enabled {
            border-color: rgba(147, 197, 253, .65);
            background: rgba(59, 130, 246, .12);
        }
        .bank-cal__year {
            height: 16px; line-height: 16px;
            background: rgba(148, 163, 184, .1); color: #b5c1d4;
            text-align: center;
            font-size: .62rem; font-weight: 600; letter-spacing: .03em;
        }
        .bank-cal__month {
            flex: 1; display: flex; align-items: center; justify-content: center;
            color: #dbe3ef; font-size: .78rem; font-weight: 600; letter-spacing: .01em;
        }
        .bank-operation-date.bank-cal__leaf {
            flex-shrink: 0; cursor: default; justify-self: center;
        }
        .bank-operation-date .bank-cal__year {
            text-transform: uppercase; letter-spacing: .06em;
        }
        .bank-operation-date .bank-cal__month {
            font-size: .92rem; font-variant-numeric: tabular-nums;
        }
        .bank-cal-modal {
            position: fixed; inset: 0; z-index: 1200;
            display: flex; align-items: center; justify-content: center;
            padding: 1.25rem;
        }
        .bank-cal-modal__backdrop {
            position: absolute; inset: 0;
            background: rgba(2, 6, 16, 0.62);
        }
        .bank-cal-modal__card {
            position: relative; z-index: 1;
            width: min(22rem, 100%);
            padding: 1.05rem 1.1rem 0.85rem;
            border: 1px solid var(--glass-border); border-radius: 16px;
            background: rgba(13, 18, 30, 0.98);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.5);
        }
        .bank-cal__title {
            font-size: 0.95rem; font-weight: 650; color: var(--text-main);
            margin-bottom: 0.75rem;
        }
        .bank-cal__yearbar {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 0.45rem;
        }
        .bank-cal__yearval { font-size: 1.05rem; font-weight: 650; }
        .bank-cal__nav {
            width: 32px; height: 32px; border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            background: transparent; color: var(--text-main);
            cursor: pointer; line-height: 1; font-size: 1rem;
        }
        .bank-cal__nav:hover { background: rgba(255, 255, 255, 0.06); }
        .bank-cal__months {
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.35rem;
        }
        .bank-cal__m {
            border: 0; background: transparent; color: var(--text-main);
            border-radius: 10px; padding: 0.55rem 0;
            font-size: 0.84rem; font-weight: 650; cursor: pointer;
        }
        .bank-cal__m:hover { background: rgba(255, 255, 255, 0.06); }
        .bank-cal__m.is-on { background: var(--primary); color: #fff; }
        .bank-cal__m.is-on:hover { background: #2563eb; }
        .bank-cal__foot {
            display: flex; align-items: center; justify-content: space-between;
            margin-top: 0.55rem; gap: 0.5rem;
        }
        .bank-cal__ghost, .bank-cal__apply {
            border: 0; background: transparent; cursor: pointer;
            font-size: 0.72rem; font-weight: 650; padding: 0.2rem 0;
        }
        .bank-cal__ghost { color: var(--text-muted); }
        .bank-cal__ghost:hover { color: var(--text-main); }
        .bank-cal__apply { color: #93c5fd; }
        .bank-cal__apply:hover { color: #bfdbfe; }
        .bank-istotny {
            display: inline-flex; align-items: center; gap: 0.35rem;
            border: 0; background: transparent; padding: 0; color: var(--text-muted);
            cursor: pointer; font-size: 0.68rem;
        }
        .bank-istotny__label { letter-spacing: 0.02em; }
        .bank-istotny:disabled { cursor: default; opacity: 0.75; }

        .bank-docs-stack {
            display: grid;
            grid-template-columns: 96px minmax(0, 1fr);
            gap: 12px;
            align-items: center;
            width: 100%;
            min-width: 0;
        }
        .bank-docs-stack:not(:has(.bank-note-input)) {
            grid-template-columns: minmax(0, 1fr);
        }
        .bank-docs-files { display: flex; flex-direction: column; gap: 0.12rem; min-width: 0; width: 96px; }
        .bank-note-input { width: 100%; min-width: 0; font-size: 0.78rem; }
        .bank-docs { display: flex; flex-direction: column; gap: 0.1rem; min-width: 0; }
        .bank-docs__item { display: flex; align-items: center; gap: 0.25rem; min-width: 0; }
        .bank-docs__unlink, .bank-ctx-card__unlink {
            flex: 0 0 auto;
            border: 0; background: transparent; color: var(--text-muted);
            padding: 0.1rem 0.25rem; line-height: 1; border-radius: 6px;
        }
        .bank-docs__unlink:hover, .bank-ctx-card__unlink:hover { color: #fca5a5; background: rgba(248, 113, 113, 0.12); }
        .bank-docs__add, .bank-ctx__add {
            display: inline-flex; align-items: center; gap: 0.2rem;
            border: 1px dashed rgba(148, 163, 184, 0.35);
            background: transparent; color: var(--text-muted);
            font-size: 0.72rem; padding: 0.25rem 0.5rem; border-radius: 10px;
            width: fit-content;
        }
        .bank-docs__add:hover, .bank-ctx__add:hover {
            color: var(--text-main); border-color: rgba(96, 165, 250, 0.55);
        }
        .bank-ctx-card__row {
            display: flex; align-items: center; justify-content: space-between; gap: 0.35rem;
            min-width: 0;
        }
        .bank-docs__link, .bank-docs__add,
        .cr-invoice__link, .cr-invoice__add {
            display: inline-flex; align-items: center; gap: 0.3rem;
            min-width: 0; color: var(--text-muted); font-size: 0.78rem;
            text-decoration: none; cursor: pointer;
        }
        .bank-docs__link:hover, .bank-docs__add:hover,
        .cr-invoice__link:hover, .cr-invoice__add:hover { color: var(--text-main); }
        .bank-docs__name, .cr-invoice__name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cr-invoice { display: flex; align-items: center; gap: 0.35rem; min-width: 0; }
        .cr-invoice__remove {
            flex: 0 0 auto; border: 0; background: transparent; color: var(--text-muted);
            padding: 0 0.15rem; line-height: 1; font-size: 0.7rem;
        }
        .cr-invoice__remove:hover { color: #f87171; }
        .cr-inline {
            border: 1px solid transparent; background: transparent; color: var(--text-main);
            padding: 0.25rem 0.4rem; border-radius: 8px; box-shadow: none;
        }
        .cr-inline:hover:not(:disabled), .cr-inline:focus {
            border-color: rgba(96, 165, 250, 0.4); background: rgba(255, 255, 255, 0.04); outline: none;
        }
        .cr-inline:disabled { opacity: 0.7; }

        .bank-ctx { display: flex; flex-direction: column; gap: 0.4rem; min-width: 0; width: 100%; }
        .bank-ctx-card {
            padding: 0.35rem 0.55rem;
            border-radius: 10px;
            border: 1px solid rgba(129, 140, 248, .28);
            background: rgba(129, 140, 248, .08);
            min-width: 0;
            width: 100%;
        }
        .bank-ctx-card__tag {
            min-width: 0; flex: 1 1 auto;
            font-size: 0.58rem; font-weight: 700; letter-spacing: 0.06em;
            text-transform: uppercase; color: #c7d2fe;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .bank-ctx-card__title {
            display: block; margin-top: 0.12rem;
            font-size: 0.8rem; font-weight: 600; color: var(--text-main);
            text-decoration: none; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        a.bank-ctx-card__title:hover { color: #e0e7ff; }
        .bank-ctx-card__meta {
            margin-top: 0.12rem; font-size: 0.68rem; color: var(--text-muted);
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }

        /* Edi — ten sam sygnał na brzegu wiersza, w kontekście i w dokumentach. */
        .bank-ops-row:has(.bank-proposal) > .bank-zone--bank > .bank-zone__fade,
        .bank-ops-ux .cr-card:has(.bank-proposal) {
            box-shadow: inset 3px 0 var(--edi-ink);
        }
        .bank-proposal {
            container: proposal / inline-size;
            position: relative; min-width: 0; width: 100%;
            border: 1px solid var(--edi-edge); border-radius: 11px;
            padding: .32rem .45rem .42rem;
            background: linear-gradient(125deg, var(--edi-wash), transparent 95%), var(--bg-input);
        }
        .bank-proposal:is(:hover, :focus-within), .bank-proposal-bulk:hover {
            border-color: var(--edi-ink);
        }
        .bank-proposal[data-ksef-tx]:is(:hover, :focus-within) {
            border-color: color-mix(in srgb, var(--accent) 70%, var(--text-main));
        }
        .bank-proposal__head, .bank-proposal__by, .bank-proposal__actions, .bank-proposal__meta {
            display: flex; align-items: center; gap: .22rem;
        }
        .bank-proposal__head, .bank-proposal__meta { justify-content: space-between; flex-wrap: wrap; }
        .bank-proposal__by {
            position: relative; cursor: help; color: var(--edi-ink);
            font-weight: 700; font-size: .69rem;
        }
        .bank-ops-ux .bank-proposal__by > span, .bank-ops-ux .bank-proposal__action i { color: inherit; }
        .bank-edi-face { display: block; width: 28px; height: 19px; overflow: hidden; line-height: 0; }
        .bank-proposal__short { display: none; }
        .bank-proposal__action {
            position: relative; display: grid; place-items: center;
            width: 1.65rem; height: 1.65rem; border-radius: 7px; padding: 0;
            font-size: .83rem; line-height: 1;
            color: var(--text-main); background: var(--bg-input); border: 1px solid var(--glass-border);
        }
        .bank-proposal__action--accept {
            color: var(--edi-ink); background: var(--edi-wash); border-color: var(--edi-edge);
            font-size: 1rem;
        }
        .bank-proposal__action--accept:hover { color: var(--bg-body); background: var(--edi-ink); }
        .bank-proposal__action--reject:hover { color: #fca5a5; border-color: var(--danger); }
        .bank-proposal__action:disabled, .bank-proposal-bulk:disabled { opacity: .6; cursor: wait; }
        .bank-proposal :focus-visible, .bank-proposal-bulk:focus-visible {
            outline: 2px solid var(--edi-ink); outline-offset: 2px;
        }
        .bank-ops-ux .bank-proposal__title {
            position: relative; display: block; margin: .22rem 0 .26rem;
            font-size: .8rem; line-height: 1.28; font-weight: 650;
            color: var(--text-main); text-decoration: none; white-space: normal; overflow-wrap: anywhere;
        }
        .bank-ops-ux .bank-proposal__title:hover { color: var(--edi-ink); text-decoration: underline; }
        .bank-proposal__meta {
            color: var(--text-main); font-size: .68rem; line-height: 1.4;
            white-space: nowrap; gap: .15rem .3rem;
        }
        .bank-proposal__code {
            border-radius: 5px; padding: .05rem .25rem; font-weight: 700;
            color: var(--edi-ink); background: var(--edi-wash);
            white-space: normal; overflow-wrap: anywhere;
        }
        .bank-proposal__code i { font-size: .55rem; }

        /* Złoto = propozycja Ediego, fiolet = dokument z kolumny Faktury. */
        .bank-ksef-jump {
            position: relative; display: flex; align-items: center; gap: .36rem;
            border: 1px solid var(--edi-edge); border-radius: 9px;
            color: var(--edi-ink); background: var(--edi-wash); line-height: 1.25;
            font-size: .8rem; font-weight: 700; padding: .38rem .6rem;
        }
        .bank-ksef-jump--page strong, .bank-ops-ux .bank-ksef-stamp {
            background: var(--edi-ink); color: var(--bg-body);
            border-radius: 5px; padding: .12rem .32rem;
        }
        .bank-ksef-jump--row {
            margin-top: .3rem; max-width: 100%; width: fit-content; padding: .25rem .35rem;
            font-size: .7rem; gap: .2rem; border-radius: 6px;
        }
        .bank-ksef-jump--row span {
            min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis;
            font-weight: 500; color: var(--text-main);
        }
        .bank-ops-ux :is(.bank-ksef-jump, .bank-ksef-stamp) i { color: inherit; }
        .bank-ksef-jump:hover { border-color: var(--edi-ink); }
        .bank-ksef-jump:focus-visible { outline: 2px solid var(--edi-ink); outline-offset: 3px; }
        .bank-proposal[data-ksef-tx]:focus {
            box-shadow: 0 0 0 2px var(--bg-body), 0 0 0 4px var(--edi-edge);
        }
        @media (prefers-reduced-motion: no-preference) {
            .bank-proposal[data-ksef-tx].is-landed {
                animation: ksef-land .7s ease;
            }
            .bank-proposal[data-ksef-tx].is-landed .bank-ksef-document .font-mono {
                background: linear-gradient(var(--accent), var(--accent)) no-repeat 0 100% / 0 2px;
                animation: ksef-read .55s ease forwards;
            }
        }
        @keyframes ksef-land {
            0% { box-shadow: inset 0 0 0 0 transparent; }
            40% { box-shadow: inset 0 0 0 2px var(--accent); }
            100% { box-shadow: inset 0 0 0 0 transparent; }
        }
        @keyframes ksef-read { to { background-size: 100% 2px; } }
        .bank-proposal[data-ksef-tx] {
            border-color: var(--edi-ink);
            background: linear-gradient(125deg, color-mix(in srgb, var(--accent) 20%, transparent), transparent),
                        var(--bg-input);
        }
        .bank-ops-ux .bank-ksef-document {
            display: flex; flex-wrap: wrap; gap: .25rem .38rem; align-items: center;
            font-size: .85rem; margin-block: .32rem;
        }
        .bank-ksef-stamp {
            display: inline-flex; align-items: center; gap: .2rem;
            font-size: .72rem; font-weight: 750;
        }
        .bank-ksef-document > i { color: var(--edi-ink); font-size: .68rem; }
        .bank-ksef-seller {
            font-size: .74rem; line-height: 1.3; margin-bottom: .4rem;
            color: var(--zone-ink, var(--text-main)); overflow-wrap: anywhere; white-space: normal;
        }
        .bank-proposal[data-ksef-tx] .bank-proposal__meta { font-size: .72rem; }
        @container operations (1180px < width < 1550px) {
            .bank-ksef-jump--row span { display: none; }
        }
        @container proposal (max-width: 11.5rem) {
            .bank-ops-ux .bank-ksef-document {
                display: grid; grid-template-columns: 1fr auto; justify-items: start;
                font-size: .78rem;
            }
            .bank-ksef-document > i { grid-area: 1 / 2; }
            .bank-ksef-document .font-mono { grid-column: 1 / -1; }
            .bank-ksef-seller { font-size: .7rem; }
            .bank-proposal[data-ksef-tx] .bank-proposal__meta { font-size: .66rem; }
        }
        @container proposal (max-width: 9.35rem) {
            .bank-proposal__by { font-size: .64rem; gap: .12rem; }
            .bank-edi-face { width: 22px; height: 16px; }
            .bank-edi-face .ac-bot { width: 22px; }
            .bank-proposal__actions { gap: .12rem; }
        }
        @container proposal (max-width: 8.45rem) {
            .bank-proposal__label { display: none; }
            .bank-proposal__short { display: inline; }
        }
        @media (max-width: 767.98px), (pointer: coarse) {
            .bank-proposal__action { width: 2.25rem; height: 2.25rem; }
            .bank-ksef-jump { min-height: 2.25rem; }
        }

        .bank-pnl-band {
            border: 1px solid rgba(245, 158, 11, 0.28);
            background: rgba(245, 158, 11, 0.08);
            border-radius: 12px;
            padding: 0.55rem 0.65rem;
        }
        .bank-pnl-band__label {
            font-size: 0.62rem; font-weight: 700; letter-spacing: 0.07em;
            text-transform: uppercase; color: #fbbf24; margin-bottom: 0.35rem;
        }
        .bank-sys-band {
            border: 1px solid rgba(129, 140, 248, .28);
            background: rgba(129, 140, 248, .06);
            border-radius: 12px;
            padding: 0.55rem 0.65rem;
        }
        .bank-pnl-band__label--sys { color: #c7d2fe; }
        .bank-pnl-band__label--docs { color: #e9d5ff; }

        .cr-toggle {
            width: 1.85rem; height: 1.05rem;
            border-radius: 999px;
            border: 1px solid var(--glass-border);
            background: rgba(255, 255, 255, 0.08);
            position: relative;
            padding: 0;
            transition: background 0.15s ease, border-color 0.15s ease;
            flex: 0 0 auto;
        }
        .cr-toggle::after {
            content: '';
            position: absolute; top: 2px; left: 2px;
            width: calc(1.05rem - 6px); height: calc(1.05rem - 6px);
            border-radius: 50%;
            background: var(--text-muted);
            transition: transform 0.15s ease, background 0.15s ease;
        }
        .cr-toggle--on { background: rgba(34, 197, 94, 0.25); border-color: rgba(34, 197, 94, 0.5); }
        .cr-toggle--on::after { transform: translateX(0.78rem); background: #22c55e; }
        .cr-toggle:disabled { cursor: default; opacity: 0.7; }

        .cr-manual-hint {
            font-size: 0.62rem; letter-spacing: 0.04em; text-transform: uppercase;
            color: var(--text-muted); padding-left: 0.35rem; margin-top: 0.1rem;
        }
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
        .cr-link { color: var(--primary); text-decoration: none; }
        .cr-link:hover { color: var(--accent); }

        .cr-inline-error { display: block; color: #f87171; font-size: 0.7rem; margin-top: 0.15rem; }

        .bank-parent-pnl {
            display: inline-flex; align-items: center; gap: .35rem;
            border: 0; background: transparent; padding: .25rem 0;
            color: #bfdbfe; font-size: .76rem; font-weight: 600;
        }
        .bank-parent-pnl:hover { color: #fff; }
        .bank-ops-row--parent .bank-pnl-cat {
            display: flex; flex-direction: column; align-items: flex-start; gap: 0.28rem;
        }
        .bank-cat-chip--shared {
            border-style: dashed;
            border-color: rgba(96, 165, 250, 0.42);
        }
        .bank-ops-row--parent .bank-zone--bank .bank-zone__fade,
        .bank-zone--foot {
            box-shadow: inset 3px 0 0 rgba(96, 165, 250, .8);
        }
        /* Podpozycje domyślnie wyciszone — pełny akcent tylko na hover / edycji. */
        .bank-ops-row--child {
            transition: opacity 0.16s ease, filter 0.16s ease;
        }
        @media (prefers-reduced-motion: no-preference) {
            .bank-ops-row--child.is-split-revealing > .bank-zone .bank-zone__body,
            .bank-ops-row--split-foot.is-split-revealing .bank-split-foot,
            .bank-card-children.is-split-revealing > .bank-card-child {
                animation: bank-split-reveal .22s ease-out both;
            }
            .bank-ops-row--child.is-split-revealing > .bank-zone--sys .bank-zone__body { animation-delay: .04s; }
            .bank-ops-row--child.is-split-revealing > .bank-zone--pnl .bank-zone__body { animation-delay: .08s; }
            .bank-ops-row--child.is-split-revealing > .bank-zone--docs .bank-zone__body { animation-delay: .12s; }
            .bank-card-children.is-split-revealing > .bank-card-child:nth-child(2) { animation-delay: .05s; }
            .bank-card-children.is-split-revealing > .bank-card-child:nth-child(3) { animation-delay: .1s; }
            .bank-card-children.is-split-revealing > .bank-card-child:nth-child(n+4) { animation-delay: .14s; }
            @keyframes bank-split-reveal {
                from { opacity: 0; transform: translateY(-0.35rem); }
                to { opacity: 1; transform: none; }
            }
        }
        .bank-ops-row--child .bank-zone__fade {
            background: rgba(6, 12, 30, .22);
        }
        .bank-ops-row--child .bank-zone__body { padding-block: .75rem; }
        .bank-ops-row--child .bank-zone--bank .bank-zone__fade {
            background: linear-gradient(90deg, rgba(59, 130, 246, .05), rgba(6, 12, 30, .22));
            box-shadow: inset 3px 0 0 rgba(96, 165, 250, .32);
        }
        .bank-ops-row--child .bank-zone--bank .bank-zone__fade::after {
            content: ''; position: absolute; top: 0; bottom: 0;
            left: calc(var(--bank-zone-pad) + var(--bank-date-width) / 2 - 1px);
            border-left: 1px solid rgba(96, 165, 250, .22);
        }
        .bank-ops-row--child-last .bank-zone--bank .bank-zone__fade::after { bottom: 50%; }
        .bank-ops-row--child .bank-child-index {
            border-color: rgba(65, 106, 161, .42);
            background: rgba(23, 42, 72, .48);
            color: rgba(191, 219, 254, .68);
        }
        .bank-ops-row--child .bank-child-share {
            color: rgba(181, 199, 228, .62);
        }
        .bank-ops-row--child .bank-child-share::after {
            background: linear-gradient(90deg, rgba(134, 175, 232, .48) var(--share), rgba(148, 163, 184, .12) var(--share));
        }
        .bank-ops-row--child:hover .bank-zone--bank .bank-zone__fade,
        .bank-ops-row--child:focus-within .bank-zone--bank .bank-zone__fade {
            background: linear-gradient(90deg, rgba(59, 130, 246, .14), rgba(6, 12, 30, .4));
            box-shadow: inset 3px 0 0 rgba(96, 165, 250, .88);
        }
        .bank-ops-row--child:hover .bank-zone--bank .bank-zone__fade::after,
        .bank-ops-row--child:focus-within .bank-zone--bank .bank-zone__fade::after {
            border-left-color: rgba(96, 165, 250, .48);
        }
        .bank-ops-row--child:hover .bank-child-index,
        .bank-ops-row--child:focus-within .bank-child-index {
            border-color: #416aa1; background: #172a48; color: #bfdbfe;
        }
        .bank-ops-row--child:hover .bank-child-share,
        .bank-ops-row--child:focus-within .bank-child-share {
            color: #b5c7e4;
        }
        .bank-ops-row--child:hover .bank-child-share::after,
        .bank-ops-row--child:focus-within .bank-child-share::after {
            background: linear-gradient(90deg, #86afe8 var(--share), rgba(148, 163, 184, .2) var(--share));
        }
        .bank-ops-table:has(.bank-ops-row--child:focus-within) .bank-ops-row--child:not(:focus-within) {
            opacity: 0.46;
            filter: saturate(0.55);
        }
        .bank-ops-table:has(.bank-ops-row--child:focus-within) .bank-ops-row--child:focus-within {
            opacity: 1;
            filter: none;
            z-index: 6;
        }
        .bank-child-fields {
            display: grid; align-items: center; width: 100%; min-width: 0;
            grid-template-columns: var(--bank-date-width) max(9.5rem, var(--bank-amount-width)) 3.5rem minmax(0, 1fr) auto;
            gap: .5rem var(--bank-split-gap);
        }
        .bank-child-name, .bank-child-label { grid-column: 4; }
        .bank-child-index {
            display: grid; place-items: center; justify-self: center;
            min-width: 24px; height: 24px; border-radius: 50%;
            border: 1px solid #416aa1; background: #172a48; color: #bfdbfe;
            font-size: .7rem; font-weight: 600;
            transition: border-color 0.16s ease, background 0.16s ease, color 0.16s ease;
        }
        .bank-child-share {
            color: #b5c7e4; font-size: .72rem; text-align: center; white-space: nowrap;
        }
        .bank-child-share::after {
            content: ''; display: block; height: 3px; margin-top: .25rem; border-radius: 3px;
            background: linear-gradient(90deg, #86afe8 var(--share), rgba(148, 163, 184, .2) var(--share));
        }
        .bank-child-fields .cr-inline-error { grid-column: 2 / -1; }
        .bank-child-amount {
            display: flex; align-items: center; justify-content: flex-end; min-width: 0;
            gap: .5rem; font-size: .8rem; font-weight: 600;
        }
        .bank-child-amount__ccy { font-size: .68rem; color: var(--text-muted); }
        .bank-child-amount:has(input) { position: relative; }
        .bank-child-amount:has(input) > span { position: absolute; pointer-events: none; }
        .bank-child-amount:has(input) > span:first-child { left: .6rem; }
        .bank-child-amount:has(input) > .bank-child-amount__ccy { right: .6rem; }
        .bank-child-label { font-size: .8rem; color: var(--text-main); overflow-wrap: anywhere; }
        .bank-child-fields .form-control {
            min-width: 0; padding: .45rem .7rem !important;
            font-size: .78rem !important; border-radius: 8px;
        }
        .bank-child-fields .bank-child-amount__input {
            padding-inline: 1.35rem 2.4rem !important;
            text-align: right; font-weight: 600; background-image: none;
        }
        .bank-child-fields .form-control:hover { border-color: rgba(96, 165, 250, .52) !important; }
        .bank-child-fields .form-control.is-invalid { border-color: #f87171 !important; }
        .bank-child-remove {
            border: 0; background: transparent; color: var(--text-muted); font-size: .8rem;
            width: 30px; height: 30px; line-height: 1; border-radius: 8px;
        }
        .bank-child-remove:hover { color: #fca5a5; background: rgba(248, 113, 113, 0.12); }
        .bank-zone--foot { grid-column: 1 / -1; }
        .bank-split-foot {
            display: flex; flex-wrap: wrap; gap: .6rem 1.5rem; align-items: center;
            padding: .7rem var(--bank-zone-pad) .7rem calc(var(--bank-zone-pad) + var(--bank-date-width) + var(--bank-split-gap));
            color: #b5c1d4; font-size: .74rem;
            background: rgba(59, 130, 246, .07); border-bottom: 1px solid rgba(96, 165, 250, .3);
        }
        .bank-split-foot__total strong { color: var(--text-main); white-space: nowrap; }
        .bank-split-foot__status, .bank-split-foot__add {
            display: inline-flex; align-items: center; gap: .35rem;
            font-weight: 600; padding: .3rem .55rem; border-radius: 8px;
        }
        .bank-split-foot__status.is-ok { color: #86efac; background: rgba(34, 197, 94, .1); }
        .bank-split-foot__status.is-warn { color: #fcd34d; background: rgba(245, 158, 11, .12); }
        .bank-split-foot__add {
            background: rgba(59, 130, 246, .1); border: 1px dashed rgba(96, 165, 250, .45); color: #bfdbfe;
        }
        .bank-split-foot__add:hover { background: rgba(59, 130, 246, .22); color: #fff; }
        .bank-card-children { display: flex; flex-direction: column; gap: 0.55rem; margin-top: 0.65rem; }
        .bank-card-child {
            padding: 0.65rem 0.75rem;
            border: 1px solid rgba(96, 165, 250, .28);
            border-radius: 12px;
            background: rgba(15, 23, 42, 0.45);
        }
        .bank-card-child .bank-child-fields {
            grid-template-columns: 24px minmax(0, 1fr) 3.5rem auto;
            gap: .65rem .85rem; margin-bottom: .85rem;
        }
        .bank-card-child .bank-child-remove { grid-area: 1 / 4; }
        .bank-card-child .bank-child-name, .bank-card-child .bank-child-label { grid-column: 1 / -1; }
        .bank-card-children .bank-split-foot { padding: .6rem; border-radius: 10px; }
        .bank-ops-ux .cr-card {
            min-width: 0; padding: .75rem; border-radius: 14px;
            background: var(--bg-card); border: 1px solid var(--glass-border);
        }
        .bank-ops-ux .cr-card .min-w-0 { min-width: 0; }
        .bank-card-pnl {
            display: grid; grid-template-columns: minmax(0, 1fr) minmax(8.5rem, 1.1fr) auto auto;
            align-items: start; gap: .35rem .45rem;
        }
        .bank-card-pnl .cr-cat-trigger, .bank-card-pnl .small, .bank-card-pnl .concern-tags { grid-column: 1; padding: .15rem .25rem; }
        .bank-card-pnl .bank-pnl-mpk { grid-column: 2; grid-row: 1; }
        .bank-card-pnl .bank-cal { grid-column: 3; grid-row: 1 / 3; }
        .bank-card-pnl .cr-toggle { grid-column: 4; grid-row: 1 / 3; }
        @media (max-width: 460px) {
            .bank-card-child .bank-child-fields { grid-template-columns: 3rem minmax(0, 1fr) auto; gap: .65rem; }
            .bank-card-child .bank-child-remove { grid-column: 3; }
            .bank-card-child .bank-child-share { grid-area: 2 / 1; }
            .bank-card-child .bank-child-name, .bank-card-child .bank-child-label { grid-area: 2 / 2 / 3 / -1; }
        }
        @container operations (max-width: 1500px) {
            .bank-account-header { display: none; }
        }
        @container operations (max-width: 1600px) {
            .bank-bank-type { flex-direction: column; align-items: flex-start; font-size: .64rem; }
        }
        @container operations (max-width: 1180px) {
            .bank-ops-table > tbody > tr.bank-ops-row {
                grid-template-columns: 1fr 1fr;
            }
            .bank-ops-table--select > tbody > tr.bank-ops-row {
                grid-template-columns: 2.15rem 1fr 1fr;
            }
            .bank-ops-row > .bank-zone--bank { grid-column: 1 / -1; }
            .bank-ops-table--select .bank-ops-row > .bank-select-cell { grid-column: 1; grid-row: 1; }
            .bank-ops-table--select .bank-ops-row > .bank-zone--bank { grid-column: 2 / -1; }
            .bank-ops-row:not(.bank-ops-row--child, .bank-ops-row--split-foot) { margin-top: .75rem; }
            .bank-ops-table > thead { display: none; }
            .bank-ops-row .bank-zone__body { height: auto; }
            .bank-ops-row > .bank-zone[data-zone]::before {
                content: attr(data-zone);
                display: block;
                padding: .35rem var(--bank-zone-pad);
                font-size: 0.62rem; font-weight: 700; letter-spacing: 0.07em;
                text-transform: uppercase; color: var(--zone-ink);
                background: rgba(var(--zone), .1);
            }
            .bank-ops-row--child > .bank-zone--bank[data-zone]::before { display: none; }
        }
        @container operations (max-width: 610px) {
            .bank-ops-table > tbody > tr.bank-ops-row { grid-template-columns: 1fr; }
            .bank-ops-table--select > tbody > tr.bank-ops-row { grid-template-columns: 2.15rem 1fr; }
            .bank-ops-table--select .bank-ops-row > .bank-zone--bank,
            .bank-ops-table--select .bank-ops-row > .bank-zone--sys,
            .bank-ops-table--select .bank-ops-row > .bank-zone--pnl,
            .bank-ops-table--select .bank-ops-row > .bank-zone--docs { grid-column: 2; }
            .bank-bank-grid { grid-template-columns: 46px 1fr 4.5rem 1fr 40px 46px; }
            .bank-bank-party { grid-column: 1 / 4; }
            .bank-bank-title { grid-column: 4 / -1; }
        }
    </style>

    @include('livewire.partials.bank-category-picker')
    @include('livewire.partials.bank-concernable-picker')
    @include('livewire.partials.bank-mpk-picker')
    @include('livewire.partials.bank-link-picker')
    <livewire:bank-link-preview />

    @if($detailTransaction)
        @teleport('body')
            <div
                class="bank-detail-modal"
                wire:key="bank-detail-modal-{{ $detailTransaction->id }}"
                x-data
                x-init="$nextTick(() => $refs.closeDetail.focus({ preventScroll: true }))"
                x-on:keydown.escape.window="if (!document.querySelector('.cr-cat-picker-backdrop, .bank-preview[open]')) $wire.closeDetail()"
            >
                <div class="bank-detail-modal__backdrop" wire:click="closeDetail"></div>
                <div class="bank-detail-modal__card" role="dialog" aria-modal="true" aria-label="Szczegóły transakcji">
                    <div class="bank-detail-modal__head">
                        <div class="bank-detail-modal__title">
                            <i class="bi bi-bank" aria-hidden="true"></i> Szczegóły operacji
                        </div>
                        <div class="bank-detail-modal__actions">
                            @php
                                $detailCostLink = $detailTransaction->costLinks
                                    ->filter(fn ($link) => $link->cost_entry_id
                                        && $link->costEntry
                                        && $link->status !== \App\Models\CostLink::STATUS_REJECTED)
                                    ->sortBy(fn ($link) => $link->status === \App\Models\CostLink::STATUS_CONFIRMED ? 0 : 1)
                                    ->first();
                            @endphp
                            @if($detailCostLink)
                                <button
                                    type="button"
                                    class="bank-detail-modal__match"
                                    @click="$dispatch('bank-link-preview', { id: {{ $detailCostLink->id }}, axis: 'cost' })"
                                >
                                    <i class="bi bi-journal-text" aria-hidden="true"></i>
                                    {{ \Illuminate\Support\Str::limit($detailCostLink->costEntry->name, 32) }}
                                </button>
                            @endif
                            <button type="button" class="bank-detail-modal__close" x-ref="closeDetail" wire:click="closeDetail" aria-label="Zamknij"><i class="bi bi-x-lg"></i></button>
                        </div>
                    </div>
                    <div class="bank-detail-modal__body">
                        @include('bank-transactions.partials.detail', [
                            'transaction' => $detailTransaction,
                            'matching' => $detailMatching,
                        ])
                    </div>
                </div>
            </div>
        @endteleport
    @endif
</div>
