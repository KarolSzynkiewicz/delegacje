@props(['batch', 'canUpdate' => false, 'lp' => null])

@php
    $entries = $batch->entries;
    $count = $entries->count();
    $total = $batch->totalAmount();
    $currency = $batch->currency ?: ($entries->first()?->currency() ?: 'PLN');
    $countLabel = $count === 1 ? '1 pozycja' : $count.' poz.';
@endphp

<div class="cr-batch-mobile" wire:key="cost-batch-card-{{ $batch->id }}">
    <div class="cr-batch-mobile__head">
        @include('livewire.partials.cost-payment-code', ['code' => $batch->paymentCode(), 'isBatch' => true])
        <span class="cr-amount fw-semibold font-mono ms-auto">{{ number_format($total, 2, ',', ' ') }} {{ $currency }}</span>
        <button
            type="button"
            class="cr-batch-toggle"
            @click="openBatches[{{ $batch->id }}] = !openBatches[{{ $batch->id }}]"
            :aria-expanded="!!openBatches[{{ $batch->id }}]"
            aria-label="Jeden przelew {{ $batch->paymentCode() }}, {{ $countLabel }}"
        >
            <i class="bi bi-chevron-down" aria-hidden="true"></i>
            <span>Jeden przelew</span>
            <span class="cr-batch-toggle__count">{{ $countLabel }}</span>
        </button>
        @if($canUpdate)
            <button
                type="button"
                class="cr-batch-dissolve"
                wire:click="dissolvePaymentBatch({{ $batch->id }})"
                wire:confirm="Rozłączyć {{ $batch->paymentCode() }}? Pozycje wrócą na listę osobno."
                aria-label="Rozłącz przelew {{ $batch->paymentCode() }}"
            >
                Rozłącz
            </button>
        @endif
    </div>
    @foreach($entries as $child)
        @include('livewire.partials.cost-entry-row-card', [
            'entry' => $child,
            'canUpdate' => $canUpdate,
            'lp' => $loop->iteration,
            'nested' => true,
            'batchId' => $batch->id,
        ])
    @endforeach
</div>
