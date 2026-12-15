@php
    $typeKey = $transaction->listTypeKey();
    $typeIcon = match ($typeKey) {
        'card' => 'bi-credit-card-2-front',
        'sepa', 'transfer' => 'bi-arrow-left-right',
        'sepa_instant' => 'bi-lightning-charge',
        'fx' => 'bi-currency-exchange',
        'fee' => 'bi-receipt',
        'misc' => 'bi-three-dots',
        default => 'bi-bank',
    };
@endphp
<div class="bank-bank-type" data-tip="{{ $transaction->listTypeTitle() }}">
    <i class="bi {{ $typeIcon }}" aria-hidden="true"></i>
    <span>{{ $transaction->listTypeLabel() }}</span>
</div>
