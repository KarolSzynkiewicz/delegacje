@php
    $invoices = ($ksefProposalsByTx ?? collect())->get($transaction->id);
@endphp
@if($invoices)
    @php
        $number = $invoices->first()->ksefInvoice->invoice_number;
        $hint = $invoices->count() === 1
            ? 'Pokaż propozycję KSeF: '.$number
            : 'Pokaż kolejną propozycję KSeF dla tej operacji ('.$invoices->count().')';
    @endphp
    <button type="button" class="bank-ksef-jump bank-ksef-jump--row"
            @click="showKsefProposal({{ $transaction->id }})" aria-label="{{ $hint }}" data-tip="{{ $hint }}">
        <i class="bi bi-file-earmark-text-fill" aria-hidden="true"></i>
        KSeF
        @if($invoices->count() > 1)
            <strong>{{ $invoices->count() }}</strong>
        @else
            <span>{{ $number }}</span>
        @endif
    </button>
@endif
