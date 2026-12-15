@php
    $canSplit = $canUpdate && $transaction->isDebit() && (float) $transaction->amount >= 0.02;
@endphp
@if($isSplit)
    <button
        type="button"
        class="bank-split-badge"
        @click="toggleSplit({{ $id }})"
        :aria-expanded="(!isSplitCollapsed({{ $id }})).toString()"
        title="Pokaż lub ukryj podpozycje ({{ $splitCount }})"
        aria-label="Pokaż lub ukryj podpozycje ({{ $splitCount }})"
    >
        ÷ {{ $splitCount }}
        <span class="bank-split-badge__caret" x-text="isSplitCollapsed({{ $id }}) ? '▾' : '▴'" aria-hidden="true"></span>
    </button>
@elseif($canSplit)
    <div class="bank-split-parts" x-data="{ n: 2 }" title="Podziel na N równych części (kolejne miesiące)">
        <input
            type="number"
            class="form-control form-control-sm font-mono bank-split-parts__n"
            min="2" max="36" step="1"
            x-model.number="n"
            @keydown.enter.prevent="$wire.splitTransaction({{ $id }}, Math.min(36, Math.max(2, Number(n) || 2)))"
            aria-label="Liczba podpozycji"
        >
        <button
            type="button"
            class="bank-split-fork"
            @click="$wire.splitTransaction({{ $id }}, Math.min(36, Math.max(2, Number(n) || 2)))"
            wire:loading.attr="disabled"
            wire:target="splitTransaction"
            title="Podziel na zadeklarowaną liczbę podpozycji"
            aria-label="Podziel operację"
        >@include('livewire.partials.bank-split-fork-icon')</button>
    </div>
@else
    <span class="bank-split-parts__empty text-muted">—</span>
@endif
