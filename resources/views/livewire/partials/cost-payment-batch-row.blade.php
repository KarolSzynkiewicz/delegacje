@props(['batch', 'canUpdate' => false, 'lp' => null])

@php
    $entries = $batch->entries;
    $count = $entries->count();
    $total = $batch->totalAmount();
    $currency = $batch->currency ?: ($entries->first()?->currency() ?: 'PLN');
    $countLabel = $count === 1 ? '1 pozycja' : $count.' poz.';
@endphp

<tr class="cr-row cr-row--batch-head" wire:key="cost-batch-{{ $batch->id }}">
    <td class="cr-select-cell"></td>
    <td class="text-end cr-lp font-mono">{{ $lp ?? '—' }}</td>
    <td class="cr-zz-cell">
        @include('livewire.partials.cost-payment-code', ['code' => $batch->paymentCode(), 'isBatch' => true])
    </td>
    <td colspan="3">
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
            <span class="cr-batch-preview">{{ $entries->pluck('name')->implode(' · ') }}</span>
        </button>
    </td>
    <td class="text-end">
        <span class="cr-amount fw-semibold font-mono">{{ number_format($total, 2, ',', ' ') }}</span>
        <span class="cr-amount text-muted small">{{ $currency }}</span>
    </td>
    <td colspan="2" class="text-end">
        @if($canUpdate)
            <button
                type="button"
                class="cr-batch-dissolve"
                wire:click="dissolvePaymentBatch({{ $batch->id }})"
                wire:confirm="Rozłączyć {{ $batch->paymentCode() }}? Pozycje wrócą na listę osobno."
                aria-label="Rozłącz przelew {{ $batch->paymentCode() }}"
            >
                <i class="bi bi-arrows-angle-expand me-1" aria-hidden="true"></i>Rozłącz
            </button>
        @endif
    </td>
</tr>
@foreach($entries as $child)
    @include('livewire.partials.cost-entry-row', [
        'entry' => $child,
        'canUpdate' => $canUpdate,
        'lp' => null,
        'nested' => true,
        'batchId' => $batch->id,
    ])
@endforeach
