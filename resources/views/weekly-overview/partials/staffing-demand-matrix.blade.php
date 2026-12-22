@php
    /** @var array{weeks: list<array>, rows: list<array>, totals: list<array>} $staffingDemandMatrix */
    $weeks = $staffingDemandMatrix['weeks'] ?? [];
    $rows = $staffingDemandMatrix['rows'] ?? [];
    $totals = $staffingDemandMatrix['totals'] ?? [];

    $chartLabels = collect($weeks)->map(function (array $week) {
        $label = 'T'.$week['number'];
        if ($week['is_current'] ?? false) {
            return $label.' · teraz';
        }
        if ($week['is_previous'] ?? false) {
            return $label.' · poprz.';
        }

        return $label;
    })->all();

    $chartNeeded = collect($totals)->map(fn (array $cell) => (int) ($cell['needed'] ?? 0))->all();
    $chartAssigned = collect($totals)->map(fn (array $cell) => (int) ($cell['assigned'] ?? 0))->all();
    $chartProjects = collect($rows)->map(fn (array $row) => [
        'label' => $row['project_name'],
        'data' => collect($row['cells'] ?? [])->map(fn (array $cell) => (int) ($cell['needed'] ?? 0))->all(),
    ])->values()->all();

    $chartPayload = [
        'labels' => $chartLabels,
        'needed' => $chartNeeded,
        'assigned' => $chartAssigned,
        'projects' => $chartProjects,
    ];

    $currentWeekIndex = 0;
    foreach ($weeks as $weekIndex => $week) {
        if ($week['is_current'] ?? false) {
            $currentWeekIndex = $weekIndex;
            break;
        }
    }
    $mobileWeekIndexes = array_slice(array_keys($weeks), $currentWeekIndex, 3);
@endphp

@if(count($weeks) > 0 && count($rows) > 0)
    <x-ui.card reveal class="mb-4 wo-demand-matrix-card">
        <div class="mb-3">
            <h3 class="h5 mb-1">Zapotrzebowanie na ludzi</h3>
            <p class="small text-muted mb-0">
                Osoby przypisane / osoby potrzebne, projekt po projekcie i tydzień po tygodniu
            </p>
        </div>

        <div class="wo-demand-cards d-md-none">
            @foreach($rows as $row)
                <article class="wo-demand-card">
                    <a href="{{ route('projects.show', $row['project_id']) }}" class="wo-demand-card__name">{{ $row['project_name'] }}</a>
                    <div class="wo-demand-card__weeks">
                        @foreach($mobileWeekIndexes as $weekIndex)
                            @php
                                $cell = $row['cells'][$weekIndex] ?? ['assigned' => 0, 'needed' => 0];
                                $week = $weeks[$weekIndex];
                            @endphp
                            <div @class(['wo-demand-card__week', 'is-current' => $week['is_current'] ?? false])>
                                <span class="wo-demand-card__label">T{{ $week['number'] }}</span>
                                <span class="wo-demand-card__value font-mono">{{ (int) $cell['assigned'] }}/{{ (int) $cell['needed'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </article>
            @endforeach
            <article class="wo-demand-card wo-demand-card--total">
                <div class="wo-demand-card__name">Razem</div>
                <div class="wo-demand-card__weeks">
                    @foreach($mobileWeekIndexes as $weekIndex)
                        @php
                            $cell = $totals[$weekIndex] ?? ['assigned' => 0, 'needed' => 0];
                            $week = $weeks[$weekIndex];
                        @endphp
                        <div @class(['wo-demand-card__week', 'is-current' => $week['is_current'] ?? false])>
                            <span class="wo-demand-card__label">T{{ $week['number'] }}</span>
                            <span class="wo-demand-card__value font-mono">{{ (int) $cell['assigned'] }}/{{ (int) $cell['needed'] }}</span>
                        </div>
                    @endforeach
                </div>
            </article>
        </div>

        <div class="wo-demand-matrix-frame d-none d-md-block" data-wo-matrix>
            <p class="visually-hidden">Tabela tygodni przewija się w poziomie. Nazwa projektu zostaje po lewej, bieżący tydzień jest wyróżniony.</p>
            <div class="wo-demand-matrix-scroll">
            <table class="table table-sm align-middle mb-0 wo-demand-matrix" data-cl-reveal-rows>
                <thead>
                    <tr>
                        <th scope="col" class="wo-demand-matrix__project">Projekt</th>
                        @foreach($weeks as $week)
                            <th
                                scope="col"
                                @class([
                                    'text-center font-mono wo-demand-matrix__week',
                                    'wo-demand-matrix__week--current' => $week['is_current'] ?? false,
                                    'wo-demand-matrix__week--previous' => $week['is_previous'] ?? false,
                                ])
                                title="Tydzień {{ $week['number'] }}"
                            >
                                <span class="d-none d-md-inline">Tydzień {{ $week['number'] }}</span>
                                <span class="d-md-none">T{{ $week['number'] }}</span>
                            </th>
                        @endforeach
                        <th class="wo-demand-matrix__pad" aria-hidden="true"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td class="wo-demand-matrix__project">
                                <a href="{{ route('projects.show', $row['project_id']) }}" class="wo-demand-matrix__project-link" title="{{ $row['project_name'] }}">
                                    {{ $row['project_name'] }}
                                </a>
                            </td>
                            @foreach($row['cells'] as $i => $cell)
                                <td @class([
                                    'text-center font-mono wo-demand-cell',
                                    'wo-demand-cell--current-week' => $weeks[$i]['is_current'] ?? false,
                                    'wo-demand-cell--previous-week' => $weeks[$i]['is_previous'] ?? false,
                                ])>
                                    {{ (int) $cell['assigned'] }}/{{ (int) $cell['needed'] }}
                                </td>
                            @endforeach
                            <td class="wo-demand-matrix__pad" aria-hidden="true"></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="wo-demand-matrix__total">
                        <td class="wo-demand-matrix__project">Razem</td>
                        @foreach($totals as $i => $cell)
                            <td @class([
                                'text-center font-mono wo-demand-cell',
                                'wo-demand-cell--current-week' => $weeks[$i]['is_current'] ?? false,
                                'wo-demand-cell--previous-week' => $weeks[$i]['is_previous'] ?? false,
                            ])>
                                <span data-cl-count="{{ (int) $cell['assigned'] }}">{{ (int) $cell['assigned'] }}</span>/<span data-cl-count="{{ (int) $cell['needed'] }}">{{ (int) $cell['needed'] }}</span>
                            </td>
                        @endforeach
                        <td class="wo-demand-matrix__pad" aria-hidden="true"></td>
                    </tr>
                </tfoot>
            </table>
            </div>
            <span class="wo-demand-matrix-hint" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
        </div>

        <div class="wo-demand-trend mt-4 pt-3">
            <div class="mb-3">
                <h3 class="wo-demand-trend__title mb-1">Popyt w czasie</h3>
                <p class="small text-muted mb-0 wo-demand-trend__hint">
                    <span class="wo-demand-trend__hint-hover">Najedź na linię — podświetli się na liście.</span><span class="wo-demand-trend__hint-touch">Na telefonie widać sumy. Warstwy projektów włączysz przyciskiem.</span>
                </p>
                <button type="button" class="wo-demand-trend__layers-toggle d-md-none" data-wo-layers-toggle aria-expanded="false">
                    Warstwy
                </button>
            </div>
            <div class="wo-demand-trend__layout">
                <div class="wo-demand-trend__canvas-wrap">
                    <canvas
                        id="wo-demand-trend-chart"
                        class="wo-demand-trend-chart"
                        aria-label="Wykres popytu i przypisań w kolejnych tygodniach"
                        data-chart='@json($chartPayload)'
                    ></canvas>
                </div>
                <div class="wo-demand-trend__layers" aria-label="Warstwy wykresu">
                    <div class="wo-demand-trend__layers-title">Warstwy</div>
                    <ul class="wo-demand-trend__layer-list list-unstyled mb-0" id="wo-demand-trend-layers" data-cl-reveal-items></ul>
                </div>
            </div>
        </div>
    </x-ui.card>
@endif

@once
@push('scripts')
<script>
(function () {
    if (window.__woMatrixScrollBound) return;
    window.__woMatrixScrollBound = true;

    function syncMatrix(frame) {
        var scroller = frame.querySelector('.wo-demand-matrix-scroll');
        if (!scroller) return;
        var overflow = scroller.scrollWidth - scroller.clientWidth > 4;
        var atEnd = scroller.scrollLeft + scroller.clientWidth >= scroller.scrollWidth - 28;
        frame.classList.toggle('is-overflowing', overflow);
        frame.classList.toggle('is-fit', !overflow);
        frame.classList.toggle('is-scrolled-end', !overflow || atEnd);
    }

    function revealCurrentWeek(frame) {
        if (!window.matchMedia('(max-width: 767.98px)').matches) return;
        var scroller = frame.querySelector('.wo-demand-matrix-scroll');
        var current = scroller && scroller.querySelector('thead th.wo-demand-matrix__week--current');
        if (!scroller || !current) return;
        var sticky = scroller.querySelector('thead th.wo-demand-matrix__project');
        var scrollerRect = scroller.getBoundingClientRect();
        var cellRect = current.getBoundingClientRect();
        var stickyRight = sticky ? sticky.getBoundingClientRect().right : scrollerRect.left;
        var padding = 8;
        var fullyVisible = cellRect.left >= stickyRight + padding - 1
            && cellRect.right <= scrollerRect.right - 24;
        if (fullyVisible) return;
        scroller.scrollLeft += cellRect.left - stickyRight - padding;
    }

    function bootMatrix(root) {
        (root || document).querySelectorAll('[data-wo-matrix]').forEach(function (frame) {
            if (frame.dataset.woMatrixReady === '1') {
                syncMatrix(frame);
                return;
            }
            frame.dataset.woMatrixReady = '1';
            var scroller = frame.querySelector('.wo-demand-matrix-scroll');
            if (!scroller) return;
            revealCurrentWeek(frame);
            syncMatrix(frame);
            scroller.addEventListener('scroll', function () { syncMatrix(frame); }, { passive: true });
        });
    }

    document.querySelectorAll('[data-wo-layers-toggle]').forEach(function (button) {
        if (button.dataset.woLayersReady === '1') return;
        button.dataset.woLayersReady = '1';
        button.addEventListener('click', function () {
            var trend = button.closest('.wo-demand-trend');
            if (!trend) return;
            var open = trend.classList.toggle('is-layers-open');
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    function boot() { bootMatrix(document); }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
    window.addEventListener('resize', boot);
    window.woMatrixScrollScan = bootMatrix;
})();
</script>
@endpush
@endonce
