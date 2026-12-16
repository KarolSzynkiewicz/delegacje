@php
    $entry = $link->costEntry;
    $invoice = $link->ksefInvoice;
    $axis = $document ? 'ksef' : 'cost';
    $subject = $document ? 'propozycję KSeF' : 'propozycję kosztu';
    $label = $document ? $invoice->invoice_number : $entry->name;
    $batchCode = ! $document && $link->match_method === 'zx'
        ? ($entry->paymentBatch?->paymentCode() ?: 'ZX')
        : null;
    $details = collect([
        $entry ? $entry->paymentCode().' · '.$entry->name : null,
        $entry?->period_label,
        $invoice ? 'KSeF · '.$invoice->invoice_number : null,
    ])->filter()->implode("\n");
@endphp
<div class="bank-proposal" wire:key="proposal-{{ $layout ?? 'table' }}-{{ $document ? 'invoice' : 'cost' }}-{{ $link->id }}"
     @if($document)
         data-ksef-tx="{{ $transaction->id }}" data-ksef-link="{{ $link->id }}"
         tabindex="-1" role="group" aria-label="Propozycja KSeF: {{ $label }}"
     @endif>
    <span class="bank-edi-light" aria-hidden="true"></span>
    <div class="bank-proposal__head">
        <span class="bank-proposal__by" data-tip="Propozycja Ediego&#10;{{ $details }}">
            <span class="bank-edi-face" aria-hidden="true"><x-ask-chrono-bot variant="visor" :size="28" /></span>
            <span class="bank-proposal__label">Propozycja</span>
            <span class="bank-proposal__short">Edi</span>
        </span>
        @if($canEdit)
            <div class="bank-proposal__actions">
                <button type="button" class="bank-proposal__action bank-proposal__action--accept"
                        wire:click="confirmCostLink({{ $link->id }}, '{{ $axis }}')" wire:loading.attr="disabled"
                        @if($document)
                            wire:target="confirmCostLink({{ $link->id }}, 'ksef')"
                        @endif
                        data-tip="Zatwierdź {{ $subject }}" aria-label="Zatwierdź {{ $subject }}: {{ $label }}">
                    @if($document)
                        <span class="bank-ksef-saving" aria-hidden="true">…</span>
                    @endif
                    <svg class="bank-edi-check" viewBox="0 0 20 20" aria-hidden="true">
                        <path pathLength="1" d="m3 10 4.5 4.5L17 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
                <button type="button" class="bank-proposal__action bank-proposal__action--reject"
                        wire:click="rejectCostLink({{ $link->id }}, '{{ $axis }}')" wire:loading.attr="disabled"
                        wire:confirm="Odrzucić tę propozycję? Nie wróci sama z tytułu przelewu."
                        data-tip="Odrzuć {{ $subject }}" aria-label="Odrzuć {{ $subject }}: {{ $label }}">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>
        @endif
    </div>
    @if($document)
        <x-bank-preview-link :link="$link" axis="ksef" class="bank-proposal__title bank-ksef-document" data-tip="{{ $details }}">
            <span class="bank-ksef-stamp"><i class="bi bi-file-earmark-text-fill" aria-hidden="true"></i> KSeF</span>
            <span class="font-mono">{{ $label }}</span>
            <i class="bi bi-eye" aria-hidden="true"></i>
        </x-bank-preview-link>
        @if($invoice->seller_name)
            <div class="bank-ksef-seller">{{ $invoice->seller_name }}</div>
        @endif
    @else
        <x-bank-preview-link :link="$link" axis="cost" class="bank-proposal__title" data-tip="{{ $details }}">
            {{ $label }} <i class="bi bi-eye" aria-hidden="true"></i>
        </x-bank-preview-link>
    @endif
    <div class="bank-proposal__meta font-mono">
        <span class="bank-proposal__code">
            @if($batchCode)
                {{ $batchCode }} <i class="bi bi-chevron-right" aria-hidden="true"></i>
            @endif
            @if($document)
                {{ $invoice->issue_date?->format('d.m.Y') }}
            @else
                {{ $entry->paymentCode() }}
            @endif
        </span>
        <span>{{ number_format((float) $link->amount, 2, ',', ' ') }} {{ $link->currency }}</span>
    </div>
</div>
