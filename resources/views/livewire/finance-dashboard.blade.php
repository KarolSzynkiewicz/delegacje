@php
    $plural = function (int $n, string $one, string $few, string $many): string {
        if ($n === 1) {
            return $one;
        }
        $mod10 = $n % 10;
        $mod100 = $n % 100;

        return ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) ? $few : $many;
    };
    $metrics = $report['metrics'];
    $prevMetrics = $previous['metrics'];
    $delta = function (string $key) use ($metrics, $prevMetrics): ?int {
        if ($metrics[$key]['total'] === 0 || $prevMetrics[$key]['total'] === 0) {
            return null;
        }

        return $metrics[$key]['percent'] - $prevMetrics[$key]['percent'];
    };
    $companiesTotal = $report['companies_total'];
    $operations = $report['operations'];
    $readiness = $report['readiness'];
    $stateLabels = [
        'statement' => ['ok' => 'Komplet', 'partial' => 'Część rachunków', 'gap' => 'Brak wyciągu', 'none' => 'Brak rachunku'],
        'ksef' => ['ok' => 'KSeF pobrany', 'gap' => 'KSeF niepobrany', 'skip' => 'Poza KSeF'],
    ];
    $statementLabel = function (array $statement) use ($stateLabels): string {
        $base = $stateLabels['statement'][$statement['state']] ?? $statement['state'];
        if ($statement['accounts'] > 0) {
            return $base.' · '.$statement['covered'].'/'.$statement['accounts'];
        }

        return $base;
    };
    $companyCards = [
        [
            'key' => 'statements',
            'icon' => 'bi-bank',
            'title' => 'Wyciągi bankowe',
            'lead' => 'Spółki z kompletem wyciągów za miesiąc',
            'field' => 'statement',
            'href' => route('bank-transactions.index', ['period' => $report['period']]),
            'cta' => 'Otwórz wyciągi',
        ],
        [
            'key' => 'ksef',
            'icon' => 'bi-file-earmark-text',
            'title' => 'Faktury KSeF',
                            'lead' => 'Spółki objęte KSeF z pobranymi fakturami',
            'field' => 'ksef',
            'href' => route('ksef-invoices.index', ['period' => $report['period']]),
            'cta' => 'Otwórz KSeF',
        ],
    ];
    $operationCards = [
        [
            'key' => 'documents',
            'icon' => 'bi-paperclip',
            'title' => 'Dokument',
            'lead' => 'Faktura w pliku albo numer KSeF',
            'href' => route('cost-matching.index', ['coverage' => 'need_doc']),
        ],
        [
            'key' => 'categories',
            'icon' => 'bi-tags',
            'title' => 'Kategoria',
            'lead' => 'Kategoria i podkategoria kosztu',
            'href' => route('bank-transactions.index', ['period' => $report['period'], 'classificationFilter' => 'missing']),
        ],
        [
            'key' => 'system',
            'icon' => 'bi-diagram-3',
            'title' => 'Koszt w systemie',
            'lead' => 'Powiązanie z kosztem z rejestru',
            'href' => route('finance-dashboard.matching', ['period' => $report['period']]),
        ],
    ];
@endphp

<div class="fd">
    <div class="fd-nav mb-3">
        <button type="button" class="fd-nav__btn" wire:click="previousMonth" title="Poprzedni miesiąc" aria-label="Poprzedni miesiąc">
            <i class="bi bi-chevron-left"></i>
        </button>
        <div class="fd-nav__label">
            <span class="fd-nav__hint">Raport za miesiąc</span>
            <span class="fd-nav__value">{{ $periodLabel }}</span>
        </div>
        @if(! $isCurrentPeriod)
            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="goToCurrentMonth">Bieżący</button>
        @endif
        <button type="button" class="fd-nav__btn" wire:click="nextMonth" title="Następny miesiąc" aria-label="Następny miesiąc">
            <i class="bi bi-chevron-right"></i>
        </button>
    </div>

    <div class="fd-stage" wire:key="fd-stage-{{ $report['period'] }}" x-data x-init="window.clFinanceStage && window.clFinanceStage($el)" wire:loading.class="is-loading">
        {{-- Hero --}}
        <section class="fd-hero fd-rise" style="--i: 0">
            <div class="fd-hero__glow fd-hero__glow--a" aria-hidden="true"></div>
            <div class="fd-hero__glow fd-hero__glow--b" aria-hidden="true"></div>

            <div class="fd-hero__copy">
                <div class="fd-eyebrow"><span class="fd-eyebrow__dot"></span>Zamknięcie miesiąca</div>
                <div class="fd-hero__title">{{ $periodLabel }}</div>
                <p class="fd-hero__lead">
                    @if($operations > 0)
                        <span class="font-mono" data-fd-count="{{ $operations }}">{{ $operations }}</span>
                        {{ $plural($operations, 'operacja kosztowa', 'operacje kosztowe', 'operacji kosztowych') }}
                        w <span class="font-mono" data-fd-count="{{ $companiesTotal }}">{{ $companiesTotal }}</span>
                        {{ $plural($companiesTotal, 'aktywnej spółce', 'aktywnych spółkach', 'aktywnych spółkach') }}.
                    @else
                        W tym miesiącu nie ma jeszcze operacji kosztowych z wyciągów.
                    @endif
                </p>
                <div class="fd-hero__facts">
                    <div class="fd-fact">
                        <span class="fd-fact__value font-mono" data-fd-count="{{ $companiesTotal }}">{{ $companiesTotal }}</span>
                        <span class="fd-fact__label">{{ $plural($companiesTotal, 'spółka aktywna', 'spółki aktywne', 'spółek aktywnych') }}</span>
                    </div>
                    <div class="fd-fact">
                        <span class="fd-fact__value font-mono" data-fd-count="{{ $operations }}">{{ $operations }}</span>
                        <span class="fd-fact__label">obciążeń do rozliczenia</span>
                    </div>
                    <div class="fd-fact" title="Obciążenia oznaczone jako nieistotne finansowo nie wchodzą do wskaźników">
                        <span class="fd-fact__value font-mono" data-fd-count="{{ $report['skipped'] }}">{{ $report['skipped'] }}</span>
                        <span class="fd-fact__label">pominiętych jako nieistotne</span>
                    </div>
                </div>
            </div>

            <div class="fd-hero__score">
                <div class="fd-ring fd-ring--xl" data-fd-p="{{ $readiness ?? 0 }}" style="--fd-p: {{ $readiness ?? 0 }}">
                    <svg viewBox="0 0 120 120" aria-hidden="true">
                        <defs>
                            <linearGradient id="fd-grad-hero" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0%" style="stop-color: var(--primary)" />
                                <stop offset="100%" style="stop-color: var(--accent)" />
                            </linearGradient>
                        </defs>
                        <circle class="fd-ring__track" cx="60" cy="60" r="52" pathLength="100" />
                        <circle class="fd-ring__bar" cx="60" cy="60" r="52" pathLength="100" stroke="url(#fd-grad-hero)" />
                    </svg>
                    <div class="fd-ring__center">
                        @if($readiness === null)
                            <span class="fd-ring__value">—</span>
                        @else
                            <span class="fd-ring__value font-mono"><span data-fd-count="{{ $readiness }}">{{ $readiness }}</span><small>%</small></span>
                        @endif
                        <span class="fd-ring__caption">gotowości</span>
                    </div>
                </div>
                <div class="fd-hero__score-note">Średnia z pięciu wskaźników poniżej</div>
            </div>

            <div class="fd-trend" aria-label="Gotowość w ostatnich miesiącach">
                <div class="fd-trend__head">Ostatnie {{ count($trend) }} miesięcy</div>
                <div class="fd-trend__bars">
                    @foreach($trend as $i => $point)
                        <div @class(['fd-trend__col', 'is-current' => $point['current']]) title="{{ $point['label'] }}: {{ $point['readiness'] === null ? 'brak danych' : $point['readiness'].'%' }}">
                            <span class="fd-trend__pct font-mono">{{ $point['readiness'] === null ? '—' : $point['readiness'].'%' }}</span>
                            <span class="fd-trend__rail">
                                <span class="fd-trend__fill" data-fd-p="{{ $point['readiness'] ?? 0 }}" style="--fd-p: {{ $point['readiness'] ?? 0 }}; --d: {{ $i * 90 }}ms"></span>
                            </span>
                            <span class="fd-trend__label">{{ $point['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Spółki --}}
        <div class="fd-section fd-rise" style="--i: 1">
            <span class="fd-section__index font-mono">01</span>
            <span class="fd-section__title">Źródła danych</span>
            <span class="fd-section__line"></span>
        </div>
        <div class="fd-grid fd-grid--2">
            @foreach($companyCards as $c => $card)
                @php
                    $m = $metrics[$card['key']];
                    $d = $delta($card['key']);
                @endphp
                <article class="fd-card fd-rise" style="--i: {{ 2 + $c }}" data-fd-metric="{{ $card['key'] }}">
                    <div class="fd-card__head">
                        <span class="fd-card__icon"><i class="bi {{ $card['icon'] }}"></i></span>
                        <div class="fd-card__titles">
                            <div class="fd-card__title">{{ $card['title'] }}</div>
                            <div class="fd-card__lead">{{ $card['lead'] }}</div>
                        </div>
                        @if($d !== null)
                            <span @class(['fd-delta', 'is-up' => $d > 0, 'is-down' => $d < 0]) title="Zmiana względem: {{ $previousLabel }}">
                                <i class="bi {{ $d > 0 ? 'bi-arrow-up-right' : ($d < 0 ? 'bi-arrow-down-right' : 'bi-dash') }}"></i>{{ $d > 0 ? '+' : '' }}{{ $d }} pp
                            </span>
                        @endif
                    </div>

                    <div class="fd-card__body">
                        <div class="fd-ring fd-ring--md" data-fd-p="{{ $m['percent'] }}" style="--fd-p: {{ $m['percent'] }}">
                            <svg viewBox="0 0 120 120" aria-hidden="true">
                                <defs>
                                    <linearGradient id="fd-grad-{{ $card['key'] }}" x1="0" y1="0" x2="1" y2="1">
                                        <stop offset="0%" style="stop-color: var(--primary)" />
                                        <stop offset="100%" style="stop-color: var(--accent)" />
                                    </linearGradient>
                                </defs>
                                <circle class="fd-ring__track" cx="60" cy="60" r="52" pathLength="100" />
                                <circle class="fd-ring__bar" cx="60" cy="60" r="52" pathLength="100" stroke="url(#fd-grad-{{ $card['key'] }})" />
                            </svg>
                            <div class="fd-ring__center">
                                <span class="fd-ring__value fd-ring__value--md font-mono"><span data-fd-count="{{ $m['percent'] }}" data-fd-delay="150">{{ $m['percent'] }}</span><small>%</small></span>
                            </div>
                        </div>
                        <div class="fd-card__figure">
                            <div class="fd-big font-mono">
                                <span data-fd-count="{{ $m['done'] }}" data-fd-delay="150">{{ $m['done'] }}</span><span class="fd-big__of">/{{ $m['total'] }}</span>
                            </div>
                            <div class="fd-card__caption">
                                {{ $plural($m['total'], 'spółka', 'spółki', 'spółek') }} aktywnych w miesiącu
                                @if($card['key'] === 'statements' && $report['statements_partial'] > 0)
                                    <span class="fd-card__note">· {{ $report['statements_partial'] }} z częścią rachunków</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    @if(! empty($report['companies']))
                        <ul class="fd-chips" data-cl-reveal-items>
                            @foreach($report['companies'] as $company)
                                @php
                                    $state = $company[$card['field']]['state'];
                                    $hint = $stateLabels[$card['field']][$state];
                                    if ($card['field'] === 'statement' && ($company['statement']['accounts'] ?? 0) > 0) {
                                        $hint = $statementLabel($company['statement']).' rach.';
                                    }
                                    if ($card['field'] === 'ksef' && $state === 'ok') {
                                        $hint .= ' · '.$company['ksef']['invoices'].' '.$plural($company['ksef']['invoices'], 'faktura', 'faktury', 'faktur');
                                    }
                                @endphp
                                <li class="fd-chip is-{{ $state }}" title="{{ $hint }}">
                                    <span class="fd-chip__dot"></span>{{ $company['name'] }}
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <a href="{{ $card['href'] }}" class="fd-card__cta">
                        {{ $card['cta'] }} <i class="bi bi-arrow-right"></i>
                    </a>
                </article>
            @endforeach
        </div>

        {{-- Operacje kosztowe --}}
        <div class="fd-section fd-rise" style="--i: 4">
            <span class="fd-section__index font-mono">02</span>
            <span class="fd-section__title">Mapowanie operacji kosztowych</span>
            <span class="fd-section__line"></span>
        </div>
        <div class="fd-grid fd-grid--3">
            @foreach($operationCards as $c => $card)
                @php
                    $m = $metrics[$card['key']];
                    $d = $delta($card['key']);
                    $missing = $m['total'] - $m['done'];
                @endphp
                <article class="fd-card fd-card--metric fd-rise" style="--i: {{ 5 + $c }}" data-fd-metric="{{ $card['key'] }}">
                    <div class="fd-card__head">
                        <span class="fd-card__icon"><i class="bi {{ $card['icon'] }}"></i></span>
                        <div class="fd-card__titles">
                            <div class="fd-card__title">{{ $card['title'] }}</div>
                            <div class="fd-card__lead">{{ $card['lead'] }}</div>
                        </div>
                        @if($d !== null)
                            <span @class(['fd-delta', 'is-up' => $d > 0, 'is-down' => $d < 0]) title="Zmiana względem: {{ $previousLabel }}">
                                <i class="bi {{ $d > 0 ? 'bi-arrow-up-right' : ($d < 0 ? 'bi-arrow-down-right' : 'bi-dash') }}"></i>{{ $d > 0 ? '+' : '' }}{{ $d }} pp
                            </span>
                        @endif
                    </div>

                    <div class="fd-percent font-mono">
                        <span data-fd-count="{{ $m['percent'] }}" data-fd-delay="{{ 200 + $c * 120 }}">{{ $m['percent'] }}</span><small>%</small>
                    </div>
                    <div class="fd-bar" role="progressbar" aria-valuenow="{{ $m['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                        <span class="fd-bar__fill" data-fd-p="{{ $m['percent'] }}" style="--fd-p: {{ $m['percent'] }}; --d: {{ 200 + $c * 120 }}ms"></span>
                    </div>
                    <div class="fd-card__split">
                        <span><b class="font-mono">{{ $m['done'] }}</b> z <b class="font-mono">{{ $m['total'] }}</b> operacji</span>
                        @if($m['total'] > 0)
                            <span @class(['fd-missing', 'is-done' => $missing === 0])>
                                @if($missing === 0)
                                    <i class="bi bi-check2-circle"></i> komplet
                                @else
                                    {{ $missing }} do uzupełnienia
                                @endif
                            </span>
                        @endif
                    </div>

                    @if($missing > 0)
                        <a href="{{ $card['href'] }}" class="fd-card__cta">
                            Uzupełnij braki <i class="bi bi-arrow-right"></i>
                        </a>
                    @endif
                </article>
            @endforeach
        </div>

        {{-- Spółka po spółce --}}
        @if(! empty($report['companies']))
            <div class="fd-section fd-rise" style="--i: 8">
                <span class="fd-section__index font-mono">03</span>
                <span class="fd-section__title">Spółka po spółce</span>
                <span class="fd-section__line"></span>
            </div>
            <div class="fd-card fd-card--table fd-rise" style="--i: 9">
                <div class="table-responsive">
                    <table class="fd-table">
                        <thead>
                            <tr>
                                <th>Spółka</th>
                                <th>Wyciąg</th>
                                <th>KSeF</th>
                                <th class="text-end">Operacje</th>
                                <th>Dokument</th>
                                <th>Kategoria</th>
                                <th>Koszt w systemie</th>
                            </tr>
                        </thead>
                        <tbody data-cl-reveal-rows>
                            @foreach($report['companies'] as $company)
                                <tr>
                                    <td class="fd-table__name">{{ $company['name'] }}</td>
                                    <td data-label="Wyciąg">
                                        <span class="fd-pill is-{{ $company['statement']['state'] }}" title="{{ ($company['statement']['accounts'] ?? 0) > 0 ? 'Wczytane rachunki: '.$company['statement']['covered'].' z '.$company['statement']['accounts'] : 'Brak aktywnych rachunków' }}">
                                            <span class="fd-chip__dot"></span>{{ $statementLabel($company['statement']) }}
                                        </span>
                                    </td>
                                    <td data-label="KSeF">
                                        <span class="fd-pill is-{{ $company['ksef']['state'] === 'skip' ? 'ok' : $company['ksef']['state'] }}">
                                            <span class="fd-chip__dot"></span>
                                            @if($company['ksef']['state'] === 'ok')
                                                {{ $company['ksef']['invoices'].' '.$plural($company['ksef']['invoices'], 'faktura', 'faktury', 'faktur') }}
                                            @elseif($company['ksef']['state'] === 'skip')
                                                Poza KSeF
                                            @else
                                                Niepobrany
                                            @endif
                                        </span>
                                    </td>
                                    <td data-label="Operacje" class="text-end font-mono">{{ $company['operations'] }}</td>
                                    @foreach(['documents', 'categories', 'system'] as $key)
                                        @php $cm = $company[$key]; @endphp
                                        <td data-label="{{ ['documents' => 'Dokument', 'categories' => 'Kategoria', 'system' => 'Koszt w systemie'][$key] }}">
                                            @if($cm['total'] === 0)
                                                <span class="fd-table__empty">—</span>
                                            @else
                                                <div @class(['fd-mini', 'is-done' => $cm['done'] === $cm['total']])>
                                                    <span class="fd-mini__rail"><span class="fd-mini__fill" data-fd-p="{{ $cm['percent'] }}" style="--fd-p: {{ $cm['percent'] }}"></span></span>
                                                    <span class="fd-mini__pct font-mono">{{ $cm['percent'] }}%</span>
                                                    <span class="fd-mini__of font-mono">{{ $cm['done'] }}/{{ $cm['total'] }}</span>
                                                </div>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <div class="fd-card fd-empty fd-rise" style="--i: 8">
                <i class="bi bi-buildings"></i>
                <div>Brak spółek aktywnych w tym miesiącu.</div>
            </div>
        @endif
    </div>

    <style>
        .fd { --fd-ok: #34d399; --fd-warn: #fbbf24; --fd-bad: #f87171; --fd-text: #f1f5f9; --fd-soft: #cbd5e1; --fd-muted: #94a3b8; color: var(--fd-text); }

        .fd-nav {
            display: flex; align-items: center; gap: 0.55rem; width: 100%;
            padding: 0.55rem 0.75rem;
            border: 1px solid var(--glass-border); border-radius: 16px;
            background: rgba(13, 18, 30, 0.45);
        }
        .fd-nav__btn {
            width: 2rem; height: 2rem; border-radius: 10px;
            border: 1px solid var(--glass-border); background: rgba(255, 255, 255, 0.03);
            color: var(--fd-text); display: inline-flex; align-items: center; justify-content: center;
        }
        .fd-nav__btn:hover { border-color: rgba(96, 165, 250, 0.45); background: rgba(59, 130, 246, 0.12); }
        .fd-nav__label { display: flex; flex-direction: column; align-items: center; flex: 1; min-width: 0; text-align: center; }
        .fd-nav__hint { font-size: 0.62rem; font-weight: 650; letter-spacing: 0.08em; text-transform: uppercase; color: var(--fd-muted); }
        .fd-nav__value { font-size: 1.05rem; font-weight: 650; color: #fff; }

        .fd-stage { display: flex; flex-direction: column; gap: 1rem; transition: opacity 0.2s ease; }
        .fd-stage.is-loading { opacity: 0.55; }

        .fd-rise { animation: fd-rise 0.7s cubic-bezier(0.2, 0.8, 0.2, 1) both; animation-delay: calc(var(--i, 0) * 70ms); }
        @keyframes fd-rise { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }

        /* Hero */
        .fd-hero {
            position: relative; overflow: hidden; isolation: isolate;
            display: grid; grid-template-columns: minmax(0, 1.4fr) auto minmax(0, 1fr); gap: 2rem; align-items: center;
            padding: 2rem 2.25rem; border-radius: 22px;
            border: 1px solid rgba(148, 163, 184, 0.18);
            background: linear-gradient(160deg, rgba(30, 41, 59, 0.55), rgba(15, 23, 42, 0.35));
        }
        .fd-hero::before {
            content: ""; position: absolute; inset: 0 0 auto 0; height: 2px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
        }
        .fd-hero__glow { position: absolute; z-index: -1; border-radius: 50%; filter: blur(60px); opacity: 0.35; pointer-events: none; }
        .fd-hero__glow--a { width: 340px; height: 340px; left: -80px; top: -140px; background: var(--primary); animation: fd-drift 14s ease-in-out infinite alternate; }
        .fd-hero__glow--b { width: 300px; height: 300px; right: -60px; bottom: -160px; background: var(--accent); animation: fd-drift 18s ease-in-out infinite alternate-reverse; }
        @keyframes fd-drift { from { transform: translate(0, 0) scale(1); } to { transform: translate(60px, 30px) scale(1.15); } }

        .fd-eyebrow {
            display: inline-flex; align-items: center; gap: 0.5rem;
            font-size: 0.72rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--fd-soft);
        }
        .fd-eyebrow__dot { width: 0.5rem; height: 0.5rem; border-radius: 50%; background: var(--fd-ok); box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.6); animation: fd-pulse 2.4s ease-out infinite; }
        @keyframes fd-pulse { 0% { box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.55); } 70%, 100% { box-shadow: 0 0 0 10px rgba(52, 211, 153, 0); } }
        .fd-hero__title { margin-top: 0.4rem; font-size: clamp(2.1rem, 4.6vw, 3.6rem); font-weight: 700; line-height: 1.02; letter-spacing: -0.03em; color: #fff; }
        .fd-hero__lead { margin: 0.75rem 0 0; font-size: 1.02rem; color: var(--fd-soft); max-width: 36rem; }
        .fd-hero__lead .font-mono { color: #fff; font-weight: 600; }
        .fd-hero__facts { display: flex; flex-wrap: wrap; gap: 0.6rem; margin-top: 1.25rem; }
        .fd-fact {
            display: flex; flex-direction: column; gap: 0.1rem; min-width: 7.5rem;
            padding: 0.6rem 0.85rem; border-radius: 14px;
            border: 1px solid rgba(148, 163, 184, 0.16); background: rgba(15, 23, 42, 0.35);
        }
        .fd-fact__value { font-size: 1.35rem; font-weight: 700; color: #fff; line-height: 1.1; }
        .fd-fact__label { font-size: 0.74rem; color: var(--fd-muted); }

        .fd-hero__score { display: flex; flex-direction: column; align-items: center; gap: 0.6rem; }
        .fd-hero__score-note { font-size: 0.75rem; color: var(--fd-muted); text-align: center; }

        /* Ring */
        .fd-ring { position: relative; flex: none; }
        .fd-ring--xl { width: 13.5rem; height: 13.5rem; }
        .fd-ring--md { width: 7.25rem; height: 7.25rem; }
        .fd-ring svg { width: 100%; height: 100%; transform: rotate(-90deg); overflow: visible; }
        .fd-ring__track { fill: none; stroke: rgba(148, 163, 184, 0.14); stroke-width: 9; }
        .fd-ring__bar {
            fill: none; stroke-width: 9; stroke-linecap: round;
            stroke-dasharray: 100; stroke-dashoffset: calc(100 - var(--fd-p, 0));
            transition: stroke-dashoffset 1.5s cubic-bezier(0.22, 1, 0.36, 1);
            filter: drop-shadow(0 0 6px rgba(139, 92, 246, 0.45));
        }
        .fd-ring--md .fd-ring__track, .fd-ring--md .fd-ring__bar { stroke-width: 11; }
        .fd-ring__center { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .fd-ring__value { font-size: 3.2rem; font-weight: 700; color: #fff; line-height: 1; letter-spacing: -0.04em; }
        .fd-ring__value small { font-size: 0.45em; color: var(--fd-soft); margin-left: 0.1em; }
        .fd-ring__value--md { font-size: 1.65rem; }
        .fd-ring__caption { margin-top: 0.3rem; font-size: 0.72rem; font-weight: 650; letter-spacing: 0.12em; text-transform: uppercase; color: var(--fd-muted); }

        /* Trend */
        .fd-trend { align-self: stretch; display: flex; flex-direction: column; gap: 0.6rem; min-width: 0; }
        .fd-trend__head { font-size: 0.72rem; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: var(--fd-muted); }
        .fd-trend__bars { flex: 1; display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 0.5rem; align-items: end; min-height: 10rem; }
        .fd-trend__col { display: flex; flex-direction: column; align-items: center; gap: 0.35rem; height: 100%; }
        .fd-trend__pct { font-size: 0.72rem; color: var(--fd-soft); }
        .fd-trend__rail { position: relative; flex: 1; width: 100%; max-width: 2.4rem; border-radius: 10px; background: rgba(148, 163, 184, 0.1); overflow: hidden; min-height: 6rem; }
        .fd-trend__fill {
            position: absolute; inset: auto 0 0 0; height: calc(var(--fd-p, 0) * 1%);
            border-radius: 10px; background: rgba(148, 163, 184, 0.35);
            transition: height 1.2s cubic-bezier(0.22, 1, 0.36, 1); transition-delay: var(--d, 0ms);
        }
        .fd-trend__col.is-current .fd-trend__fill { background: linear-gradient(135deg, var(--primary), var(--accent)); box-shadow: 0 0 18px rgba(139, 92, 246, 0.45); }
        .fd-trend__col.is-current .fd-trend__pct { color: #fff; font-weight: 700; }
        .fd-trend__label { font-size: 0.72rem; color: var(--fd-muted); }
        .fd-trend__col.is-current .fd-trend__label { color: #fff; font-weight: 650; }

        /* Section label */
        .fd-section { display: flex; align-items: center; gap: 0.75rem; margin-top: 0.75rem; }
        .fd-section__index { font-size: 0.75rem; color: var(--fd-muted); }
        .fd-section__title { font-size: 1.05rem; font-weight: 650; color: #fff; white-space: nowrap; }
        .fd-section__line { flex: 1; height: 1px; background: linear-gradient(90deg, rgba(148, 163, 184, 0.3), transparent); }

        /* Cards */
        .fd-grid { display: grid; gap: 1rem; }
        .fd-grid--2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .fd-grid--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .fd-card {
            position: relative; overflow: hidden;
            display: flex; flex-direction: column; gap: 1rem;
            padding: 1.35rem 1.4rem; border-radius: 20px;
            border: 1px solid rgba(148, 163, 184, 0.16);
            background: linear-gradient(160deg, rgba(30, 41, 59, 0.45), rgba(15, 23, 42, 0.3));
            transition: transform 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease;
        }
        .fd-card:not(.fd-card--table):hover { transform: translateY(-3px); border-color: rgba(139, 92, 246, 0.4); box-shadow: 0 18px 40px -20px rgba(139, 92, 246, 0.55); }
        .fd-card::before {
            content: ""; position: absolute; inset: 0 0 auto 0; height: 2px; opacity: 0;
            background: linear-gradient(135deg, var(--primary), var(--accent)); transition: opacity 0.25s ease;
        }
        .fd-card:hover::before { opacity: 1; }
        .fd-card__head { display: flex; align-items: flex-start; gap: 0.8rem; }
        .fd-card__icon {
            flex: none; width: 2.6rem; height: 2.6rem; border-radius: 13px;
            display: inline-flex; align-items: center; justify-content: center; font-size: 1.15rem; color: #fff;
            background: rgba(99, 102, 241, 0.16); border: 1px solid rgba(129, 140, 248, 0.3);
        }
        .fd-card__titles { flex: 1; min-width: 0; }
        .fd-card__title { font-size: 1.05rem; font-weight: 650; color: #fff; }
        .fd-card__lead { font-size: 0.82rem; color: var(--fd-muted); }
        .fd-card__body { display: flex; align-items: center; gap: 1.25rem; }
        .fd-card__figure { min-width: 0; }
        .fd-big { font-size: 3rem; font-weight: 700; line-height: 1; color: #fff; letter-spacing: -0.04em; }
        .fd-big__of { font-size: 0.5em; color: var(--fd-muted); margin-left: 0.1em; }
        .fd-card__caption { margin-top: 0.35rem; font-size: 0.85rem; color: var(--fd-soft); }
        .fd-card__note { color: var(--fd-warn); }
        .fd-card__cta {
            align-self: flex-start; margin-top: auto;
            display: inline-flex; align-items: center; gap: 0.4rem;
            font-size: 0.85rem; font-weight: 600; color: #e2e8f0; text-decoration: none;
            padding: 0.4rem 0.8rem; border-radius: 10px;
            border: 1px solid rgba(148, 163, 184, 0.22); background: rgba(255, 255, 255, 0.03);
        }
        .fd-card__cta i { transition: transform 0.2s ease; }
        .fd-card__cta:hover { color: #fff; border-color: rgba(139, 92, 246, 0.5); background: rgba(139, 92, 246, 0.12); }
        .fd-card__cta:hover i { transform: translateX(3px); }

        .fd-delta {
            flex: none; display: inline-flex; align-items: center; gap: 0.2rem;
            font-size: 0.75rem; font-weight: 650; padding: 0.2rem 0.5rem; border-radius: 999px;
            color: var(--fd-soft); background: rgba(148, 163, 184, 0.12);
        }
        .fd-delta.is-up { color: var(--fd-ok); background: rgba(52, 211, 153, 0.12); }
        .fd-delta.is-down { color: var(--fd-bad); background: rgba(248, 113, 113, 0.12); }

        .fd-chips { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 0.4rem; }
        .fd-chip, .fd-pill {
            display: inline-flex; align-items: center; gap: 0.4rem;
            font-size: 0.78rem; font-weight: 550; color: #e2e8f0;
            padding: 0.25rem 0.6rem; border-radius: 999px;
            border: 1px solid rgba(148, 163, 184, 0.2); background: rgba(15, 23, 42, 0.4);
            white-space: nowrap;
        }
        .fd-chip__dot { width: 0.45rem; height: 0.45rem; border-radius: 50%; background: var(--fd-muted); flex: none; }
        .is-ok > .fd-chip__dot { background: var(--fd-ok); box-shadow: 0 0 8px rgba(52, 211, 153, 0.7); }
        .is-partial > .fd-chip__dot { background: var(--fd-warn); }
        .is-gap > .fd-chip__dot { background: var(--fd-bad); }
        .fd-chip.is-ok, .fd-pill.is-ok { border-color: rgba(52, 211, 153, 0.3); }
        .fd-chip.is-gap, .fd-pill.is-gap { border-color: rgba(248, 113, 113, 0.3); }
        .fd-chip.is-partial, .fd-pill.is-partial { border-color: rgba(251, 191, 36, 0.3); }

        .fd-percent { font-size: 3.6rem; font-weight: 700; line-height: 1; color: #fff; letter-spacing: -0.05em; }
        .fd-percent small { font-size: 0.42em; color: var(--fd-soft); margin-left: 0.08em; }
        .fd-bar { height: 0.65rem; border-radius: 999px; background: rgba(148, 163, 184, 0.12); overflow: hidden; }
        .fd-bar__fill {
            display: block; height: 100%; width: calc(var(--fd-p, 0) * 1%); border-radius: inherit;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            box-shadow: 0 0 14px rgba(139, 92, 246, 0.5);
            transition: width 1.4s cubic-bezier(0.22, 1, 0.36, 1); transition-delay: var(--d, 0ms);
        }
        .fd-card__split { display: flex; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap; font-size: 0.86rem; color: var(--fd-soft); }
        .fd-card__split b { color: #fff; font-weight: 650; }
        .fd-missing { color: var(--fd-warn); font-weight: 600; }
        .fd-missing.is-done { color: var(--fd-ok); }

        /* Table */
        .fd-card--table { padding: 0.5rem 0.75rem; }
        .fd-table { width: 100%; border-collapse: collapse; }
        .fd-table th {
            font-size: 0.68rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--fd-muted);
            padding: 0.75rem 0.65rem; border-bottom: 1px solid rgba(148, 163, 184, 0.16); white-space: nowrap;
        }
        .fd-table td { padding: 0.7rem 0.65rem; border-bottom: 1px solid rgba(148, 163, 184, 0.08); color: #e2e8f0; vertical-align: middle; }
        .fd-table tbody tr:last-child td { border-bottom: 0; }
        .fd-table tbody tr { transition: background 0.2s ease; }
        .fd-table tbody tr:hover { background: rgba(148, 163, 184, 0.06); }
        .fd-table__name { font-weight: 650; color: #fff; }
        .fd-table__empty { color: var(--fd-muted); }
        .fd-mini { display: grid; grid-template-columns: minmax(3.5rem, 1fr) auto auto; align-items: center; gap: 0.5rem; min-width: 10rem; }
        .fd-mini__rail { height: 0.4rem; border-radius: 999px; background: rgba(148, 163, 184, 0.12); overflow: hidden; }
        .fd-mini__fill {
            display: block; height: 100%; width: calc(var(--fd-p, 0) * 1%); border-radius: inherit;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            transition: width 1.2s cubic-bezier(0.22, 1, 0.36, 1) 0.3s;
        }
        .fd-mini.is-done .fd-mini__fill { background: var(--fd-ok); }
        .fd-mini__pct { font-size: 0.82rem; font-weight: 650; color: #fff; min-width: 2.6rem; text-align: right; }
        .fd-mini__of { font-size: 0.72rem; color: var(--fd-muted); }

        .fd-empty { align-items: center; text-align: center; color: var(--fd-soft); padding: 2.5rem; }
        .fd-empty i { font-size: 2rem; color: var(--fd-muted); }

        @media (max-width: 1199.98px) {
            .fd-hero { grid-template-columns: minmax(0, 1fr) auto; }
            .fd-trend { grid-column: 1 / -1; }
            .fd-trend__bars { min-height: 8rem; }
            .fd-grid--3 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 767.98px) {
            .fd-hero { grid-template-columns: 1fr; padding: 1.5rem 1.25rem; gap: 1.5rem; }
            .fd-hero__score { order: -1; }
            .fd-ring--xl { width: 11rem; height: 11rem; }
            .fd-ring__value { font-size: 2.6rem; }
            .fd-grid--2, .fd-grid--3 { grid-template-columns: 1fr; }
            .fd-card__body { gap: 1rem; }
            .fd-big { font-size: 2.4rem; }
            .fd-percent { font-size: 3rem; }

            .fd-table thead { display: none; }
            .fd-table, .fd-table tbody, .fd-table tr { display: block; width: 100%; }
            .fd-table tr { border: 1px solid rgba(148, 163, 184, 0.16); border-radius: 14px; margin: 0.5rem 0; padding: 0.15rem 0.85rem; }
            .fd-table td { display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; padding: 0.5rem 0; border-bottom: 1px solid rgba(148, 163, 184, 0.08); }
            .fd-table td::before { content: attr(data-label); font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--fd-muted); }
            .fd-table td.fd-table__name::before { content: none; }
            .fd-table tbody tr td:last-child { border-bottom: 0; }
            .fd-mini { min-width: 0; width: 60%; }
        }

        @media (prefers-reduced-motion: reduce) {
            .fd-rise, .fd-hero__glow, .fd-eyebrow__dot { animation: none !important; }
            .fd-ring__bar, .fd-bar__fill, .fd-trend__fill, .fd-mini__fill, .fd-card, .fd-card__cta i { transition: none !important; }
        }
    </style>
</div>
