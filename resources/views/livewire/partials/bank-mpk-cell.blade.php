@php
    $mpkText = $label ?: null;
    $mpkEmpty = $empty ?? '…';
    $mpkTip = $tip ?? ($mpkText ?: 'Ustaw MPK');
@endphp
<div class="bank-pnl-mpk">
    @if($canUpdate)
        <button
            type="button"
            @class(['bank-mpk-chip', 'bank-mpk-chip--empty' => ! $mpkText])
            wire:click="openMpkPicker(@js($pickerKey))"
            data-tip="{{ $mpkTip }}"
        ><span class="bank-mpk-chip__value">{{ $mpkText ?: $mpkEmpty }}</span></button>
    @elseif($mpkText)
        <span class="bank-mpk-chip bank-mpk-chip--readonly" data-tip="{{ $mpkTip }}"><span class="bank-mpk-chip__value">{{ $mpkText }}</span></span>
    @else
        <span class="text-muted small">—</span>
    @endif
</div>
