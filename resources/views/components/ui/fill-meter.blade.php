@props([
    'value' => 0,
    'max' => 0,
    'label' => null,
])

@php
    $value = max(0, (int) $value);
    $max = max(0, (int) $max);
    $pct = $max > 0 ? min(100, (int) round(($value / $max) * 100)) : 0;
    $tone = match (true) {
        $max <= 0 => 'muted',
        $value > $max => 'danger',
        $pct >= 100 => 'warning',
        $pct >= 80 => 'accent',
        default => 'success',
    };
    $text = $label ?? ($max > 0 ? "{$value}/{$max}" : (string) $value);
@endphp

<div {{ $attributes->class(['dt-meter', 'dt-meter--'.$tone]) }} title="{{ $text }}">
    <div class="dt-meter__track" aria-hidden="true">
        <span class="dt-meter__fill" style="width: {{ $max > 0 ? $pct : 0 }}%"></span>
    </div>
    <span class="dt-meter__label font-mono">{{ $text }}</span>
</div>
