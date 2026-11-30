@props(['entry', 'bankLinks'])

<div class="cr-links" wire:key="cost-bank-{{ $entry->id }}-{{ $bankLinks->count() }}-{{ $statementFilter }}">
    @foreach($bankLinks as $link)
        <div class="cr-bank-link" wire:key="cost-bank-link-{{ $link->id }}">
            <a
                href="{{ route('bank-transactions.show', $link->bankTransaction) }}"
                class="cr-link"
                title="Wyciąg: {{ $link->bankTransaction->displayTitle() }}"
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
                    title="Odłącz operację"
                    aria-label="Odłącz operację bankową"
                >
                    <i class="bi bi-x-lg"></i>
                </button>
            @endif
        </div>
    @endforeach

    @if($canLink)
        <button
            type="button"
            class="cr-map-btn"
            wire:click="openBankPicker({{ $entry->id }})"
            wire:loading.attr="disabled"
            title="{{ $statementFilter !== '' ? 'Powiąż obciążenie z wybranego wyciągu' : 'Wybierz wyciąg i powiąż obciążenie' }}"
        >
            + Z wyciągu
        </button>
    @elseif($bankLinks->isEmpty())
        <span class="text-muted small">—</span>
    @endif
</div>
