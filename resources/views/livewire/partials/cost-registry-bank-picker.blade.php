@if($bankPickerFor !== null)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="cost-bank-picker-{{ $bankPickerFor }}-{{ $statementFilter }}"
            wire:click="closeBankPicker"
            x-data="{
                q: @js($bankPickerSearch),
                matches(label) {
                    const needle = String(this.q || '').trim().toLowerCase();
                    if (!needle) return true;
                    return String(label || '').toLowerCase().includes(needle);
                },
                searchServer() {
                    $wire.set('bankPickerSearch', String(this.q || '').trim());
                }
            }"
            x-on:keydown.escape.window="$wire.closeBankPicker()"
        >
            <div
                class="cr-cat-picker-panel cr-concern-panel"
                role="dialog"
                aria-modal="true"
                aria-label="Powiąż operację z wyciągu"
                @click.stop
                wire:loading.class="opacity-75"
            >
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true">
                            <i class="bi bi-bank"></i>
                        </span>
                        <div>
                            <h6 class="mb-0">Operacja z wyciągu</h6>
                            <div class="cr-cat-picker-head__hint">
                                Wybierz obciążenie, które chcesz powiązać z kosztem.
                            </div>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn-close btn-close-white flex-shrink-0 mt-1"
                        aria-label="Zamknij"
                        wire:click="closeBankPicker"
                    ></button>
                </div>

                <div class="cr-cat-picker-body">
                    <x-ui.input type="select" name="statementFilter" id="cr-picker-statement" wire:model.live="statementFilter" class="form-select-sm mb-2" aria-label="Wyciąg">
                        <option value="">Wybierz wyciąg</option>
                        @foreach($statements as $statement)
                            <option value="{{ $statement->id }}">{{ $statementLabels[$statement->id] ?? $statement->mappingLabel() }}</option>
                        @endforeach
                    </x-ui.input>

                    @if($statementFilter === '')
                        <p class="small text-muted mb-0">Najpierw wskaż wyciąg. Potem zobaczysz jego obciążenia.</p>
                    @else
                        <x-ui.input
                            type="search"
                            name="bankPickerSearch"
                            class="form-control-sm mb-1"
                            x-model="q"
                            x-on:keydown.enter.prevent="searchServer()"
                            placeholder="Tytuł lub kwota"
                            aria-label="Szukaj w wyciągu"
                            autocomplete="off"
                        />
                        <div class="small text-muted mb-3">
                            Najpierw najbliższe kwotą i datą. Enter szuka w całym wyciągu.
                        </div>

                        <div class="cr-concern-list">
                            @forelse($bankPickerOptions as $option)
                                <button
                                    type="button"
                                    class="cr-cat-picker-leaf"
                                    x-show="matches(@js($option['label'].' '.$option['meta']))"
                                    x-cloak
                                    wire:click="pickBankLink({{ $option['id'] }})"
                                    wire:loading.attr="disabled"
                                >
                                    <span class="d-block">{{ $option['label'] }}</span>
                                    @if($option['meta'] !== '')
                                        <span class="d-block small text-muted">{{ $option['meta'] }}</span>
                                    @endif
                                </button>
                            @empty
                                <p class="small text-muted mb-0">
                                    Brak obciążeń{{ $bankPickerSearch !== '' ? ' dla „'.$bankPickerSearch.'”' : ' na tym wyciągu' }}.
                                </p>
                            @endforelse
                        </div>
                    @endif

                    @error('link')
                        <div class="alert alert-warning py-2 px-3 small mb-0 mt-3">{{ $message }}</div>
                    @enderror

                    <div class="d-flex justify-content-end gap-2 mt-3 pt-2 border-top border-secondary border-opacity-25">
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="closeBankPicker">
                            Anuluj
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endteleport
@endif
