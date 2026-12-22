@php
    $mpkLabel = $mpkLabel ?? null;
    $mpkHint = $mpkHint ?? null;
@endphp
<div class="bank-mpk-cell" @if($mpkLabel) data-tip="MPK: {{ $mpkLabel }}" @elseif($mpkHint) data-tip="{{ $mpkHint }}" @endif>
    @if($mpkLabel)
        <span class="bank-mpk-cell__value">{{ $mpkLabel }}</span>
    @elseif($mpkHint)
        <span class="bank-mpk-cell__hint">{{ $mpkHint }}</span>
    @else
        <span class="text-muted">—</span>
    @endif
</div>
