@php
    $import = $transaction->import;
    $kind = $import?->fileKindLabel();
    $bank = $import?->sourceBankName() ?: $transaction->bankAccount?->resolvedBankLabel();
    $code = $import?->sourceBankCode() ?: $transaction->bankAccount?->resolvedBankCode();
    $file = $import?->original_filename;
    $sourceTitle = collect([$bank, $kind])->filter()->implode(' · ');
    if ($file && $file !== $sourceTitle) {
        $sourceTitle = $sourceTitle !== '' ? $sourceTitle."\n".$file : $file;
    }
@endphp
<div class="bank-bank-source" @if($sourceTitle !== '') data-tip="{{ $sourceTitle }}" @endif>
    <x-bank-mark :code="$code" />
</div>
