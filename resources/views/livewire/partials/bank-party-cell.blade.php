@php
    $partyName = $transaction->displayCounterpartyName();
    $partyIban = $transaction->displayCounterpartyIban();
    $partyBic = $transaction->displayCounterpartyBic();
    $partyIbanFull = $partyIban === null ? null : trim(chunk_split($partyIban, 4, ' '));
    $partyIbanPretty = $partyIban === null
        ? null
        : (strlen($partyIban) > 12
            ? substr($partyIban, 0, 4).' '.substr($partyIban, 4, 4).' … '.substr($partyIban, -4)
            : $partyIbanFull);
    $partyTitle = collect([$partyName, $partyIbanFull, $partyBic])->filter()->implode("\n");
    $partyEmpty = ! $partyName && ! $partyIbanPretty && ! $partyBic;
@endphp
@if(! $partyEmpty || ($showEmpty ?? true))
<div class="bank-bank-party" @if($partyTitle !== '') data-tip="{{ $partyTitle }}" @endif>
    @if($partyName)
        <div class="bank-bank-party__name">{{ $partyName }}</div>
    @endif
    @if($partyIbanPretty || $partyBic)
        <div class="bank-bank-party__meta font-mono">
            @if($partyIbanPretty)<span>{{ $partyIbanPretty }}</span>@endif
            @if($partyIbanPretty && $partyBic)<span class="bank-bank-party__dot">·</span>@endif
            @if($partyBic)<span>{{ $partyBic }}</span>@endif
        </div>
    @endif
    @if($partyEmpty)
        <span class="text-muted">—</span>
    @endif
</div>
@endif
