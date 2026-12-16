@props(['entry', 'bankLinks'])

@php
    $paid = $bankLinks->isNotEmpty();
@endphp
<div class="cr-bank-status" wire:key="cost-bank-{{ $layout ?? 'row' }}-{{ $entry->id }}-{{ $bankLinks->count() }}-{{ $statementFilter }}">
    <span @class(['cr-pay', $paid ? 'cr-pay--yes' : 'cr-pay--no'])>
        <i class="bi {{ $paid ? 'bi-check-circle' : 'bi-circle' }}" aria-hidden="true"></i>
        {{ $paid ? 'Opłacono' : 'Nieopłacono' }}
    </span>

    @if($paid)
        <div class="cr-links">
            @foreach($bankLinks as $link)
                <div class="cr-bank-link" wire:key="cost-bank-link-{{ $layout ?? 'row' }}-{{ $link->id }}">
                    <a
                        href="{{ route('bank-transactions.show', $link->bankTransaction) }}"
                        class="table-link table-link--muted cr-link"
                        data-tip="Wyciąg: {{ $link->bankTransaction->displayTitle() }}"
                    >
                        <i class="bi bi-bank"></i>
                        <span class="cr-link__text">{{ $link->bankTransaction->displayTitle() }}</span>
                    </a>
                    @if($canLink)
                        <button
                            type="button"
                            class="cr-bank-link__unlink"
                            wire:click="unlinkBankLink({{ $link->id }})"
                            wire:loading.attr="disabled"
                            data-tip="Odłącz operację"
                            aria-label="Odłącz operację bankową"
                        >
                            <i class="bi bi-x-lg"></i>
                        </button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if($canLink && ! $paid)
        <button
            type="button"
            class="cr-map-btn"
            wire:click="openBankPicker({{ $entry->id }})"
            wire:loading.attr="disabled"
            data-tip="{{ $statementFilter !== '' ? 'Powiąż obciążenie z wybranego wyciągu' : 'Wybierz wyciąg i powiąż obciążenie' }}"
        >
            + Z wyciągu
        </button>
    @endif
</div>
