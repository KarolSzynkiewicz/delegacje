@php
    $isSplitDoc = isset($split);
    $doc = $isSplitDoc ? $split : $transaction;
    $docId = $doc->id;
    $onParent = ! $isSplitDoc && $transaction->isSplit();
    $canEdit = $canUpdate ?? false;
    $noteValue = $isSplitDoc
        ? (string) ($splitRows[$docId]['notes'] ?? ($split->notes ?? ''))
        : (string) ($rows[$docId]['notes'] ?? ($transaction->notes ?? ''));
    $hasNote = trim($noteValue) !== '';
    $noteModel = $isSplitDoc ? "splitRows.{$docId}.notes" : "rows.{$docId}.notes";
    $noteError = $isSplitDoc ? "splitRows.$docId.notes" : "rows.$docId.notes";
    $noteMax = $isSplitDoc ? 500 : 2000;

    $label = $doc->hasInvoice() ? $doc->invoiceLabel() : null;
    $uploadProp = $isSplitDoc ? 'splitInvoiceUploads' : 'invoiceUploads';
    $downloadRoute = $isSplitDoc
        ? route('bank-transactions.splits.invoice', [$transaction, $split])
        : route('bank-transactions.invoice', $transaction);
    $removeAction = $isSplitDoc ? "removeSplitInvoice({$docId})" : "removeInvoice({$docId})";

    $linksSource = $isSplitDoc
        ? $split->activeCostLinks
        : $transaction->activeCostLinks->filter(fn ($l) => $l->bank_transaction_split_id === null);
    $ksefLinks = $linksSource
        ->filter(fn ($l) => $l->ksef_invoice_id && $l->ksefInvoice)
        ->unique('ksef_invoice_id')
        ->values();
    $pickerKey = $isSplitDoc ? 's:'.$split->id : (string) $transaction->id;
    [$proposedInvoices, $ksefLinks] = $ksefLinks->partition(fn ($l) => $l->status === \App\Models\CostLink::STATUS_PROPOSED);
    $ksefTitle = 'KSeF: '.$ksefLinks->map(fn ($l) => $l->ksefInvoice->invoice_number)->implode(', ');
@endphp

<div
    class="bank-doc-icons"
    wire:key="bank-doc-icons-{{ $layout ?? 'table' }}-{{ $isSplitDoc ? 's' : 't' }}{{ $docId }}-{{ $doc->invoice_path ? '1' : '0' }}-{{ $ksefLinks->count() }}"
    x-data="{
        noteOpen: false, ksefOpen: false,
        openNote() {
            this.ksefOpen = false;
            this.noteOpen = true;
            this.$nextTick(() => this.$refs.note?.focus());
        }
    }"
    @click.outside="ksefOpen = false"
>
    @foreach($proposedInvoices as $link)
        @include('livewire.partials.bank-proposal', ['document' => true])
    @endforeach

    <span class="bank-doc-ico-wrap">
        @if($doc->hasInvoice())
            <a
                href="{{ $downloadRoute }}"
                class="bank-doc-ico is-on"
                target="_blank"
                rel="noopener"
                data-tip="Otwórz fakturę: {{ $label }}"
            >
                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                <span>FV</span>
            </a>
            @if($canEdit)
                <button
                    type="button"
                    class="bank-doc-ico__x"
                    wire:click="{{ $removeAction }}"
                    wire:confirm="Usunąć plik FV z tej transakcji?"
                    wire:loading.attr="disabled"
                    wire:target="{{ $removeAction }}"
                    data-tip="Usuń fakturę"
                    aria-label="Usuń fakturę"
                >×</button>
            @endif
        @elseif($onParent)
            <span class="bank-doc-ico is-inherited" data-tip="Pliki FV dodajesz na podpozycjach">
                <i class="bi bi-diagram-2" aria-hidden="true"></i> FV
            </span>
        @elseif($canEdit)
            <label class="bank-doc-ico" data-tip="Dodaj plik FV">
                <input
                    type="file"
                    class="visually-hidden"
                    wire:model="{{ $uploadProp }}.{{ $docId }}"
                    accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                    aria-label="Załącznik faktury"
                >
                <span wire:loading.remove wire:target="{{ $uploadProp }}.{{ $docId }}">
                    <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                    <span>FV</span>
                </span>
                <span wire:loading wire:target="{{ $uploadProp }}.{{ $docId }}">…</span>
            </label>
        @else
            <span class="bank-doc-ico" data-tip="Brak pliku FV">
                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                <span>FV</span>
            </span>
        @endif
    </span>
    @error("{$uploadProp}.$docId")<span class="cr-inline-error">{{ $message }}</span>@enderror

    @if($ksefLinks->count() > 1)
        <span class="bank-doc-ico-wrap">
            <button
                type="button"
                class="bank-doc-ico is-on"
                data-edi-confirmed="{{ $ksefLinks->pluck('id')->implode(' ') }}"
                data-tip="{{ $ksefTitle }}"
                @click="noteOpen = false; ksefOpen = !ksefOpen"
                :aria-expanded="ksefOpen.toString()"
            >
                <i class="bi bi-file-earmark-check" aria-hidden="true"></i>
                <span>KSeF</span>
                <span class="bank-doc-ico__count">{{ $ksefLinks->count() }}</span>
            </button>
        </span>
        <div class="bank-note-pop bank-doc-pop" x-show="ksefOpen" x-cloak>
            @foreach($ksefLinks as $link)
                <div class="bank-doc-pop__row">
                    <x-bank-preview-link :link="$link" axis="ksef" class="bank-doc-pop__link" data-tip="{{ $link->ksefInvoice->invoice_number }}">
                        {{ $link->ksefInvoice->invoice_number }}
                    </x-bank-preview-link>
                    @if($canEdit)
                        <button
                            type="button"
                            class="bank-docs__unlink"
                            wire:click="unlinkCostLink({{ $link->id }})"
                            wire:loading.attr="disabled"
                            data-tip="Odłącz KSeF"
                            aria-label="Odłącz fakturę KSeF"
                        ><i class="bi bi-x-lg"></i></button>
                    @endif
                </div>
            @endforeach
            @if($canEdit)
                <button type="button" class="bank-doc-pop__add" data-bank-open="link" data-picker-for="{{ $pickerKey }}" data-link-kind="ksef">+ KSeF</button>
            @endif
        </div>
    @elseif($ksefLinks->count() === 1)
        <span class="bank-doc-ico-wrap">
            <x-bank-preview-link :link="$ksefLinks->first()" axis="ksef"
                class="bank-doc-ico is-on"
                data-edi-confirmed="{{ $ksefLinks->first()->id }}"
                data-tip="{{ $ksefTitle }}"
            >
                <i class="bi bi-file-earmark-check" aria-hidden="true"></i>
                <span>KSeF</span>
            </x-bank-preview-link>
            @if($canEdit)
                <button
                    type="button"
                    class="bank-doc-ico__x"
                    wire:click="unlinkCostLink({{ $ksefLinks->first()->id }})"
                    wire:loading.attr="disabled"
                    data-tip="Odłącz KSeF"
                    aria-label="Odłącz fakturę KSeF"
                >×</button>
            @endif
        </span>
    @elseif($proposedInvoices->isEmpty() && $canEdit)
        <button
            type="button"
            class="bank-doc-ico"
            data-bank-open="link" data-picker-for="{{ $pickerKey }}" data-link-kind="ksef"
            data-tip="Dodaj fakturę KSeF"
        >
            <i class="bi bi-file-earmark-check" aria-hidden="true"></i>
            <span>KSeF</span>
        </button>
    @elseif($proposedInvoices->isEmpty())
        <span class="bank-doc-ico" data-tip="Brak KSeF">
            <i class="bi bi-file-earmark-check" aria-hidden="true"></i>
            <span>KSeF</span>
        </span>
    @endif

    @if($canEdit || $hasNote)
        <button
            type="button"
            @class(['bank-doc-ico', 'bank-doc-ico--note', 'is-on' => $hasNote])
            data-tip="{{ $hasNote ? $noteValue : 'Uzasadnienie' }}"
            @click="openNote()"
            :aria-expanded="noteOpen.toString()"
            aria-label="{{ $hasNote ? 'Pokaż uzasadnienie' : 'Dodaj uzasadnienie' }}"
        >
            <i class="bi bi-chat-left-text{{ $hasNote ? '-fill' : '' }}" aria-hidden="true"></i>
        </button>
        @if($hasNote)
            <button type="button" class="bank-note-preview" @click="openNote()"
                    data-tip="{{ $noteValue }}" aria-haspopup="dialog">
                {{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($noteValue), 120, '…') }}
            </button>
        @endif
        <template x-teleport="body">
            <div x-show="noteOpen" x-cloak @keydown.escape.window="noteOpen = false">
                <div class="bank-note-modal">
                    <div class="bank-note-modal__backdrop" @click="noteOpen = false"></div>
                    <div class="bank-note-modal__card" role="dialog" aria-modal="true" aria-label="Uzasadnienie" @click.stop>
                        <div class="bank-note-modal__head">
                            <span>Uzasadnienie</span>
                            <button type="button" class="bank-note-modal__close" @click="noteOpen = false" aria-label="Zamknij">×</button>
                        </div>
                        <textarea
                            x-ref="note"
                            class="bank-note-modal__input @error($noteError) is-invalid @enderror"
                            wire:model.blur="{{ $noteModel }}"
                            maxlength="{{ $noteMax }}"
                            rows="8"
                            placeholder="Wpisz uzasadnienie…"
                            aria-label="Uzasadnienie"
                            @readonly(! $canEdit)
                        >{{ $noteValue }}</textarea>
                        @error($noteError)<span class="cr-inline-error">{{ $message }}</span>@enderror
                        <div class="bank-note-modal__foot">
                            <button type="button" class="bank-note-modal__done" @click="noteOpen = false">Gotowe</button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    @endif
</div>
