@props([
    'prevHref',
    'nextHref',
    'prevLabel' => 'Poprzedni',
    'nextLabel' => 'Następny',
    'hint' => null,
    'value',
    'meta' => null,
])

{{--
  Zwarta nawigacja okresu jak na /dashboard2:
  strzałka | etykieta | strzałka
--}}
<div {{ $attributes->class(['ui-period-switch']) }}>
    <a
        href="{{ $prevHref }}"
        class="ui-period-switch__btn"
        title="{{ $prevLabel }}"
        aria-label="{{ $prevLabel }}"
    >
        <i class="bi bi-chevron-left" aria-hidden="true"></i>
    </a>

    <div class="ui-period-switch__label">
        @if(filled($hint))
            <span class="ui-period-switch__hint">{{ $hint }}</span>
        @endif
        <span class="ui-period-switch__value">{{ $value }}</span>
        @if(filled($meta) || isset($aside))
            <span class="ui-period-switch__meta">
                @if(filled($meta))
                    <span>{{ $meta }}</span>
                @endif
                @isset($aside)
                    {{ $aside }}
                @endisset
            </span>
        @endif
    </div>

    <a
        href="{{ $nextHref }}"
        class="ui-period-switch__btn"
        title="{{ $nextLabel }}"
        aria-label="{{ $nextLabel }}"
    >
        <i class="bi bi-chevron-right" aria-hidden="true"></i>
    </a>
</div>
