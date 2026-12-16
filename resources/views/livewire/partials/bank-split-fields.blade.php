@php
    $sid = $split->id;
    $number = $split->position + 1;
    $amount = (float) $split->amount;
    $share = (float) $transaction->amount > 0 ? 100 * $amount / (float) $transaction->amount : null;
@endphp
<div class="bank-child-fields">
    <span class="bank-child-index font-mono" data-tip="Podpozycja {{ $number }}">{{ $number }}</span>
    <div class="bank-child-amount {{ $transaction->isDebit() ? 'bank-amount--debit' : 'bank-amount--credit' }}">
        <span aria-hidden="true">{{ $transaction->isDebit() ? '−' : '+' }}</span>
        @if($split->activeCostLinks->contains('match_method', 'zx'))
            <span class="font-mono" data-tip="Kwota z paczki ZX. Aby ją zmienić, odłącz koszt.">{{ number_format($amount, 2, ',', ' ') }}</span>
        @elseif($canUpdate)
            <input type="text" inputmode="decimal"
                   class="form-control form-control-sm font-mono bank-child-amount__input @error("splitRows.$sid.amount") is-invalid @enderror"
                   wire:model.blur="splitRows.{{ $sid }}.amount"
                   value="{{ $splitRows[$sid]['amount'] ?? ($amount ? number_format($amount, 2, ',', ' ') : '') }}"
                   placeholder="0,00" aria-label="Kwota podpozycji {{ $number }}">
        @else
            <span class="font-mono">{{ number_format($amount, 2, ',', ' ') }}</span>
        @endif
        <span class="bank-child-amount__ccy font-mono">{{ $transaction->currency }}</span>
    </div>
    @if($share !== null)
        <span class="bank-child-share font-mono" data-tip="Udział w kwocie operacji"
              style="--share: {{ min(100, max(0, $share)) }}%">
            {{ rtrim(rtrim(number_format($share, 1, ',', ' '), '0'), ',') }}%
        </span>
    @endif
    @if($canUpdate)
        <input type="text" class="form-control form-control-sm bank-child-name @error("splitRows.$sid.name") is-invalid @enderror"
               wire:model.blur="splitRows.{{ $sid }}.name"
               value="{{ $splitRows[$sid]['name'] ?? $split->name }}"
               placeholder="Podpozycja {{ $number }}" maxlength="120" aria-label="Nazwa podpozycji {{ $number }}">
        <button type="button" class="bank-child-remove"
                wire:click="removeChildSplit({{ $sid }})"
                wire:confirm="Usunąć podpozycję {{ $number }} wraz z jej plikiem FV i powiązaniami?{{ $transaction->splits->count() === 2 ? ' Pozostała pozycja zostanie scalona z operacją.' : '' }}"
                wire:loading.attr="disabled" wire:target="removeChildSplit({{ $sid }})"
                data-tip="Usuń podpozycję" aria-label="Usuń podpozycję {{ $number }}">
            <i class="bi bi-trash3" aria-hidden="true"></i>
        </button>
    @else
        <span class="bank-child-label">{{ $split->label() }}</span>
    @endif
    @error("splitRows.$sid.amount")<span class="cr-inline-error">{{ $message }}</span>@enderror
    @error("splitRows.$sid.name")<span class="cr-inline-error">{{ $message }}</span>@enderror
</div>
