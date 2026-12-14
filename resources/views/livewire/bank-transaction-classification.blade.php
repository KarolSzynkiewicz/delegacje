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
<x-ui.card label="Klasyfikacja" class="mt-3">
    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        @if($transaction->financially_irrelevant)
            <x-ui.badge variant="secondary">Nieistotne</x-ui.badge>
        @else
            <x-ui.badge variant="success">Istotny finansowo</x-ui.badge>
        @endif
        @if($canUpdate)
            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="toggleIrrelevant">
                {{ $transaction->financially_irrelevant ? 'Oznacz jako istotny' : 'Oznacz jako nieistotne' }}
            </button>
        @endif
    </div>

    <div class="bank-meta-grid bank-meta-grid--2 mb-3">
        <div>
            <div class="bank-field-label">Kategoria</div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="fw-semibold">{{ $transaction->category ? $transaction->category_label : '—' }}</span>
                @if($canUpdate)
                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="openCategoryPicker">Wybierz</button>
                    @if($transaction->category)
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearCategory">Wyczyść</button>
                    @endif
                @endif
            </div>
        </div>
        <div>
            <div class="bank-field-label">Dotyczy</div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @if($transaction->concernableLabel())
                    @if($transaction->concernableUrl())
                        <a href="{{ $transaction->concernableUrl() }}" class="fw-semibold">{{ $transaction->concernableLabel() }}</a>
                    @else
                        <span class="fw-semibold">{{ $transaction->concernableLabel() }}</span>
                    @endif
                @else
                    <span class="text-muted">—</span>
                @endif
                @if($canUpdate)
                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="openConcernablePicker">Wybierz</button>
                @endif
            </div>
        </div>
    </div>

    <div>
        <div class="bank-field-label">Faktura (plik)</div>
        @if($transaction->hasInvoice())
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('bank-transactions.invoice', $transaction) }}" class="fw-semibold">{{ $transaction->invoiceLabel() }}</a>
                @if($canUpdate)
                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="removeInvoice" wire:confirm="Usunąć plik FV z tej transakcji?">Usuń</button>
                @endif
            </div>
        @elseif($canUpdate)
            <div class="d-flex flex-wrap align-items-end gap-2 mt-1">
                <input type="file" class="form-control form-control-sm" style="max-width: 16rem" wire:model="invoiceUpload" accept=".pdf,.jpg,.jpeg,.png,.webp">
                <button type="button" class="btn btn-sm btn-primary" wire:click="saveInvoice" wire:loading.attr="disabled">Zapisz</button>
            </div>
            @error('invoiceUpload') <div class="small text-danger mt-1">{{ $message }}</div> @enderror
        @else
            <div class="text-muted">—</div>
        @endif
    </div>
</x-ui.card>

@if($categoryPickerOpen)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="bank-cat-picker-{{ $transaction->id }}"
            wire:click="closeCategoryPicker"
            x-data
            x-on:keydown.escape.window="$wire.closeCategoryPicker()"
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
                    <button type="button" class="btn-close btn-close-white flex-shrink-0 mt-1" aria-label="Zamknij" wire:click="closeCategoryPicker"></button>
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
                                            wire:click="pickCategory(@js($code))"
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
@endif

@if($concernablePickerOpen)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="bank-concern-picker-{{ $transaction->id }}-{{ $concernablePickerType }}"
            wire:click="closeConcernablePicker"
            x-data
            x-on:keydown.escape.window="$wire.closeConcernablePicker()"
        >
            <div class="cr-cat-picker-panel cr-concern-panel" role="dialog" aria-modal="true" aria-label="Dotyczy" @click.stop>
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true"><i class="bi bi-bullseye"></i></span>
                        <div>
                            <h6 class="mb-0">Dotyczy</h6>
                            <div class="cr-cat-picker-head__hint">Obiekt rozliczeniowy przelewu</div>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white flex-shrink-0 mt-1" aria-label="Zamknij" wire:click="closeConcernablePicker"></button>
                </div>
                <div class="cr-cat-picker-body">
                    <div class="cr-concern-types mb-3">
                        @foreach($concernableTypeOptions as $type => $label)
                            <button
                                type="button"
                                class="cr-concern-type {{ $concernablePickerType === $type ? 'cr-concern-type--on' : '' }}"
                                wire:click="setConcernablePickerType(@js($type))"
                            >{{ $label }}</button>
                        @endforeach
                    </div>
                    <input
                        type="search"
                        class="form-control form-control-sm mb-3"
                        wire:model.live.debounce.250ms="concernableSearch"
                        placeholder="Szukaj…"
                        autocomplete="off"
                    >
                    <div class="cr-concern-list">
                        @forelse($concernableOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf {{ (int) $transaction->concernable_id === $option['id'] && $transaction->concernable_type === $concernablePickerType ? 'cr-cat-picker-leaf--on' : '' }}"
                                wire:click="pickConcernable({{ $option['id'] }})"
                            >{{ $option['label'] }}</button>
                        @empty
                            <div class="text-muted small py-2">Brak wyników.</div>
                        @endforelse
                    </div>
                    <div class="mt-3">
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearConcernable">Wyczyść powiązanie</button>
                    </div>
                </div>
            </div>
        </div>
    @endteleport
@endif
