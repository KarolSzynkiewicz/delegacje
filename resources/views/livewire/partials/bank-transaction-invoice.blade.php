@php
    $isSplitDoc = isset($split);
    $doc = $isSplitDoc ? $split : $transaction;
    $id = $doc->id;
    $label = $doc->hasInvoice() ? $doc->invoiceLabel() : null;
    $uploadProp = $isSplitDoc ? 'splitInvoiceUploads' : 'invoiceUploads';
    $wireKey = $isSplitDoc
        ? 'bank-invoice-split-'.$id.'-'.($doc->invoice_path ? '1' : '0')
        : 'bank-invoice-'.$id.'-'.($doc->invoice_path ? '1' : '0');
    $downloadRoute = $isSplitDoc
        ? route('bank-transactions.splits.invoice', [$transaction, $split])
        : route('bank-transactions.invoice', $transaction);
    $removeAction = $isSplitDoc ? "removeSplitInvoice({$id})" : "removeInvoice({$id})";
@endphp

<div class="cr-invoice" wire:key="{{ $wireKey }}">
    @if($doc->hasInvoice())
        <a
            href="{{ $downloadRoute }}"
            class="cr-invoice__link"
            target="_blank"
            rel="noopener"
            data-tip="Otwórz fakturę: {{ $label }}"
        >
            <i class="bi bi-file-earmark-text"></i>
            <span class="cr-invoice__name">{{ $label }}</span>
        </a>
        @if($canUpdate)
            <button
                type="button"
                class="cr-invoice__remove"
                wire:click="{{ $removeAction }}"
                wire:confirm="Usunąć plik FV z tej transakcji?"
                wire:loading.attr="disabled"
                wire:target="{{ $removeAction }}"
                data-tip="Usuń fakturę"
                aria-label="Usuń fakturę"
            >
                <i class="bi bi-x-lg"></i>
            </button>
        @endif
    @elseif($canUpdate)
        <label class="cr-invoice__add">
            <input
                type="file"
                class="visually-hidden"
                wire:model="{{ $uploadProp }}.{{ $id }}"
                accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                aria-label="Załącznik faktury"
            >
            <span wire:loading.remove wire:target="{{ $uploadProp }}.{{ $id }}">+ Dodaj FV</span>
            <span wire:loading wire:target="{{ $uploadProp }}.{{ $id }}">Wysyłam…</span>
        </label>
    @else
        <span class="text-muted">—</span>
    @endif
    @error("{$uploadProp}.$id")<span class="cr-inline-error">{{ $message }}</span>@enderror
</div>
