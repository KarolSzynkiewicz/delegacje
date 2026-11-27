@if($concernablePickerFor !== null)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="bank-concern-picker-{{ $concernablePickerFor }}"
            wire:click="closeConcernablePicker"
            x-data="{
                q: @js($concernableSearch),
                matches(label) {
                    const needle = String(this.q || '').trim().toLowerCase();
                    if (!needle) return true;
                    return String(label || '').toLowerCase().includes(needle);
                },
                searchServer() {
                    $wire.set('concernableSearch', String(this.q || '').trim());
                }
            }"
            x-on:keydown.escape.window="$wire.closeConcernablePicker()"
        >
            <div
                class="cr-cat-picker-panel cr-concern-panel"
                role="dialog"
                aria-modal="true"
                aria-label="Wybierz, czego dotyczy przelew"
                @click.stop
                wire:loading.class="opacity-75"
            >
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true">
                            <i class="bi bi-bullseye"></i>
                        </span>
                        <div>
                            <h6 class="mb-0">Dotyczy</h6>
                            <div class="cr-cat-picker-head__hint">Obiekt rozliczeniowy przelewu</div>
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
                                wire:loading.attr="disabled"
                            >
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>

                    <input
                        type="search"
                        class="form-control form-control-sm mb-1"
                        x-model="q"
                        x-on:keydown.enter.prevent="searchServer()"
                        placeholder="Szukaj… (Enter = w bazie)"
                        aria-label="Szukaj obiektu"
                        autocomplete="off"
                    >
                    <div class="small text-muted mb-3">Filtrowanie listy lokalnie; Enter szuka w bazie.</div>

                    <div class="cr-concern-list">
                        @forelse($concernableOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf {{ $pickerSelectedConcernableId === $option['id'] && $pickerSelectedConcernableType === $concernablePickerType ? 'cr-cat-picker-leaf--on' : '' }}"
                                x-show="matches(@js($option['label']))"
                                x-cloak
                                wire:click="pickConcernable({{ $option['id'] }})"
                                wire:loading.attr="disabled"
                            >
                                {{ $option['label'] }}
                            </button>
                        @empty
                            <p class="small text-muted mb-0">Brak wyników{{ $concernableSearch !== '' ? ' dla „'.$concernableSearch.'”' : '' }}.</p>
                        @endforelse
                    </div>

                    <div class="d-flex justify-content-between align-items-center gap-2 mt-3 pt-2 border-top border-secondary border-opacity-25">
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearConcernable" wire:loading.attr="disabled">
                            Wyczyść „dotyczy”
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="closeConcernablePicker" wire:loading.attr="disabled">
                            Anuluj
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endteleport
@endif
