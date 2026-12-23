@php
    $selectedKeys = $pickerSelectedConcernKeys ?? [];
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
                            <h6 class="mb-0">Tagi</h6>
                            <div class="cr-cat-picker-head__hint">Można zaznaczyć kilka obiektów</div>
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
                                class="cr-cat-picker-leaf {{ in_array($concernablePickerType.':'.$option['id'], $selectedKeys, true) ? 'cr-cat-picker-leaf--on' : '' }}"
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
                            Wyczyść tagi
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="closeConcernablePicker">
                            Gotowe
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endteleport
@endif
