@php
    $taxonomyColumns = [];
    foreach ($categoryGroupOptions as $groupKey => $groupLabel) {
        $taxonomyColumns[] = [
            'key' => $groupKey,
            'label' => $groupLabel,
            'leaves' => \App\Support\CostTaxonomy::leavesForGroup($groupKey),
        ];
    }
@endphp

{{-- bez reveal: nested Livewire / morph potrafi zostawić .cl-reveal na opacity:0 --}}
<div class="bank-tx-class-root">
<section class="bank-tx-panel bank-tx-class">
    <div class="bank-tx-panel__label">Klasyfikacja</div>
    <div class="bank-tx-class__row">
        @if($transaction->financially_irrelevant)
            <x-ui.badge variant="secondary">Nieistotne</x-ui.badge>
        @else
            <x-ui.badge variant="success">Istotny finansowo</x-ui.badge>
        @endif
        @if($canUpdate)
            <button type="button" class="bank-tx-action" wire:click="toggleIrrelevant">
                {{ $transaction->financially_irrelevant ? 'Oznacz jako istotny' : 'Oznacz jako nieistotne' }}
            </button>
        @endif
    </div>

    <div class="bank-tx-grid bank-tx-class__grid">
        <div>
            <div class="bank-field-label">Kategoria</div>
            <div class="bank-tx-class__value">
                <span>{{ $transaction->category ? $transaction->category_label : '—' }}</span>
                @if($canUpdate)
                    <button type="button" class="bank-tx-action" data-bank-open="category" data-selected-category="{{ $transaction->category }}">Wybierz</button>
                    @if($transaction->category)
                        <button type="button" class="bank-tx-action" wire:click="clearCategory">Wyczyść</button>
                    @endif
                @endif
            </div>
        </div>
        <div>
            <div class="bank-field-label">Tagi</div>
            <div class="bank-tx-class__value">
                @include('livewire.partials.concern-tags', [
                    'items' => $transaction->concernItems(),
                    'canEdit' => $canUpdate,
                    'pickerFor' => $canUpdate ? 'detail' : null,
                    'removeKind' => $canUpdate ? 'class' : null,
                    'openPicker' => 'openConcernablePickerDetail',
                    'emptyLabel' => '+ tag',
                ])
            </div>
        </div>
        <div>
            <div class="bank-field-label">MPK</div>
            <div class="bank-tx-class__value">
                <span>{{ $transaction->resolvedMpkLabel() ?: '—' }}</span>
                @if($canUpdate)
                    <button type="button" class="bank-tx-action" data-bank-open="mpk" data-mpk-type="{{ $transaction->mpk_type }}" data-mpk-id="{{ $transaction->mpk_id }}">Wybierz</button>
                @endif
            </div>
        </div>
    </div>

    <div class="bank-tx-class__invoice">
        <div class="bank-field-label">Faktura (plik)</div>
        @if($transaction->hasInvoice())
            <div class="bank-tx-class__value">
                <a href="{{ route('bank-transactions.invoice', $transaction) }}">{{ $transaction->invoiceLabel() }}</a>
                @if($canUpdate)
                    <button type="button" class="bank-tx-action" wire:click="removeInvoice" wire:confirm="Usunąć plik FV z tej transakcji?">Usuń</button>
                @endif
            </div>
        @elseif($canUpdate)
            <div class="bank-tx-class__upload">
                <label class="bank-tx-action bank-tx-action--file">
                    <input type="file" class="visually-hidden" wire:model="invoiceUpload" accept=".pdf,.jpg,.jpeg,.png,.webp">
                    <span wire:loading.remove wire:target="invoiceUpload">Wybierz plik</span>
                    <span wire:loading wire:target="invoiceUpload">Wgrywanie…</span>
                </label>
                <button type="button" class="bank-tx-action bank-tx-action--primary" wire:click="saveInvoice" wire:loading.attr="disabled">Zapisz</button>
            </div>
            @error('invoiceUpload') <div class="small text-danger mt-1">{{ $message }}</div> @enderror
        @else
            <div class="bank-tx-muted">—</div>
        @endif
    </div>
</section>

@teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="bank-cat-picker-{{ $transaction->id }}"
            data-bank-picker="category"
            data-bank-owner="{{ $this->getId() }}"
            hidden
            wire:ignore
        >
            <div class="cr-cat-picker-panel" role="dialog" aria-modal="true" aria-label="Wybierz kategorię" @click.stop>
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true"><i class="bi bi-tags"></i></span>
                        <div>
                            <h6 class="mb-0">Kategoria kosztu</h6>
                            <div class="cr-cat-picker-head__hint">Klasyfikacja przelewu bankowego</div>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white flex-shrink-0 mt-1" aria-label="Zamknij" data-bank-picker-close></button>
                </div>
                <div class="cr-cat-picker-body">
                    <div class="cr-cat-picker-grid">
                        @foreach($taxonomyColumns as $column)
                            <div class="cr-cat-picker-col">
                                <div class="cr-cat-picker-col__title">{{ $column['label'] }}</div>
                                <div class="cr-cat-picker-col__leaves">
                                    @foreach($column['leaves'] as $code => $label)
                                        <button
                                            type="button"
                                            class="cr-cat-picker-leaf {{ $transaction->category === $code ? 'cr-cat-picker-leaf--on' : '' }}"
                                            data-cat-leaf="{{ $code }}"
                                        >{{ $label }}</button>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    @endteleport

@include('livewire.partials.bank-concernable-picker', [
    'bankPickerOwner' => $this->getId(),
    'concernablePickerOpen' => $concernablePickerOpen,
])

@include('livewire.partials.bank-mpk-picker', [
    'mpkPickerVisible' => $mpkPickerOpen,
    'mpkPickerKey' => (string) $transaction->id,
    'mpkPickerBulk' => false,
    'selectedMpkType' => $transaction->mpk_type,
    'selectedMpkId' => $transaction->mpk_id,
    'mpkCatalog' => $mpkCatalog,
    'bankPickerOwner' => $this->getId(),
])
</div>
