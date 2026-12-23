@if($mpkPickerFor !== null)
    @php
        $mpkPickerBulk = str_starts_with((string) $mpkPickerFor, 'all:');
    @endphp
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="bank-mpk-picker-{{ $mpkPickerFor }}"
            wire:click="closeMpkPicker"
            x-data="{
                q: @js($mpkSearch),
                matches(label) {
                    const needle = String(this.q || '').trim().toLowerCase();
                    if (!needle) return true;
                    return String(label || '').toLowerCase().includes(needle);
                },
                searchServer() {
                    $wire.set('mpkSearch', String(this.q || '').trim());
                }
            }"
            x-on:keydown.escape.window="$wire.closeMpkPicker()"
        >
            <div
                class="cr-cat-picker-panel cr-concern-panel"
                role="dialog"
                aria-modal="true"
                aria-label="Wybierz MPK"
                @click.stop
                wire:loading.class="opacity-75"
            >
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true">
                            <i class="bi bi-diagram-3"></i>
                        </span>
                        <div>
                            <h6 class="mb-0">{{ $mpkPickerBulk ? 'Wspólne MPK' : 'MPK' }}</h6>
                            <div class="cr-cat-picker-head__hint">{{ $mpkPickerBulk ? 'Ustaw to samo MPK na wszystkich podpozycjach' : 'Miejsce powstania kosztu w P&amp;L' }}</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn-close btn-close-white flex-shrink-0 mt-1"
                        aria-label="Zamknij"
                        wire:click="closeMpkPicker"
                    ></button>
                </div>

                <div class="cr-cat-picker-body">
                    <div class="cr-concern-types mb-3">
                        @foreach($mpkTypeOptions as $type => $label)
                            <button
                                type="button"
                                class="cr-concern-type {{ $mpkPickerType === $type ? 'cr-concern-type--on' : '' }}"
                                wire:click="setMpkPickerType(@js($type))"
                                wire:loading.attr="disabled"
                            >
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>

                    @if($mpkPickerType !== 'company')
                        <input
                            type="search"
                            class="form-control form-control-sm mb-1"
                            x-model="q"
                            x-on:keydown.enter.prevent="searchServer()"
                            placeholder="Szukaj… (Enter = w bazie)"
                            aria-label="Szukaj MPK"
                            autocomplete="off"
                        >
                        <div class="small text-muted mb-3">Filtrowanie listy lokalnie; Enter szuka w bazie.</div>
                    @endif

                    <div class="cr-concern-list">
                        @forelse($mpkOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf {{ ($mpkPickerType === 'company' && $pickerSelectedMpkType === 'company') || ($pickerSelectedMpkId === $option['id'] && $pickerSelectedMpkType === $mpkPickerType) ? 'cr-cat-picker-leaf--on' : '' }}"
                                x-show="matches(@js($option['label']))"
                                x-cloak
                                wire:click="pickMpk({{ $mpkPickerType === 'company' ? 'null' : $option['id'] }})"
                                wire:loading.attr="disabled"
                            >
                                {{ $option['label'] }}
                            </button>
                        @empty
                            <p class="small text-muted mb-0">Brak wyników{{ $mpkSearch !== '' ? ' dla „'.$mpkSearch.'”' : '' }}.</p>
                        @endforelse
                    </div>

                    <div class="d-flex justify-content-between align-items-center gap-2 mt-3 pt-2 border-top border-secondary border-opacity-25">
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearMpk" wire:loading.attr="disabled">
                            Przywróć automatyczne MPK
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="closeMpkPicker" wire:loading.attr="disabled">
                            Anuluj
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endteleport
@endif
