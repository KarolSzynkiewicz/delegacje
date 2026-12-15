@php
    $total = (float) $transaction->amount;
    $sum = round($transaction->splits->sum(fn ($part) => (float) $part->amount), 2);
    $remaining = round($total - $sum, 2);
    $hasEmpty = $transaction->splits->contains(fn ($part) => (float) $part->amount === 0.0);
    $balanced = $remaining == 0 && ! $hasEmpty;
@endphp
<div class="bank-split-foot">
    @if($canUpdate)
        <button type="button" class="bank-split-foot__add"
                wire:click="addChildSplit({{ $transaction->id }})" wire:loading.attr="disabled"
                wire:target="addChildSplit({{ $transaction->id }})">+ Dodaj podpozycję</button>
    @endif
    <div class="bank-split-foot__total">
        Rozdzielono
        <strong class="font-mono">{{ number_format($sum, 2, ',', ' ') }}</strong>
        z <strong class="font-mono">{{ number_format($total, 2, ',', ' ') }} {{ $transaction->currency }}</strong>
    </div>
    <span class="bank-split-foot__status {{ $balanced ? 'is-ok' : 'is-warn' }}" role="status">
        <i class="bi {{ $balanced ? 'bi-check-circle' : 'bi-exclamation-circle' }}" aria-hidden="true"></i>
        @if($balanced)
            Kwoty zgodne
        @elseif($remaining == 0)
            Uzupełnij puste kwoty
        @else
            {{ $remaining > 0 ? 'Pozostało' : 'Nadwyżka' }}
            <strong class="font-mono">{{ number_format(abs($remaining), 2, ',', ' ') }} {{ $transaction->currency }}</strong>
        @endif
    </span>
</div>
