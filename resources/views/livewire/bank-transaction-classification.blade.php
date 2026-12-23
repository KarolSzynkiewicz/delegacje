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
                    <button type="button" class="bank-tx-action" wire:click="openCategoryPicker">Wybierz</button>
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
                    <button type="button" class="bank-tx-action" wire:click="openMpkPicker">Wybierz</button>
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
            <div class="cr-cat-picker-panel cr-concern-panel" role="dialog" aria-modal="true" aria-label="Tagi" @click.stop>
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true"><i class="bi bi-bullseye"></i></span>
                        <div>
                            <h6 class="mb-0">Tagi</h6>
                            <div class="cr-cat-picker-head__hint">Można zaznaczyć kilka obiektów</div>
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
                                class="cr-cat-picker-leaf {{ in_array($concernablePickerType.':'.$option['id'], $pickerSelectedConcernKeys ?? [], true) ? 'cr-cat-picker-leaf--on' : '' }}"
                                wire:click="pickConcernable({{ $option['id'] }})"
                            >{{ $option['label'] }}</button>
                        @empty
                            <div class="text-muted small py-2">Brak wyników.</div>
                        @endforelse
                    </div>
                    <div class="mt-3">
                        <button type="button" class="bank-tx-action" wire:click="clearConcernable">Wyczyść tagi</button>
                        <button type="button" class="bank-tx-action" wire:click="closeConcernablePicker">Gotowe</button>
                    </div>
                </div>
            </div>
        </div>
    @endteleport
@endif

@if($mpkPickerOpen)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="bank-mpk-picker-{{ $transaction->id }}-{{ $mpkPickerType }}"
            wire:click="closeMpkPicker"
            x-data
            x-on:keydown.escape.window="$wire.closeMpkPicker()"
        >
            <div class="cr-cat-picker-panel cr-concern-panel" role="dialog" aria-modal="true" aria-label="MPK" @click.stop>
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true"><i class="bi bi-diagram-3"></i></span>
                        <div>
                            <h6 class="mb-0">MPK</h6>
                            <div class="cr-cat-picker-head__hint">Miejsce powstania kosztu w P&amp;L</div>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white flex-shrink-0 mt-1" aria-label="Zamknij" wire:click="closeMpkPicker"></button>
                </div>
                <div class="cr-cat-picker-body">
                    <div class="cr-concern-types mb-3">
                        @foreach($mpkTypeOptions as $type => $label)
                            <button
                                type="button"
                                class="cr-concern-type {{ $mpkPickerType === $type ? 'cr-concern-type--on' : '' }}"
                                wire:click="setMpkPickerType(@js($type))"
                            >{{ $label }}</button>
                        @endforeach
                    </div>
                    @if($mpkPickerType !== 'company')
                        <input
                            type="search"
                            class="form-control form-control-sm mb-3"
                            wire:model.live.debounce.250ms="mpkSearch"
                            placeholder="Szukaj…"
                            autocomplete="off"
                        >
                    @endif
                    <div class="cr-concern-list">
                        @forelse($mpkOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf {{ ($mpkPickerType === 'company' && $transaction->mpk_type === 'company') || ((int) $transaction->mpk_id === $option['id'] && $transaction->mpk_type === $mpkPickerType) ? 'cr-cat-picker-leaf--on' : '' }}"
                                wire:click="pickMpk({{ $mpkPickerType === 'company' ? 'null' : $option['id'] }})"
                            >{{ $option['label'] }}</button>
                        @empty
                            <div class="text-muted small py-2">Brak wyników.</div>
                        @endforelse
                    </div>
                    <div class="mt-3">
                        <button type="button" class="bank-tx-action" wire:click="clearMpk">Przywróć automatyczne MPK</button>
                    </div>
                </div>
            </div>
        </div>
    @endteleport
@endif
