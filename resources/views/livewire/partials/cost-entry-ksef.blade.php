@php
    $ksefLinks = $entry->activeCostLinks
        ->filter(fn ($l) => $l->ksef_invoice_id && $l->ksefInvoice)
        ->unique('ksef_invoice_id');
@endphp

<div class="cr-ksef" wire:key="cost-ksef-{{ $layout ?? 'row' }}-{{ $entry->id }}-{{ $ksefLinks->count() }}">
    @if($ksefLinks->isNotEmpty())
        <div class="cr-links">
            @foreach($ksefLinks as $link)
                <div class="cr-bank-link" wire:key="cost-ksef-link-{{ $layout ?? 'row' }}-{{ $link->id }}">
                    <a
                        href="{{ route('ksef-invoices.show', $link->ksefInvoice) }}"
                        class="table-link cr-link"
                        data-tip="FV KSeF: {{ $link->ksefInvoice->invoice_number }}"
                    >
                        <i class="bi bi-file-earmark-text"></i>
                        <span class="cr-link__text">{{ $link->ksefInvoice->invoice_number }}</span>
                    </a>
                    @if($canLink ?? false)
                        <button
                            type="button"
                            class="cr-bank-link__unlink"
                            wire:click="unlinkKsefLink({{ $link->id }})"
                            wire:loading.attr="disabled"
                            data-tip="Odłącz KSeF"
                            aria-label="Odłącz fakturę KSeF"
                        >
                            <i class="bi bi-x-lg"></i>
                        </button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if($canLink ?? false)
        <button
            type="button"
            class="cr-map-btn"
            wire:click="openKsefPicker({{ $entry->id }})"
            wire:loading.attr="disabled"
            data-tip="Dodaj fakturę KSeF"
        >
            + KSeF
        </button>
    @elseif($ksefLinks->isEmpty())
        <span class="text-muted small">—</span>
    @endif
</div>
