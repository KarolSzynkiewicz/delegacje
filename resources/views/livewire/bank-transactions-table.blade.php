<div
    class="cr-root"
    x-data="{
        savedId: null,
        savedTimer: null,
        collapsedSplits: {},
        toggleSplit(id) { this.collapsedSplits[id] = !this.collapsedSplits[id] },
        isSplitCollapsed(id) { return !!this.collapsedSplits[id] },
    }"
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
        <button type="button" class="bank-month-nav__btn" wire:click="previousMonth" title="Poprzedni miesiąc" aria-label="Poprzedni miesiąc">
            <i class="bi bi-chevron-left"></i>
        </button>
        <div class="bank-month-nav__label">
            <span class="bank-month-nav__hint">Operacje z miesiąca</span>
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
        <button
            type="button"
            class="btn btn-sm btn-outline-secondary ms-1"
            wire:click="exportCsv"
            wire:loading.attr="disabled"
            title="Eksport CSV operacji z {{ $periodLabel }} (z aktywnymi filtrami)"
        >
            <span wire:loading.remove wire:target="exportCsv">
                <i class="bi bi-download me-1"></i>CSV {{ $period }}
            </span>
            <span wire:loading wire:target="exportCsv">Eksportuję…</span>
        </button>
    </div>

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
                            const delay = ch === ' ' ? 16 : ('.,—'.includes(ch) ? 160 : 34);
                            this.timer = setTimeout(step, delay);
                        };
                        this.typed = full.slice(0, window.__impekBankTyped || 0);
                        step();
                    },
                }"
                x-init="booting ? setTimeout(() => tick(), 1400) : tick()"
            >
                <span class="bank-coverage__impek" title="Impek">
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
                                <span class="bank-coverage__badge {{ $card['missing'] === 0 ? 'is-ok' : '' }}" title="{{ $card['covered'] }} z {{ $card['total'] }} rachunków domknięte">{{ $card['covered'] }}/{{ $card['total'] }}</span>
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
                                        title="{{ $filtered ? 'Zdejmij filtr rachunku' : 'Pokaż operacje tego rachunku' }}"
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
                                            title="Potwierdź brak operacji"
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
                                        title="Importuj"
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

    <div class="bank-totals mb-2" data-cl-reveal-items>
        <div class="bank-total bank-total--count">
            <span class="bank-total__label">Operacje</span>
            <span class="bank-total__value font-mono">{{ $transactions->total() }}</span>
        </div>
        @forelse($totals as $row)
            <div class="bank-total {{ $row->debit_credit === 'D' ? 'bank-total--debit' : 'bank-total--credit' }}"
                 title="{{ $row->debit_credit === 'D' ? 'Obciążenia' : 'Uznania' }} · {{ $row->ops }} szt.">
                <span class="bank-total__label">{{ $row->debit_credit === 'D' ? 'Obciążenia' : 'Uznania' }} {{ $row->currency }}</span>
                <span class="bank-total__value font-mono">{{ number_format((float) $row->total, 2, ',', ' ') }}</span>
            </div>
        @empty
            <div class="bank-total">
                <span class="bank-total__label">Suma</span>
                <span class="bank-total__value font-mono text-muted">—</span>
            </div>
        @endforelse

        <button
            type="button"
            class="bank-total bank-total--btn {{ $unclassifiedDebits > 0 ? 'bank-total--warn' : '' }} {{ $classificationFilter === 'missing' ? 'bank-total--active' : '' }}"
            wire:click="$set('classificationFilter', '{{ $classificationFilter === 'missing' ? '' : 'missing' }}')"
            title="Obciążenia bez kategorii (istotne finansowo) — kliknij, aby przefiltrować"
        >
            <span class="bank-total__label">Bez kategorii</span>
            <span class="bank-total__value font-mono">{{ $unclassifiedDebits }}</span>
        </button>
    </div>

    <div class="bank-sort-bar mb-2" data-cl-reveal-items>
        <span class="bank-sort-bar__label">Sortuj:</span>
        <button
            type="button"
            class="bank-sort-bar__btn {{ $sortField === 'value_date' ? 'is-active' : '' }}"
            wire:click="sortBy('value_date')"
        >
            Data
            <span class="bank-sort-bar__dir" aria-hidden="true">{{ $sortField === 'value_date' && $sortDirection === 'asc' ? '▴' : '▾' }}</span>
        </button>
        <span class="bank-sort-bar__sep" aria-hidden="true">|</span>
        <button
            type="button"
            class="bank-sort-bar__btn {{ $sortField === 'amount' ? 'is-active' : '' }}"
            wire:click="sortBy('amount')"
        >
            Kwota
            <span class="bank-sort-bar__dir" aria-hidden="true">{{ $sortField === 'amount' && $sortDirection === 'asc' ? '▴' : '▾' }}</span>
        </button>
    </div>

    <div id="bank-ops">
    <x-data-table :paginator="$transactions" :has-filters="$hasFilters" class="cr-table bank-ops-table">
        <x-slot:filters>
            <x-data-table-filters :count="$transactions->total()">
                <x-data-table-search
                    wire:model.live.debounce.300ms="search"
                    placeholder="Szukaj: tytuł, kontrahent, IBAN, kwota…"
                    wide
                />

                <select wire:model.live="companyFilter" class="form-select form-select-sm" aria-label="Spółka">
                    <option value="">Spółka</option>
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->name }}</option>
                    @endforeach
                </select>

                <select wire:model.live="accountFilter" class="form-select form-select-sm" aria-label="Rachunek">
                    <option value="">Rachunek</option>
                    @foreach($accounts as $account)
                        <option value="{{ $account->id }}">{{ $account->filterLabel() }}</option>
                    @endforeach
                </select>

                <select wire:model.live="sideFilter" class="form-select form-select-sm" aria-label="Strona">
                    <option value="">Strona</option>
                    <option value="D">Obciążenie</option>
                    <option value="C">Uznanie</option>
                </select>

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

                <select wire:model.live="irrelevantFilter" class="form-select form-select-sm" aria-label="Istotność">
                    <option value="">Istotność</option>
                    <option value="no">Tylko istotne</option>
                    <option value="yes">Tylko poza P&amp;L</option>
                </select>

                <select wire:model.live="classificationFilter" class="form-select form-select-sm" aria-label="Klasyfikacja">
                    <option value="">Klasyfikacja</option>
                    <option value="missing">Bez kategorii</option>
                    <option value="done">Sklasyfikowane</option>
                </select>

                <select wire:model.live="currencyFilter" class="form-select form-select-sm" aria-label="Waluta">
                    <option value="">Waluta</option>
                    @foreach($currencies as $currency)
                        <option value="{{ $currency }}">{{ $currency }}</option>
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
            @if($categoryGroupFilter !== '')
                <x-data-table-filter-chip label="Grupa: {{ $categoryGroupOptions[$categoryGroupFilter] ?? $categoryGroupFilter }}" wire:click="$set('categoryGroupFilter', '')" />
            @endif
            @if($categoryFilter !== '')
                <x-data-table-filter-chip label="Kategoria: {{ $categoryLeafOptions[$categoryFilter] ?? $categoryFilter }}" wire:click="$set('categoryFilter', '')" />
            @endif
            @if($irrelevantFilter !== '')
                <x-data-table-filter-chip label="{{ $irrelevantFilter === 'yes' ? 'Poza P&L' : 'Tylko istotne' }}" wire:click="$set('irrelevantFilter', '')" />
            @endif
            @if($classificationFilter !== '')
                <x-data-table-filter-chip label="{{ $classificationFilter === 'missing' ? 'Bez kategorii' : 'Sklasyfikowane' }}" wire:click="$set('classificationFilter', '')" />
            @endif
            @if($currencyFilter !== '')
                <x-data-table-filter-chip label="Waluta: {{ $currencyFilter }}" wire:click="$set('currencyFilter', '')" />
            @endif
        </x-slot:activeFilters>

        <x-slot:head>
            <tr class="bank-ops-head">
                <th class="bank-zone bank-zone--bank bank-zone--head">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone-head">
                        <span class="bank-zone-head__title">Bank — co się stało</span>
                        <span class="bank-zone-head__hint">tylko odczyt</span>
                    </div>
                </th>
                <th class="bank-zone bank-zone--pnl bank-zone--head">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone-head">
                        <span class="bank-zone-head__title">Klasyfikacja — dashboard</span>
                        <span class="bank-zone-head__hint">tu edytujesz</span>
                    </div>
                </th>
                <th class="bank-zone bank-zone--docs bank-zone--head">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone-head">
                        <span class="bank-zone-head__title">Faktury</span>
                        <span class="bank-zone-head__hint">tu edytujesz</span>
                    </div>
                </th>
                <th class="bank-zone bank-zone--sys bank-zone--head">
                    <div class="bank-zone__fade" aria-hidden="true"></div>
                    <div class="bank-zone-head">
                        <span class="bank-zone-head__title">Kontekst</span>
                        <span class="bank-zone-head__hint">z systemu</span>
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

        .bank-totals { display: flex; flex-wrap: wrap; gap: 0.5rem; }
        .bank-total {
            display: flex; flex-direction: column; gap: 0.15rem;
            min-width: 9rem; padding: 0.6rem 0.9rem;
            border: 1px solid var(--glass-border); border-radius: 14px;
            background: rgba(255, 255, 255, 0.03);
        }
        .bank-total--btn {
            cursor: pointer; text-align: left; color: inherit;
            transition: border-color 0.15s ease, background 0.15s ease;
        }
        .bank-total--btn:hover { border-color: rgba(96, 165, 250, 0.45); background: rgba(255, 255, 255, 0.05); }
        .bank-total--warn { border-color: rgba(245, 158, 11, 0.45); }
        .bank-total--active { border-color: rgba(59, 130, 246, 0.55); background: rgba(59, 130, 246, 0.12); }
        .bank-total--debit { border-color: rgba(239, 68, 68, 0.35); }
        .bank-total--credit { border-color: rgba(34, 197, 94, 0.35); }
        .bank-total__label {
            font-size: 0.66rem; font-weight: 650; letter-spacing: 0.06em;
            text-transform: uppercase; color: var(--text-muted);
        }
        .bank-total__value { font-size: 1.15rem; font-weight: 600; }
        .bank-row-link { color: var(--text-main); text-decoration: none; }
        .bank-row-link:hover { color: var(--primary); }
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

        /* 4-strefowy grid — bez poziomego scrolla */
        .dt-table-card:has(.bank-ops-table) .table-responsive { overflow-x: visible; }
        .bank-ops-table { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 0; }
        .bank-sort-bar {
            display: inline-flex; align-items: center; gap: 0.45rem;
            padding: 0.3rem 0.55rem;
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.03);
            font-size: 0.78rem;
        }
        .bank-sort-bar__label { color: var(--text-muted); font-weight: 650; letter-spacing: 0.03em; }
        .bank-sort-bar__sep { color: rgba(148, 163, 184, 0.45); }
        .bank-sort-bar__btn {
            border: 0; background: transparent; color: var(--text-muted);
            padding: 0.1rem 0.2rem; font-weight: 600; cursor: pointer;
        }
        .bank-sort-bar__btn:hover, .bank-sort-bar__btn.is-active { color: var(--text-main); }
        .bank-sort-bar__dir { font-size: 0.68rem; margin-left: 0.1rem; opacity: 0.85; }

        .bank-ops-table > thead > tr.bank-ops-head,
        .bank-ops-table > tbody > tr.bank-ops-row {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr) minmax(0, 0.7fr) minmax(11.5rem, 1fr);
            align-items: stretch;
        }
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
        .bank-ops-table > tbody > tr.bank-ops-row:hover,
        .bank-ops-table > tbody > tr.bank-ops-row:focus-within {
            z-index: 4;
        }
        .bank-zone {
            position: relative;
            min-height: 100%;
            border-left: 2px solid transparent;
        }
        .bank-zone__fade {
            position: absolute; inset: 0; pointer-events: none;
            opacity: 0.9;
        }
        .bank-zone__body {
            position: relative; z-index: 1;
            padding: 0.35rem 0.55rem 0.35rem 0.6rem;
            min-width: 0;
            min-height: 0;
            max-height: none;
            display: flex;
            align-items: center;
        }
        .bank-ops-table > tbody > tr.bank-ops-row:not(.bank-ops-row--child):not(.bank-ops-row--split-foot) {
            min-height: 0;
        }
        .bank-ops-table > tbody > tr.bank-ops-row:not(.bank-ops-row--parent):not(.bank-ops-row--child):not(.bank-ops-row--split-foot) .bank-zone__body {
            min-height: 64px;
        }
        .bank-zone--sys .bank-zone__body {
            align-items: flex-start;
            padding-top: 0.45rem;
            padding-bottom: 0.45rem;
        }
        .bank-zone--bank { border-left-color: rgba(148, 163, 184, 0.55); }
        .bank-zone--bank .bank-zone__fade {
            background: linear-gradient(90deg, rgba(148, 163, 184, 0.12), rgba(148, 163, 184, 0));
        }
        .bank-zone--pnl { border-left-color: rgba(245, 158, 11, 0.7); }
        .bank-zone--pnl .bank-zone__fade {
            background: linear-gradient(90deg, rgba(245, 158, 11, 0.14), rgba(245, 158, 11, 0));
        }
        .bank-zone--docs { border-left-color: rgba(148, 163, 184, 0.4); }
        .bank-zone--docs .bank-zone__fade {
            background: linear-gradient(90deg, rgba(148, 163, 184, 0.08), rgba(148, 163, 184, 0));
        }
        .bank-zone--sys { border-left-color: rgba(45, 212, 191, 0.65); }
        .bank-zone--sys .bank-zone__fade {
            background: linear-gradient(90deg, rgba(45, 212, 191, 0.14), rgba(45, 212, 191, 0));
        }
        .bank-zone--head { border-bottom: 1px solid rgba(255, 255, 255, 0.08) !important; }
        .bank-zone-head {
            display: flex; align-items: baseline; justify-content: space-between; gap: 0.55rem;
            padding: 0.4rem 0.65rem 0.4rem 0.7rem;
            width: 100%;
        }
        .bank-zone-head__title {
            font-size: 0.7rem; font-weight: 700; letter-spacing: 0.04em;
            text-transform: uppercase; color: var(--text-main);
            min-width: 0;
        }
        .bank-zone-head__hint {
            flex-shrink: 0;
            font-size: 0.6rem; font-weight: 600; letter-spacing: 0.05em;
            text-transform: uppercase; color: var(--text-muted);
            white-space: nowrap;
        }
        .bank-zone--pnl .bank-zone-head__title { color: #fbbf24; }
        .bank-zone--sys .bank-zone-head__title { color: #5eead4; }
        .bank-zone--head .bank-zone__body { min-height: 0; padding: 0; }

        .cr-row { transition: background 0.4s ease; }
        .cr-row--saved .bank-zone__body { outline: 1px solid rgba(34, 197, 94, 0.35); border-radius: 8px; }
        .bank-ops-row--irrelevant { opacity: 0.62; }
        .cr-card--irrelevant { opacity: 0.65; }

        .bank-bank-grid {
            display: grid;
            grid-template-columns: 88px 188px minmax(0, 1fr);
            gap: 12px;
            align-items: center;
            width: 100%;
            min-width: 0;
        }
        .bank-bank-date { display: flex; flex-direction: column; gap: 0.2rem; align-items: flex-start; min-width: 0; }
        .bank-bank-date__val { font-size: 0.74rem; color: var(--text-muted); line-height: 1.2; }
        .bank-bank-amount {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 2.75rem 28px;
            column-gap: 0.35rem;
            align-items: center;
            width: 100%;
            min-width: 0;
        }
        .bank-bank-amount__val {
            font-size: 0.88rem; line-height: 1.15; white-space: nowrap;
            text-align: right;
            font-variant-numeric: tabular-nums;
            min-width: 0;
        }
        .bank-bank-amount__ccy {
            font-size: 0.68rem; color: var(--text-muted); font-weight: 500;
            letter-spacing: 0.02em;
            width: 2.75rem;
            text-align: left;
            white-space: nowrap;
        }
        .bank-bank-amount__action {
            width: 28px; height: 28px;
            display: inline-flex; align-items: center; justify-content: center;
            flex: 0 0 28px;
        }
        .bank-bank-title { position: relative; min-width: 0; }
        .bank-op-title { font-size: 0.84rem; line-height: 1.2; }
        .bank-title-input { width: 100%; font-size: 0.84rem; font-weight: 550; }
        .bank-op-type { margin-top: 0.08rem; font-size: 0.68rem; line-height: 1.2; }
        .bank-account-hover {
            position: absolute;
            left: 0;
            top: calc(100% + 0.15rem);
            z-index: 8;
            min-width: 11rem;
            max-width: min(22rem, 70vw);
            padding: 0.4rem 0.55rem;
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            background: rgba(13, 18, 30, 0.96);
            box-shadow: 0 10px 28px rgba(0, 0, 0, 0.4);
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transform: translateY(-2px);
            transition: opacity 0.12s ease, transform 0.12s ease, visibility 0.12s ease;
        }
        .bank-ops-row:hover .bank-account-hover,
        .bank-ops-row:focus-within .bank-account-hover {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }
        .bank-account-hover__company {
            font-size: 0.72rem; font-weight: 600; color: var(--text-main); line-height: 1.25;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .bank-account-hover__label {
            margin-top: 0.15rem;
            font-size: 0.62rem; font-weight: 650; letter-spacing: 0.05em;
            text-transform: uppercase; color: var(--text-muted); line-height: 1.2;
        }
        .bank-account-hover__iban {
            font-size: 0.74rem; color: var(--text-muted); line-height: 1.2;
        }

        .bank-split-fork {
            width: 26px; height: 26px; flex: 0 0 26px;
            display: inline-flex; align-items: center; justify-content: center;
            border: 1px solid #2dd4bf55;
            border-radius: 8px;
            background: transparent;
            color: #5eead4;
            opacity: 0.45;
            padding: 0; line-height: 1;
            cursor: pointer;
            transition: opacity 0.15s ease, background 0.15s ease, border-color 0.15s ease;
        }
        .bank-ops-row:hover .bank-split-fork {
            opacity: 1;
            background: rgba(45, 212, 191, 0.1);
            border-color: rgba(45, 212, 191, 0.55);
        }
        .bank-split-badge {
            display: inline-flex; align-items: center; gap: 0.15rem;
            border: 1px solid rgba(45, 212, 191, 0.45);
            background: rgba(45, 212, 191, 0.14);
            color: #5eead4; border-radius: 999px;
            font-size: 0.68rem; font-weight: 700;
            padding: 0.15rem 0.35rem; line-height: 1.2;
            cursor: pointer; white-space: nowrap;
            max-width: 100%;
        }
        .bank-split-badge:disabled { cursor: default; opacity: 0.85; }
        .bank-split-badge__caret { font-size: 0.58rem; opacity: 0.85; }

        .bank-pnl-stack {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 160px;
            gap: 12px;
            align-items: center;
            width: 100%;
            min-width: 0;
        }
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
            flex-direction: row; padding: 0.28rem 0.55rem;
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
        .bank-pnl-meta {
            display: flex; flex-direction: column; align-items: flex-start; gap: 0.25rem;
            width: 160px;
        }
        .bank-period-select {
            width: 160px; min-width: 160px; max-width: 100%;
            height: 32px;
            min-height: 32px;
            font-size: 0.74rem;
            /* 10px lewy padding; prawy zapas na chevron Bootstrap — inaczej tekst wygląda jak „---” */
            padding: 0 1.75rem 0 10px !important;
            line-height: 30px;
            border: 1px solid var(--glass-border);
            background-color: rgba(255, 255, 255, 0.03);
            color: var(--text-main);
            border-radius: 8px;
            background-position: right 0.45rem center !important;
            background-size: 12px 10px !important;
        }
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
            border: 1px solid rgba(45, 212, 191, 0.28);
            background: rgba(45, 212, 191, 0.08);
            min-width: 0;
            width: 100%;
        }
        .bank-ctx-card__tag {
            min-width: 0; flex: 1 1 auto;
            font-size: 0.58rem; font-weight: 700; letter-spacing: 0.06em;
            text-transform: uppercase; color: #5eead4;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .bank-ctx-card__title {
            display: block; margin-top: 0.12rem;
            font-size: 0.8rem; font-weight: 600; color: var(--text-main);
            text-decoration: none; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        a.bank-ctx-card__title:hover { color: #99f6e4; }
        .bank-ctx-card__meta {
            margin-top: 0.12rem; font-size: 0.68rem; color: var(--text-muted);
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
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
            border: 1px solid rgba(45, 212, 191, 0.28);
            background: rgba(45, 212, 191, 0.06);
            border-radius: 12px;
            padding: 0.55rem 0.65rem;
        }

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
            border: 0; background: transparent; padding: 0; text-align: left;
            color: inherit; cursor: pointer;
        }
        .bank-parent-pnl:disabled { cursor: default; opacity: 0.85; }
        .bank-parent-pnl__hint {
            font-size: 0.78rem; font-style: italic; color: var(--text-muted);
        }
        .bank-parent-pnl:hover:not(:disabled) .bank-parent-pnl__hint { color: #93c5fd; }

        .bank-ops-row--parent .bank-zone { border-bottom: 0; }
        .bank-ops-row--split-group .bank-zone__body,
        .bank-ops-row--child .bank-zone__body,
        .bank-ops-row--split-foot .bank-zone__body {
            background: rgba(8, 12, 22, 0.35);
        }
        .bank-ops-row--child .bank-zone--bank {
            box-shadow: inset 3px 0 0 rgba(59, 130, 246, 0.75);
        }
        .bank-ops-row--child .bank-zone--bank .bank-zone__fade {
            background: linear-gradient(90deg, rgba(59, 130, 246, 0.16), rgba(59, 130, 246, 0));
        }
        .bank-child-remove {
            border: 0; background: transparent; color: var(--text-muted);
            padding: 0.15rem 0.3rem; line-height: 1; border-radius: 4px; margin-left: auto;
        }
        .bank-child-remove:hover { color: #fca5a5; background: rgba(248, 113, 113, 0.12); }
        .bank-child-bank {
            display: grid;
            grid-template-columns: auto minmax(5.5rem, 7rem) minmax(0, 1fr) auto;
            gap: 0.45rem 0.55rem;
            align-items: center;
        }
        .bank-child-tree {
            color: rgba(148, 163, 184, 0.75);
            font-family: 'JetBrains Mono', ui-monospace, monospace;
            font-size: 0.78rem; line-height: 1; user-select: none;
        }
        .bank-child-amount { display: inline-flex; align-items: center; gap: 0.2rem; min-width: 0; }
        .bank-child-amount__sign { font-family: 'JetBrains Mono', ui-monospace, monospace; font-size: 0.84rem; font-weight: 600; line-height: 1; }
        .bank-child-amount__input {
            width: 5.5rem; padding: 0.22rem 0.35rem; text-align: right;
            color: inherit;
            border: 1px solid var(--glass-border);
            background: rgba(255, 255, 255, 0.03); border-radius: 8px;
        }
        .bank-child-amount__ccy { font-size: 0.68rem; color: var(--text-muted); }
        .bank-child-label { font-size: 0.78rem; color: var(--text-muted); font-weight: 550; }
        .bank-child-name {
            min-width: 0; width: 100%;
            padding: 0.22rem 0.4rem; font-size: 0.78rem; font-weight: 550;
            border: 1px solid transparent; background: transparent; border-radius: 8px;
            color: var(--text-main);
        }
        .bank-child-name::placeholder { color: var(--text-muted); opacity: 0.85; }
        .bank-child-name:hover, .bank-child-name:focus {
            border-color: var(--glass-border);
            background: rgba(255, 255, 255, 0.03);
        }

        .bank-split-foot {
            display: flex; flex-wrap: wrap; align-items: center; gap: 0.85rem;
            padding: 0.1rem 0 0.15rem 1.1rem;
        }
        .bank-split-foot__remain { font-size: 0.74rem; color: var(--text-muted); }
        .bank-split-foot__remain.is-ok strong { color: #4ade80; }
        .bank-split-foot__remain.is-warn strong { color: #fbbf24; }
        .bank-split-foot__check { color: #4ade80; margin-left: 0.2rem; font-weight: 700; }
        .bank-split-foot__add,
        .bank-split-foot__merge {
            font-size: 0.74rem; color: #93c5fd !important; text-decoration: none !important;
        }
        .bank-split-foot__add:hover,
        .bank-split-foot__merge:hover { color: #bfdbfe !important; }
        .bank-split-foot__merge { color: var(--text-muted) !important; }
        .bank-ops-row--split-foot .bank-zone {
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }
        .bank-zone--foot .bank-zone__body { min-height: 0; padding-top: 0.3rem; padding-bottom: 0.4rem; }
        .bank-ops-row--child .bank-zone__body { min-height: 64px; }

        .bank-split-panel { width: min(760px, calc(100vw - 1.7rem)); }
        .bank-split-lines { display: flex; flex-direction: column; gap: 0.75rem; }
        .bank-split-line {
            padding: 0.75rem;
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.03);
        }
        .bank-split-line__head {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 0.55rem;
        }
        .bank-split-line__idx {
            font-size: 0.66rem; font-weight: 700; letter-spacing: 0.06em;
            text-transform: uppercase; color: var(--text-muted);
        }
        .bank-card-children { display: flex; flex-direction: column; gap: 0.55rem; margin-top: 0.65rem; }
        .bank-card-child {
            padding: 0.65rem 0.75rem;
            border: 1px solid rgba(45, 212, 191, 0.25);
            border-radius: 12px;
            background: rgba(15, 23, 42, 0.45);
        }
        .bank-card-child__head {
            display: flex; justify-content: space-between; align-items: center;
            gap: 0.5rem; margin-bottom: 0.45rem;
        }

        @media (max-width: 1100px) {
            .bank-ops-table > thead > tr.bank-ops-head,
            .bank-ops-table > tbody > tr.bank-ops-row {
                grid-template-columns: 1fr;
            }
            .bank-ops-row {
                margin-bottom: 0.65rem;
                border: 1px solid rgba(255, 255, 255, 0.08);
                border-radius: 12px;
                overflow: hidden;
            }
            .bank-ops-table > thead { display: none; }
            .bank-ops-row > .bank-zone[data-zone]::before {
                content: attr(data-zone);
                display: block;
                padding: 0.35rem 0.85rem 0;
                font-size: 0.62rem; font-weight: 700; letter-spacing: 0.07em;
                text-transform: uppercase; color: var(--text-muted);
            }
            .bank-docs-stack { grid-template-columns: 96px minmax(0, 1fr); }
            .bank-bank-grid {
                grid-template-columns: 88px minmax(160px, 188px) minmax(0, 1fr);
            }
            .bank-pnl-stack {
                grid-template-columns: minmax(0, 1fr) 160px;
            }
        }
    </style>

    @include('livewire.partials.bank-category-picker')
    @include('livewire.partials.bank-concernable-picker')
    @include('livewire.partials.bank-link-picker')
</div>
