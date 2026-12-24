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

    @include('finance-dashboard._styles')
</div>
