@php
    $import = $transaction->import;
    $kind = $import?->fileKindLabel();
    $bank = $import?->sourceBankName() ?: $transaction->bankAccount?->bankLabel();
    $sourceTitle = $import?->original_filename ?: ($bank && $kind ? $bank.' · '.$kind : null);
@endphp
<div class="bank-bank-source" @if($sourceTitle) title="{{ $sourceTitle }}" @endif>
    <span class="bank-bank-source__bank">{{ $bank ?: '—' }}</span>
    @if($kind)
        <span class="bank-bank-source__kind">{{ $kind }}</span>
    @endif
</div>
