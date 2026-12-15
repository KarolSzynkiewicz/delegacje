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
@endphp

<div class="bank-ctx" wire:key="{{ $layout ?? 'table' }}-{{ $wireKey }}">
    @foreach($sysLinks as $link)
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
            $href = $entry->sourceUrl()
                ?: route('cost-matching.index', [
                    'tx' => $transaction->id,
                    'company' => $transaction->company_id,
                    'mode' => 'bank',
                ]);
        @endphp
        <div class="bank-ctx-card">
            <div class="bank-ctx-card__row">
                <div class="bank-ctx-card__tag">{{ mb_strtoupper($tag) }}</div>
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
            <a href="{{ $href }}" class="bank-ctx-card__title" data-tip="{{ $entry->name }}">{{ $entry->name }}</a>
            @if($meta !== '')
                <div class="bank-ctx-card__meta">{{ $meta }}</div>
            @endif
        </div>
    @endforeach

    @if($canEdit)
        <button
            type="button"
            class="bank-ctx__add"
            wire:click="openLinkPicker(@js($pickerKey), 'cost')"
            wire:loading.attr="disabled"
            data-tip="{{ $sysLinks->isEmpty() ? 'Brak powiązania z rejestrem' : 'Dodaj koszt z rejestru' }}"
        >
            + Koszt z rejestru
        </button>
    @endif
</div>
