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
    <x-data-table :paginator="$transactions" :has-filters="$hasFilters" :show-table="$listLayout !== 'cards'" :show-cards="$listLayout !== 'table'" class="cr-table bank-ops-table{{ $canUpdate ? ' bank-ops-table--select' : '' }}">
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


    @include('livewire.partials.bank-category-picker', ['bankPickerOwner' => $this->getId()])
    @include('livewire.partials.bank-concernable-picker', ['bankPickerOwner' => $this->getId()])
    @include('livewire.partials.bank-mpk-picker', ['bankPickerOwner' => $this->getId()])
    @include('livewire.partials.bank-link-picker', ['bankPickerOwner' => $this->getId()])
    <livewire:bank-link-preview />
</div>
