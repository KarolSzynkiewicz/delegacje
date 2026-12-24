@php
    $plural = function (int $n, string $one, string $few, string $many): string {
        if ($n === 1) {
            return $one;
        }
        $mod10 = $n % 10;
        $mod100 = $n % 100;

        return ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) ? $few : $many;
    };
    $money = function (float $amount, string $currency = ''): string {
        $sign = $amount < 0 ? '−' : '';
        $formatted = number_format(abs($amount), 0, ',', ' ');

        return $sign.$formatted.($currency !== '' ? ' '.$currency : '');
    };
    $delta = function (float $current, float $previous): ?float {
        if (abs($previous) < 0.01) {
            return null;
        }

        return round(($current - $previous) / abs($previous) * 100, 1);
    };
    $deltaText = function (?float $d): ?string {
        if ($d === null) {
            return null;
        }

        return ($d > 0 ? '+' : '').(abs($d) > 999 ? ($d > 0 ? '>999' : '<-999') : $d);
    };
    $currency = $report['currency'];
    $costDelta = $delta($report['total_cost'], $previous['total_cost']);
    $incomeDelta = $delta($report['income'], $previous['income']);
    $maxTrend = max(1, collect($report['trend'])->max(fn ($p) => max($p['cost'], $p['income'])));
    $qualityLabels = [
        'manual' => ['icon' => 'bi-hand-index-thumb', 'label' => 'Ustawione ręcznie'],
        'inherited' => ['icon' => 'bi-link-45deg', 'label' => 'Odziedziczone z kosztu'],
        'unclassified' => ['icon' => 'bi-question-diamond', 'label' => 'Bez kategorii'],
    ];
    $docLabels = [
        'with_invoice' => ['icon' => 'bi-receipt', 'label' => 'Z załączoną fakturą', 'css' => 'invoice'],
        'with_ksef' => ['icon' => 'bi-file-earmark-check', 'label' => 'Powiązane z KSeF', 'css' => 'ksef'],
        'undocumented' => ['icon' => 'bi-file-earmark-excel', 'label' => 'Bez faktury i bez KSeF', 'css' => 'undoc'],
    ];
    $activePct = $report['stats']['days_in_month'] > 0
        ? round($report['stats']['active_days'] / $report['stats']['days_in_month'] * 100)
        : 0;
@endphp

<div class="fd fd-pnl">
    <div class="fd-nav mb-3">
        <button type="button" class="fd-nav__btn" wire:click="previousMonth" title="Poprzedni miesiąc" aria-label="Poprzedni miesiąc">
            <i class="bi bi-chevron-left"></i>
        </button>
        <div class="fd-nav__label">
            <span class="fd-nav__hint">Finanse za miesiąc</span>
            <span class="fd-nav__value">{{ $periodLabel }}</span>
        </div>
        @if(! $isCurrentPeriod)
            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="goToCurrentMonth">Bieżący</button>
        @endif
        <button type="button" class="fd-nav__btn" wire:click="nextMonth" title="Następny miesiąc" aria-label="Następny miesiąc">
            <i class="bi bi-chevron-right"></i>
        </button>
        <select wire:model.live="companyFilter" class="form-select form-select-sm fd-nav__select" aria-label="Spółka">
            <option value="">Wszystkie spółki</option>
            @foreach($companies as $company)
                <option value="{{ $company->id }}">{{ $company->name }}</option>
            @endforeach
        </select>
    </div>

    <div class="fd-stage" wire:key="fd-pnl-stage-{{ $report['period'] }}-{{ $companyFilter }}" x-data x-init="window.clFinanceStage && window.clFinanceStage($el)" wire:loading.class="is-loading">

        {{-- Hero: koszty / wpływy / saldo --}}
        <section class="fd-hero fd-hero--pnl fd-rise" style="--i: 0">
            <div class="fd-hero__glow fd-hero__glow--a" aria-hidden="true"></div>
            <div class="fd-hero__glow fd-hero__glow--b" aria-hidden="true"></div>

            <div class="fd-hero__copy">
                <div class="fd-eyebrow"><span class="fd-eyebrow__dot"></span>P&L z klasyfikacji wyciągów</div>
                <div class="fd-hero__title font-mono">{{ $money($report['total_cost']) }}<small class="fd-hero__ccy">{{ $currency }}</small></div>
                <p class="fd-hero__lead">
                    Koszty z <span class="font-mono">{{ $report['operations'] }}</span>
                    operacji bankowych w {{ $periodLabel }}
                    @if($costDelta !== null)
                        <span @class(['fd-delta', 'ms-1', 'is-up' => $costDelta > 0, 'is-down' => $costDelta < 0])>
                            <i class="bi {{ $costDelta > 0 ? 'bi-arrow-up-right' : ($costDelta < 0 ? 'bi-arrow-down-right' : 'bi-dash') }}"></i>{{ $deltaText($costDelta) }}% mdm
                        </span>
                    @endif
                </p>
                @if(! empty($report['other_currencies']))
                    <p class="fd-hero__note">
                        <i class="bi bi-info-circle"></i> Pominięto inne waluty:
                        @foreach($report['other_currencies'] as $oc)
                            {{ $money($oc['amount'], $oc['currency']) }}@if(! $loop->last), @endif
                        @endforeach
                    </p>
                @endif
            </div>

            <div class="fd-hero__facts fd-hero__facts--pnl">
                <div class="fd-fact fd-fact--income">
                    <span class="fd-fact__label">Wpływy</span>
                    <span class="fd-fact__value font-mono">{{ $money($report['income']) }} {{ $currency }}</span>
                    @if($incomeDelta !== null)
                        <span @class(['fd-delta', 'fd-delta--sm', 'is-up' => $incomeDelta > 0, 'is-down' => $incomeDelta < 0])>{{ $deltaText($incomeDelta) }}%</span>
                    @endif
                </div>
                <div class="fd-fact fd-fact--net">
                    <span class="fd-fact__label">Saldo netto</span>
                    <span @class(['fd-fact__value', 'font-mono', 'is-neg' => $report['net'] < 0])>{{ $money($report['net']) }} {{ $currency }}</span>
                </div>
                <div class="fd-fact" title="Obciążenia oznaczone jako nieistotne finansowo — poza P&L">
                    <span class="fd-fact__label">Pominięte (nieistotne)</span>
                    <span class="fd-fact__value font-mono">{{ $report['irrelevant']['count'] }} <small>· {{ $money($report['irrelevant']['amount']) }} {{ $currency }}</small></span>
                </div>
            </div>
        </section>

        {{-- 01 Jakość klasyfikacji --}}
        <div class="fd-section fd-rise" style="--i: 1">
            <span class="fd-section__index font-mono">01</span>
            <span class="fd-section__title">Jakość klasyfikacji</span>
            <span class="fd-section__line"></span>
        </div>
        <div class="fd-grid fd-grid--3">
            @foreach($qualityLabels as $qKey => $qMeta)
                @php $q = $report['quality'][$qKey]; @endphp
                <article class="fd-card fd-card--metric fd-rise" style="--i: {{ 2 + $loop->index }}">
                    <div class="fd-card__head">
                        <span class="fd-card__icon"><i class="bi {{ $qMeta['icon'] }}"></i></span>
                        <div class="fd-card__titles">
                            <div class="fd-card__title">{{ $qMeta['label'] }}</div>
                            <div class="fd-card__lead">{{ $q['count'] }} {{ $plural($q['count'], 'linia', 'linie', 'linii') }} P&L</div>
                        </div>
                    </div>
                    <div class="fd-percent font-mono">
                        <span data-fd-count="{{ (int) $q['percent'] }}" data-fd-delay="{{ 150 + $loop->index * 100 }}">{{ (int) $q['percent'] }}</span><small>%</small>
                    </div>
                    <div class="fd-bar" role="progressbar" aria-valuenow="{{ $q['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                        <span @class(['fd-bar__fill', 'is-' . $qKey]) data-fd-p="{{ $q['percent'] }}" style="--fd-p: {{ $q['percent'] }}; --d: {{ 150 + $loop->index * 100 }}ms"></span>
                    </div>
                    <div class="fd-card__split">
                        <span class="font-mono">{{ $money($q['amount']) }} {{ $currency }}</span>
                        @if($qKey === 'unclassified' && $q['count'] > 0)
                            <a href="{{ route('bank-transactions.index', ['period' => $report['period'], 'classificationFilter' => 'missing']) }}" class="fd-missing">Uzupełnij <i class="bi bi-arrow-right"></i></a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        {{-- 02 Dokumentacja --}}
        <div class="fd-section fd-rise" style="--i: 5">
            <span class="fd-section__index font-mono">02</span>
            <span class="fd-section__title">Dokumentacja</span>
            <span class="fd-section__line"></span>
        </div>
        <div class="fd-grid fd-grid--3">
            @foreach($docLabels as $dKey => $dMeta)
                @php $d = $report['documentation'][$dKey]; @endphp
                <article class="fd-card fd-card--metric fd-rise" style="--i: {{ 6 + $loop->index }}">
                    <div class="fd-card__head">
                        <span class="fd-card__icon"><i class="bi {{ $dMeta['icon'] }}"></i></span>
                        <div class="fd-card__titles">
                            <div class="fd-card__title">{{ $dMeta['label'] }}</div>
                            <div class="fd-card__lead">{{ $d['count'] }} {{ $plural($d['count'], 'linia', 'linie', 'linii') }} P&L</div>
                        </div>
                    </div>
                    <div class="fd-percent font-mono">
                        <span data-fd-count="{{ (int) $d['percent'] }}" data-fd-delay="{{ 150 + $loop->index * 100 }}">{{ (int) $d['percent'] }}</span><small>%</small>
                    </div>
                    <div class="fd-bar" role="progressbar" aria-valuenow="{{ $d['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                        <span @class(['fd-bar__fill', 'is-' . $dMeta['css']]) data-fd-p="{{ $d['percent'] }}" style="--fd-p: {{ $d['percent'] }}; --d: {{ 150 + $loop->index * 100 }}ms"></span>
                    </div>
                    <div class="fd-card__split">
                        <span class="font-mono">{{ $money($d['amount']) }} {{ $currency }}</span>
                        @if($dKey === 'undocumented' && $d['count'] > 0)
                            <a href="{{ route('bank-transactions.index', ['period' => $report['period'], 'invoiceFileFilter' => 'no', 'ksefFilter' => 'no']) }}" class="fd-missing">Uzupełnij <i class="bi bi-arrow-right"></i></a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        {{-- 03 Gdzie idą pieniądze --}}
        <div class="fd-section fd-rise" style="--i: 9">
            <span class="fd-section__index font-mono">03</span>
            <span class="fd-section__title">Gdzie idą pieniądze</span>
            <span class="fd-section__line"></span>
        </div>
        <div class="fd-grid fd-grid--3 fd-grid--ranks">
            @php
                $rankSections = [
                    ['title' => 'Wg kategorii', 'icon' => 'bi-tags', 'rows' => $report['categories'], 'href' => fn ($row) => $row['key'] === \App\Support\CostTaxonomy::UNCATEGORIZED
                        ? route('bank-transactions.index', ['period' => $report['period'], 'classificationFilter' => 'missing'])
                        : route('bank-transactions.index', ['period' => $report['period'], 'categoryFilter' => $row['key']])],
                    ['title' => 'Wg MPK', 'icon' => 'bi-diagram-3', 'rows' => $report['mpk'], 'href' => fn ($row) => null],
                    ['title' => 'Top kontrahenci', 'icon' => 'bi-person-lines-fill', 'rows' => $report['counterparties'], 'href' => fn ($row) => route('bank-transactions.index', ['period' => $report['period'], 'party' => $row['key']])],
                ];
            @endphp
            @foreach($rankSections as $rs => $section)
                <article class="fd-card fd-card--rank fd-rise" style="--i: {{ 10 + $rs }}">
                    <div class="fd-card__head">
                        <span class="fd-card__icon"><i class="bi {{ $section['icon'] }}"></i></span>
                        <div class="fd-card__titles">
                            <div class="fd-card__title">{{ $section['title'] }}</div>
                        </div>
                    </div>
                    @if(empty($section['rows']))
                        <div class="fd-rank__empty">Brak sklasyfikowanych operacji w tym miesiącu.</div>
                    @else
                        <ul class="fd-rank" data-cl-reveal-items>
                            @foreach($section['rows'] as $row)
                                @php $href = $row['key'] !== '__other__' ? $section['href']($row) : null; @endphp
                                <li class="fd-rank__item" wire:key="rank-{{ $rs }}-{{ $row['key'] }}">
                                    @if($href)
                                        <a href="{{ $href }}" class="fd-rank__label" title="{{ $row['label'] }}">{{ $row['label'] }}</a>
                                    @else
                                        <span class="fd-rank__label" title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                                    @endif
                                    <span class="fd-rank__amount font-mono">{{ $money($row['amount']) }}</span>
                                    <span class="fd-rank__rail"><span class="fd-rank__fill" data-fd-p="{{ $row['percent'] }}" style="--fd-p: {{ $row['percent'] }}"></span></span>
                                    <span class="fd-rank__pct font-mono">{{ $row['percent'] }}%</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @endforeach
        </div>

        {{-- 04 Struktura kosztów --}}
        <div class="fd-section fd-rise" style="--i: 13">
            <span class="fd-section__index font-mono">04</span>
            <span class="fd-section__title">Struktura kosztów</span>
            <span class="fd-section__line"></span>
        </div>
        @php
            $structureSections = collect([
                ['title' => 'Wg grupy kosztów', 'icon' => 'bi-diagram-2', 'rows' => $report['groups'], 'href' => fn ($row) => route('bank-transactions.index', ['period' => $report['period'], 'categoryGroupFilter' => $row['key']])],
                ['title' => 'Wg typu operacji', 'icon' => 'bi-credit-card-2-front', 'rows' => $report['operation_types'], 'href' => fn ($row) => null],
                ['title' => 'Wg spółki', 'icon' => 'bi-building', 'rows' => $report['companies'], 'href' => fn ($row) => $row['url'] ?? null],
            ])->when($companyFilter !== '', fn ($c) => $c->reject(fn ($s) => $s['title'] === 'Wg spółki'))->values();
        @endphp
        <div @class(['fd-grid', 'fd-grid--ranks', $structureSections->count() === 3 ? 'fd-grid--3' : 'fd-grid--2'])>
            @foreach($structureSections as $rs => $section)
                <article class="fd-card fd-card--rank fd-rise" style="--i: {{ 14 + $rs }}">
                    <div class="fd-card__head">
                        <span class="fd-card__icon"><i class="bi {{ $section['icon'] }}"></i></span>
                        <div class="fd-card__titles">
                            <div class="fd-card__title">{{ $section['title'] }}</div>
                        </div>
                    </div>
                    @if(empty($section['rows']))
                        <div class="fd-rank__empty">Brak sklasyfikowanych operacji w tym miesiącu.</div>
                    @else
                        <ul class="fd-rank" data-cl-reveal-items>
                            @foreach($section['rows'] as $row)
                                @php $href = $row['key'] !== '__other__' ? $section['href']($row) : null; @endphp
                                <li class="fd-rank__item" wire:key="struct-{{ $rs }}-{{ $row['key'] }}">
                                    @if($href)
                                        <a href="{{ $href }}" class="fd-rank__label" title="{{ $row['label'] }}">{{ $row['label'] }}</a>
                                    @else
                                        <span class="fd-rank__label" title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                                    @endif
                                    <span class="fd-rank__amount font-mono">{{ $money($row['amount']) }}</span>
                                    <span class="fd-rank__rail"><span class="fd-rank__fill" data-fd-p="{{ $row['percent'] }}" style="--fd-p: {{ $row['percent'] }}"></span></span>
                                    <span class="fd-rank__pct font-mono">{{ $row['percent'] }}%</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @endforeach
        </div>

        {{-- 05 Dotyczy --}}
        <div class="fd-section fd-rise" style="--i: 17">
            <span class="fd-section__index font-mono">05</span>
            <span class="fd-section__title">Dotyczy — projekty, pojazdy, pracownicy…</span>
            <span class="fd-section__line"></span>
        </div>
        <article class="fd-card fd-card--rank fd-rise fd-card--concerns" style="--i: 18">
            @if(empty($report['concerns']))
                <div class="fd-rank__empty">Brak przypisań w tym miesiącu.</div>
            @else
                <ul class="fd-rank fd-rank--cols" data-cl-reveal-items>
                    @foreach($report['concerns'] as $row)
                        <li class="fd-rank__item" wire:key="concern-{{ $row['key'] }}">
                            @if(! empty($row['url']))
                                <a href="{{ $row['url'] }}" class="fd-rank__label" title="{{ $row['label'] }}">{{ $row['label'] }}</a>
                            @else
                                <span class="fd-rank__label" title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                            @endif
                            <span class="fd-rank__amount font-mono">{{ $money($row['amount']) }}</span>
                            <span class="fd-rank__rail"><span class="fd-rank__fill" data-fd-p="{{ $row['percent'] }}" style="--fd-p: {{ $row['percent'] }}"></span></span>
                            <span class="fd-rank__pct font-mono">{{ $row['percent'] }}%</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </article>

        {{-- 06 Statystyki operacji --}}
        <div class="fd-section fd-rise" style="--i: 19">
            <span class="fd-section__index font-mono">06</span>
            <span class="fd-section__title">Statystyki operacji</span>
            <span class="fd-section__line"></span>
        </div>
        <article class="fd-card fd-rise" style="--i: 20">
            <div class="fd-stats-row">
                <div class="fd-fact">
                    <span class="fd-fact__label">Średnia operacja</span>
                    <span class="fd-fact__value font-mono">{{ $money($report['stats']['avg']) }} {{ $currency }}</span>
                </div>
                <div class="fd-fact">
                    <span class="fd-fact__label">Mediana operacji</span>
                    <span class="fd-fact__value font-mono">{{ $money($report['stats']['median']) }} {{ $currency }}</span>
                </div>
                <div class="fd-fact">
                    <span class="fd-fact__label">Największa operacja</span>
                    @if($report['stats']['max'])
                        <a href="{{ route('bank-transactions.show', $report['stats']['max']['id']) }}" class="fd-fact__value font-mono fd-fact__value--link">{{ $money($report['stats']['max']['amount']) }} {{ $currency }}</a>
                        <span class="fd-fact__sub" title="{{ $report['stats']['max']['counterparty'] }}">{{ $report['stats']['max']['date'] }} · {{ \Illuminate\Support\Str::limit($report['stats']['max']['counterparty'], 24) }}</span>
                    @else
                        <span class="fd-fact__value font-mono">—</span>
                    @endif
                </div>
                <div class="fd-fact">
                    <span class="fd-fact__label">Dni z operacjami</span>
                    <span class="fd-fact__value font-mono">{{ $report['stats']['active_days'] }} <small>/ {{ $report['stats']['days_in_month'] }} ({{ $activePct }}%)</small></span>
                </div>
            </div>
        </article>

        {{-- 07 Największe pojedyncze operacje --}}
        <div class="fd-section fd-rise" style="--i: 21">
            <span class="fd-section__index font-mono">07</span>
            <span class="fd-section__title">Największe pojedyncze operacje</span>
            <span class="fd-section__line"></span>
        </div>
        <article class="fd-card fd-card--table fd-rise" style="--i: 22">
            @if(empty($report['top_transactions']))
                <div class="fd-table__empty p-3">Brak operacji kosztowych w tym miesiącu.</div>
            @else
                <table class="fd-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Kontrahent / tytuł</th>
                            <th>Kategoria</th>
                            <th class="text-end">Kwota</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($report['top_transactions'] as $tx)
                            <tr wire:key="toptx-{{ $tx['id'] }}">
                                <td data-label="Data" class="font-mono">{{ $tx['date'] }}</td>
                                <td data-label="Kontrahent">
                                    <a href="{{ route('bank-transactions.show', $tx['id']) }}" class="fd-table__name">{{ $tx['counterparty'] }}</a>
                                    <div class="fd-table__sub">{{ $tx['title'] }}@if($tx['is_split']) · podzielona @endif</div>
                                </td>
                                <td data-label="Kategoria">{{ $tx['category'] }}</td>
                                <td data-label="Kwota" class="font-mono text-end">{{ $money($tx['amount']) }} {{ $currency }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </article>

        {{-- 08 Trend --}}
        <div class="fd-section fd-rise" style="--i: 23">
            <span class="fd-section__index font-mono">08</span>
            <span class="fd-section__title">Koszty i wpływy w ostatnich {{ count($report['trend']) }} miesiącach</span>
            <span class="fd-section__line"></span>
        </div>
        <div class="fd-card fd-rise" style="--i: 24">
            <div class="fd-trend fd-trend--money">
                <div class="fd-trend__legend">
                    <span class="fd-trend__legend-item"><span class="fd-trend__legend-dot is-cost"></span>Koszty</span>
                    <span class="fd-trend__legend-item"><span class="fd-trend__legend-dot is-income"></span>Wpływy</span>
                </div>
                <div class="fd-trend__bars">
                    @foreach($report['trend'] as $i => $point)
                        @php
                            $costPct = $maxTrend > 0 ? round($point['cost'] / $maxTrend * 100, 1) : 0;
                            $incomePct = $maxTrend > 0 ? round($point['income'] / $maxTrend * 100, 1) : 0;
                        @endphp
                        <div @class(['fd-trend__col', 'is-current' => $point['current']]) title="{{ $point['label'] }}: koszty {{ $money($point['cost']) }}, wpływy {{ $money($point['income']) }} {{ $currency }}">
                            <span class="fd-trend__pct font-mono">{{ $money($point['cost']) }}</span>
                            <div class="fd-trend__dualrail">
                                <span class="fd-trend__rail fd-trend__rail--cost">
                                    <span class="fd-trend__fill is-cost" data-fd-p="{{ $costPct }}" style="--fd-p: {{ $costPct }}; --d: {{ $i * 90 }}ms"></span>
                                </span>
                                <span class="fd-trend__rail fd-trend__rail--income">
                                    <span class="fd-trend__fill is-income" data-fd-p="{{ $incomePct }}" style="--fd-p: {{ $incomePct }}; --d: {{ $i * 90 + 60 }}ms"></span>
                                </span>
                            </div>
                            <span @class(['fd-trend__net', 'is-neg' => $point['net'] < 0])>{{ $money($point['net']) }}</span>
                            <span class="fd-trend__label">{{ $point['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        {{-- 09 Rozliczenie okresu --}}
        @php $rec = $report['reconciliation']; @endphp
        <div class="fd-section fd-rise" style="--i: 25">
            <span class="fd-section__index font-mono">09</span>
            <span class="fd-section__title">Rozliczenie okresu: gotówka vs księgowanie</span>
            <span class="fd-section__line"></span>
        </div>
        <article class="fd-card fd-rise" style="--i: 26">
            <p class="fd-card__lead mb-0">
                Domyślnie okres rozliczeniowy linii = miesiąc operacji bankowej. Gdy ktoś ręcznie
                przesunie okres (np. rozłoży fakturę na raty), kwota „ucieka” z gotówkowego
                zestawienia tego miesiąca do innego — i odwrotnie, inny miesiąc może „dosłać” tu swoją ratę.
            </p>
            <div class="fd-stats-row fd-stats-row--rec">
                <div class="fd-fact">
                    <span class="fd-fact__label">Gotówka (wg daty operacji)</span>
                    <span class="fd-fact__value font-mono">{{ $money($rec['cash_total']) }} {{ $currency }}</span>
                    <span class="fd-fact__sub">{{ $report['operations'] }} operacji w {{ $periodLabel }}</span>
                </div>
                <div class="fd-fact">
                    <span class="fd-fact__label">Rozliczenie (wg przypisanego okresu)</span>
                    <span class="fd-fact__value font-mono">{{ $money($rec['settlement_total']) }} {{ $currency }}</span>
                    @php $recDelta = $rec['settlement_total'] - $rec['cash_total']; @endphp
                    @if(abs($recDelta) > 0.01)
                        <span @class(['fd-delta', 'fd-delta--sm', 'is-up' => $recDelta > 0, 'is-down' => $recDelta < 0])>{{ $recDelta > 0 ? '+' : '' }}{{ $money($recDelta) }} {{ $currency }}</span>
                    @endif
                </div>
                <div class="fd-fact">
                    <span class="fd-fact__label">Przesunięte do innych miesięcy</span>
                    <span class="fd-fact__value font-mono">{{ $rec['moved_out']['count'] }} <small>· {{ $money($rec['moved_out']['amount']) }} {{ $currency }}</small></span>
                </div>
                <div class="fd-fact">
                    <span class="fd-fact__label">Doszło z innych miesięcy</span>
                    <span class="fd-fact__value font-mono">{{ $rec['moved_in']['count'] }} <small>· {{ $money($rec['moved_in']['amount']) }} {{ $currency }}</small></span>
                </div>
            </div>

            @if(! empty($rec['moved_out']['by_target']) || ! empty($rec['moved_in']['by_source']))
                <div class="fd-rec-detail">
                    @if(! empty($rec['moved_out']['by_target']))
                        <div class="fd-rec-detail__col">
                            <div class="fd-rec-detail__title"><i class="bi bi-box-arrow-up-right"></i> Poszło do</div>
                            <ul class="fd-rec-detail__list">
                                @foreach($rec['moved_out']['by_target'] as $row)
                                    <li><span>{{ $row['period'] }}</span><span class="font-mono">{{ $row['count'] }} · {{ $money($row['amount']) }} {{ $currency }}</span></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if(! empty($rec['moved_in']['by_source']))
                        <div class="fd-rec-detail__col">
                            <div class="fd-rec-detail__title"><i class="bi bi-box-arrow-in-down-left"></i> Doszło z</div>
                            <ul class="fd-rec-detail__list">
                                @foreach($rec['moved_in']['by_source'] as $row)
                                    <li><span>{{ $row['period'] }}</span><span class="font-mono">{{ $row['count'] }} · {{ $money($row['amount']) }} {{ $currency }}</span></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            @endif
        </article>
    </div>

    @include('finance-dashboard._styles')
    <style>
        .fd-pnl .fd-nav__select { max-width: 13rem; margin-left: auto; }
        .fd-hero--pnl { grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); }
        .fd-hero__ccy { font-size: 0.32em; margin-left: 0.3em; color: var(--fd-soft); font-weight: 650; }
        .fd-hero__note { margin-top: 0.6rem; font-size: 0.78rem; color: var(--fd-muted); }
        .fd-hero__facts--pnl { display: grid; grid-template-columns: 1fr 1fr; gap: 0.6rem; align-content: start; }
        .fd-fact--income, .fd-fact--net { grid-column: span 1; }
        .fd-fact__value.is-neg { color: var(--fd-bad); }
        .fd-fact__value small { font-size: 0.7em; color: var(--fd-muted); font-weight: 500; }
        .fd-delta--sm { font-size: 0.68rem; padding: 0.12rem 0.4rem; margin-top: 0.15rem; }

        .fd-bar__fill.is-manual { background: linear-gradient(135deg, #34d399, #22d3ee); }
        .fd-bar__fill.is-inherited { background: linear-gradient(135deg, var(--primary), var(--accent)); }
        .fd-bar__fill.is-unclassified { background: linear-gradient(135deg, #fbbf24, #f87171); }
        .fd-bar__fill.is-invoice { background: linear-gradient(135deg, #34d399, #22d3ee); }
        .fd-bar__fill.is-ksef { background: linear-gradient(135deg, var(--primary), var(--accent)); }
        .fd-bar__fill.is-undoc { background: linear-gradient(135deg, #fbbf24, #f87171); }

        .fd-grid--ranks { align-items: stretch; }
        .fd-card--rank { gap: 0.75rem; }
        .fd-rank { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 0.6rem; }
        .fd-rank--cols { column-count: 1; }
        .fd-rank__item {
            display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-rows: auto auto;
            column-gap: 0.6rem; row-gap: 0.3rem; align-items: center;
        }
        .fd-rank__label {
            grid-column: 1; grid-row: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
            font-size: 0.86rem; font-weight: 600; color: #e2e8f0; text-decoration: none;
        }
        a.fd-rank__label:hover { color: #fff; text-decoration: underline; }
        .fd-rank__amount { grid-column: 2; grid-row: 1; font-size: 0.86rem; font-weight: 650; color: #fff; white-space: nowrap; }
        .fd-rank__rail { grid-column: 1; grid-row: 2; height: 0.4rem; border-radius: 999px; background: rgba(148, 163, 184, 0.12); overflow: hidden; }
        .fd-rank__fill { display: block; height: 100%; width: calc(var(--fd-p, 0) * 1%); border-radius: inherit; background: linear-gradient(135deg, var(--primary), var(--accent)); transition: width 1.1s cubic-bezier(0.22, 1, 0.36, 1); }
        .fd-rank__pct { grid-column: 2; grid-row: 2; font-size: 0.72rem; color: var(--fd-muted); text-align: right; white-space: nowrap; }
        .fd-rank__empty { font-size: 0.85rem; color: var(--fd-muted); padding: 0.5rem 0; }

        .fd-card--concerns .fd-rank--cols { column-count: 2; column-gap: 1.5rem; }
        .fd-card--concerns .fd-rank__item { break-inside: avoid; margin-bottom: 0.1rem; }

        .fd-stats-row { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
        .fd-stats-row .fd-fact { background: transparent; border: 0; padding: 0; min-width: 0; }
        .fd-fact__value--link { text-decoration: none; }
        .fd-fact__value--link:hover { text-decoration: underline; }
        .fd-fact__sub { font-size: 0.72rem; color: var(--fd-muted); }

        .fd-card--table .fd-table__sub { font-size: 0.76rem; color: var(--fd-muted); margin-top: 0.1rem; }

        .fd-stats-row--rec { margin-top: 0.25rem; }
        .fd-rec-detail { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.25rem; margin-top: 0.5rem; padding-top: 1rem; border-top: 1px solid rgba(148, 163, 184, 0.12); }
        .fd-rec-detail__title { display: flex; align-items: center; gap: 0.4rem; font-size: 0.8rem; font-weight: 650; color: var(--fd-soft); margin-bottom: 0.5rem; }
        .fd-rec-detail__list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 0.3rem; }
        .fd-rec-detail__list li { display: flex; justify-content: space-between; gap: 0.75rem; font-size: 0.82rem; color: #e2e8f0; padding: 0.3rem 0; border-bottom: 1px solid rgba(148, 163, 184, 0.08); }
        .fd-rec-detail__list li:last-child { border-bottom: 0; }
        @media (max-width: 767.98px) {
            .fd-rec-detail { grid-template-columns: 1fr; }
        }

        .fd-trend--money .fd-trend__bars { grid-template-columns: repeat({{ count($report['trend']) }}, minmax(0, 1fr)); }
        .fd-trend--money .fd-trend__pct { font-size: 0.68rem; }
        .fd-trend__legend { display: flex; gap: 1rem; font-size: 0.74rem; color: var(--fd-muted); margin-bottom: 0.25rem; }
        .fd-trend__legend-item { display: inline-flex; align-items: center; gap: 0.35rem; }
        .fd-trend__legend-dot { width: 0.55rem; height: 0.55rem; border-radius: 2px; }
        .fd-trend__legend-dot.is-cost { background: linear-gradient(135deg, #fbbf24, #f87171); }
        .fd-trend__legend-dot.is-income { background: linear-gradient(135deg, #34d399, #22d3ee); }
        .fd-trend__dualrail { display: flex; gap: 0.3rem; flex: 1; width: 100%; }
        .fd-trend__rail--cost .fd-trend__fill.is-cost { background: linear-gradient(135deg, #fbbf24, #f87171); }
        .fd-trend__rail--income .fd-trend__fill.is-income { background: linear-gradient(135deg, #34d399, #22d3ee); }
        .fd-trend__col.is-current .fd-trend__fill.is-cost,
        .fd-trend__col.is-current .fd-trend__fill.is-income { box-shadow: 0 0 14px rgba(139, 92, 246, 0.4); }
        .fd-trend__net { font-size: 0.68rem; font-weight: 650; color: var(--fd-ok); }
        .fd-trend__net.is-neg { color: var(--fd-bad); }

        @media (max-width: 1199.98px) {
            .fd-hero--pnl { grid-template-columns: 1fr; }
            .fd-hero__facts--pnl { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .fd-stats-row { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.25rem; }
        }
        @media (max-width: 767.98px) {
            .fd-hero__facts--pnl { grid-template-columns: 1fr; }
            .fd-pnl .fd-nav { flex-wrap: wrap; }
            .fd-pnl .fd-nav__select { margin-left: 0; max-width: none; flex: 1 0 100%; }
            .fd-stats-row { grid-template-columns: 1fr; }
            .fd-card--concerns .fd-rank--cols { column-count: 1; }
        }
    </style>
</div>
