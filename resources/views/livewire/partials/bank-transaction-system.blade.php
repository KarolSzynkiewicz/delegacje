@php
    $isSplitDoc = isset($split);
    $linksSource = $isSplitDoc
        ? $split->activeCostLinks
        : $transaction->activeCostLinks->filter(fn ($l) => $l->bank_transaction_split_id === null);
    $sysLinks = $linksSource
        ->filter(fn ($l) => $l->cost_entry_id && $l->costEntry)
        ->unique('cost_entry_id')
        ->values();
    $pickerKey = $isSplitDoc ? 's:'.$split->id : (string) $transaction->id;
    $wireKey = $isSplitDoc
        ? 'bank-sys-split-'.$split->id.'-'.$sysLinks->count()
        : 'bank-sys-'.$transaction->id.'-'.$sysLinks->count();
    $canEdit = $canUpdate ?? false;
    $batchLinks = ! $isSplitDoc && $transaction->isSplit()
        ? $transaction->activeCostLinks->whereNotNull('bank_transaction_split_id')->where('match_method', 'zx')
        : collect();
    $pending = $batchLinks->where('status', \App\Models\CostLink::STATUS_PROPOSED)->count();
    $coveredByBatch = $isSplitDoc
        ? $sysLinks->contains('match_method', 'zx')
        : $batchLinks->isNotEmpty() && round($batchLinks->sum('amount'), 2) === (float) $transaction->amount;
    $hasConfirmedCost = $sysLinks->contains(
        fn ($l) => $l->status !== \App\Models\CostLink::STATUS_PROPOSED
    );
@endphp

<div class="bank-ctx" wire:key="{{ $layout ?? 'table' }}-{{ $wireKey }}">
    @if($batchLinks->isNotEmpty())
        <button
            type="button"
            class="bank-split-badge bank-split-badge--ctx"
            @click="toggleSplit({{ $transaction->id }})"
            :aria-expanded="(!isSplitCollapsed({{ $transaction->id }})).toString()"
            data-tip="Pokaż lub ukryj podpozycje paczki"
            aria-label="Pokaż lub ukryj podpozycje paczki {{ $batchLinks->first()->costEntry?->paymentBatch?->paymentCode() ?: 'ZX' }}"
        >
            @include('livewire.partials.bank-split-fork-icon')
            <span class="font-mono">{{ $batchLinks->first()->costEntry?->paymentBatch?->paymentCode() ?: 'ZX' }}</span>
            <span>{{ $pending ? 'Do zatwierdzenia: '.$pending : 'Zatwierdzone: '.$batchLinks->count() }}</span>
            <span class="bank-split-badge__caret" x-text="isSplitCollapsed({{ $transaction->id }}) ? '▾' : '▴'" aria-hidden="true"></span>
        </button>
    @endif
    @foreach($sysLinks as $link)
        @php $isProposal = $link->status === \App\Models\CostLink::STATUS_PROPOSED; @endphp
        @includeWhen($isProposal, 'livewire.partials.bank-proposal', ['document' => false])
        @continue($isProposal)
        @php
            $entry = $link->costEntry;
            $tag = match ($entry->source_type) {
                \App\Models\CostEntry::SOURCE_TRANSPORT => 'Bilet',
                \App\Models\CostEntry::SOURCE_REPAIR => 'Flota',
                \App\Models\CostEntry::SOURCE_PROJECT => 'Projekt',
                \App\Models\CostEntry::SOURCE_FIXED => 'Stały',
                default => 'Rejestr',
            };
            $meta = collect([
                number_format((float) $link->amount, 2, ',', ' ').' '.$link->currency,
                $entry->period_label ?? null,
            ])->filter()->implode(' · ');
        @endphp
        <div class="bank-ctx-card" data-edi-confirmed="{{ $link->id }}">
            <div class="bank-ctx-card__row">
                @if($isSplitDoc && $link->match_method === 'zx')
                    <div class="bank-ctx-card__tag font-mono" data-tip="{{ $tag }}">
                        {{ $entry->paymentBatch?->paymentCode() ?: 'ZX' }} › {{ $entry->paymentCode() }}
                    </div>
                @else
                    <div class="bank-ctx-card__tag">{{ mb_strtoupper($tag) }}</div>
                @endif
                @if($canEdit)
                    <button
                        type="button"
                        class="bank-ctx-card__unlink"
                        wire:click="unlinkCostLink({{ $link->id }})"
                        wire:loading.attr="disabled"
                        data-tip="Odłącz koszt"
                        aria-label="Odłącz koszt z rejestru"
                    >
                        <i class="bi bi-x-lg"></i>
                    </button>
                @endif
            </div>
            <x-bank-preview-link :link="$link" axis="cost" class="bank-ctx-card__title" data-tip="{{ $entry->name }}">{{ $entry->name }}</x-bank-preview-link>
            @if($meta !== '')
                <div class="bank-ctx-card__meta">{{ $meta }}</div>
            @endif
        </div>
    @endforeach

    @if($canEdit && ! $coveredByBatch && ! $hasConfirmedCost)
        <button
            type="button"
            class="bank-ctx__add"
            data-bank-open="link" data-picker-for="{{ $pickerKey }}" data-link-kind="cost"
            wire:loading.attr="disabled"
            data-tip="{{ $sysLinks->isEmpty() ? 'Brak powiązania z rejestrem' : 'Dodaj koszt z rejestru' }}"
        >
            + Koszt z rejestru
        </button>
    @endif
</div>
