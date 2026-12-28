@php
    $isSplitDoc = isset($split);
    $linksSource = $isSplitDoc
        ? $split->activeCostLinks
        : $transaction->activeCostLinks->filter(fn ($l) => $l->bank_transaction_split_id === null);
    $ksefLinks = $linksSource
        ->filter(fn ($l) => $l->ksef_invoice_id && $l->ksefInvoice)
        ->unique('ksef_invoice_id')
        ->values();
    $pickerKey = $isSplitDoc ? 's:'.$split->id : (string) $transaction->id;
    $wireKey = $isSplitDoc
        ? 'bank-ksef-split-'.$split->id.'-'.$ksefLinks->count()
        : 'bank-ksef-'.$transaction->id.'-'.$ksefLinks->count();
    $canEdit = $canUpdate ?? false;
@endphp

<div class="bank-docs" wire:key="{{ $wireKey }}">
    @foreach($ksefLinks as $link)
        <div class="bank-docs__item">
            <x-bank-preview-link
                :link="$link"
                axis="ksef"
                class="bank-docs__link"
                data-tip="FV KSeF: {{ $link->ksefInvoice->invoice_number }}"
            >
                <i class="bi bi-file-earmark-text"></i>
                <span class="bank-docs__name">{{ $link->ksefInvoice->invoice_number }}</span>
            </x-bank-preview-link>
            @if($canEdit)
                <button
                    type="button"
                    class="bank-docs__unlink"
                    wire:click="unlinkCostLink({{ $link->id }})"
                    wire:loading.attr="disabled"
                    data-tip="Odłącz KSeF"
                    aria-label="Odłącz fakturę KSeF"
                >
                    <i class="bi bi-x-lg"></i>
                </button>
            @endif
        </div>
    @endforeach

    @if($canEdit)
        <button
            type="button"
            class="bank-docs__add"
            data-bank-open="link" data-picker-for="{{ $pickerKey }}" data-link-kind="ksef"
            wire:loading.attr="disabled"
            data-tip="Dodaj fakturę KSeF"
        >
            + KSeF
        </button>
    @endif
</div>
