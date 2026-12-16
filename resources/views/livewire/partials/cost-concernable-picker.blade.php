@php
    $selectedId = null;
    $selectedType = $concernablePickerType;
    if ($concernablePickerFor === 'draft') {
        $selectedId = $draft['concernable_id'] !== '' ? (int) $draft['concernable_id'] : null;
        $selectedType = $draft['concernable_type'] !== '' ? $draft['concernable_type'] : $concernablePickerType;
    } elseif (is_string($concernablePickerFor) && ctype_digit($concernablePickerFor)) {
        $entry = $entries->getCollection()->firstWhere('id', (int) $concernablePickerFor)
            ?? \App\Models\CostEntry::query()->find((int) $concernablePickerFor);
        $selectedId = $entry?->concernable_id ? (int) $entry->concernable_id : null;
        $selectedType = $entry?->concernable_type ?: $concernablePickerType;
    }
@endphp

@if($concernablePickerFor !== null)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="cr-concern-picker-{{ $concernablePickerFor }}-{{ $concernablePickerType }}"
            wire:click="closeConcernablePicker"
            x-data
            x-on:keydown.escape.window="$wire.closeConcernablePicker()"
        >
            <div
                class="cr-cat-picker-panel cr-concern-panel"
                role="dialog"
                aria-modal="true"
                aria-label="Wybierz, czego dotyczy koszt"
                @click.stop
            >
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true">
                            <i class="bi bi-bullseye"></i>
                        </span>
                        <div>
                            <h6 class="mb-0">Dotyczy</h6>
                            <div class="cr-cat-picker-head__hint">Wybierz obiekt rozliczeniowy albo wyczyść powiązanie</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn-close btn-close-white flex-shrink-0 mt-1"
                        aria-label="Zamknij"
                        wire:click="closeConcernablePicker"
                    ></button>
                </div>

                <div class="cr-cat-picker-body">
                    <div class="cr-concern-types mb-3">
                        @foreach($concernableTypeOptions as $type => $label)
                            <button
                                type="button"
                                class="cr-concern-type {{ $concernablePickerType === $type ? 'cr-concern-type--on' : '' }}"
                                wire:click="setConcernablePickerType(@js($type))"
                            >
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>

                    <x-ui.input
                        type="search"
                        name="concernableSearch"
                        class="form-control-sm mb-3"
                        wire:model.live.debounce.250ms="concernableSearch"
                        placeholder="Szukaj…"
                        aria-label="Szukaj obiektu"
                        autocomplete="off"
                    />

                    <div class="cr-concern-list">
                        @forelse($concernableOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf {{ $selectedId === $option['id'] && $selectedType === $concernablePickerType ? 'cr-cat-picker-leaf--on' : '' }}"
                                wire:click="pickConcernable({{ $option['id'] }})"
                            >
                                {{ $option['label'] }}
                            </button>
                        @empty
                            <p class="small text-muted mb-0">Brak wyników{{ $concernableSearch !== '' ? ' dla „'.$concernableSearch.'”' : '' }}.</p>
                        @endforelse
                    </div>

                    <div class="d-flex justify-content-between align-items-center gap-2 mt-3 pt-2 border-top border-secondary border-opacity-25">
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearConcernable">
                            Wyczyść „dotyczy”
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="closeConcernablePicker">
                            Anuluj
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endteleport
@endif
