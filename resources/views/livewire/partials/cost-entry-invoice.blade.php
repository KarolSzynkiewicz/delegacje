@php
    $id = $entry->id;
    $label = $entry->hasInvoice() ? $entry->invoiceLabel() : null;
@endphp

<div class="cr-invoice" wire:key="invoice-{{ $id }}-{{ $entry->invoice_path ? '1' : '0' }}">
    @if($entry->hasInvoice())
        <a
            href="{{ route('cost-registry.invoice', $entry) }}"
            class="cr-invoice__link"
            target="_blank"
            rel="noopener"
            title="Otwórz fakturę: {{ $label }}"
        >
            <i class="bi bi-file-earmark-text"></i>
            <span class="cr-invoice__name">{{ $label }}</span>
        </a>
        @if($canUpdate)
            <button
                type="button"
                class="cr-invoice__remove"
                wire:click="removeInvoice({{ $id }})"
                wire:confirm="Usunąć plik FV?"
                wire:loading.attr="disabled"
                wire:target="removeInvoice({{ $id }})"
                title="Usuń fakturę"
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
                wire:model="invoiceUploads.{{ $id }}"
                accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                aria-label="Załącznik faktury"
            >
            <i class="bi bi-paperclip" wire:loading.remove wire:target="invoiceUploads.{{ $id }}"></i>
            <span wire:loading.remove wire:target="invoiceUploads.{{ $id }}">Dodaj</span>
            <span wire:loading wire:target="invoiceUploads.{{ $id }}">Wysyłam…</span>
        </label>
    @else
        <span class="text-muted">—</span>
    @endif
    @error("invoiceUploads.$id")<span class="cr-inline-error">{{ $message }}</span>@enderror
</div>
