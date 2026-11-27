@if($linkPickerFor !== null)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="bank-link-picker-{{ $linkPickerFor }}-{{ $linkPickerKind }}"
            wire:click="closeLinkPicker"
            x-data="{
                q: @js($linkPickerSearch),
                matches(label) {
                    const needle = String(this.q || '').trim().toLowerCase();
                    if (!needle) return true;
                    return String(label || '').toLowerCase().includes(needle);
                },
                searchServer() {
                    $wire.set('linkPickerSearch', String(this.q || '').trim());
                }
            }"
            x-on:keydown.escape.window="$wire.closeLinkPicker()"
        >
            <div
                class="cr-cat-picker-panel cr-concern-panel"
                role="dialog"
                aria-modal="true"
                aria-label="{{ $linkPickerKind === 'ksef' ? 'Powiąż fakturę KSeF' : 'Powiąż koszt z rejestru' }}"
                @click.stop
                wire:loading.class="opacity-75"
            >
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true">
                            <i class="bi {{ $linkPickerKind === 'ksef' ? 'bi-file-earmark-text' : 'bi-journal-text' }}"></i>
                        </span>
                        <div>
                            <h6 class="mb-0">{{ $linkPickerKind === 'ksef' ? 'Faktura KSeF' : 'Koszt z rejestru' }}</h6>
                            <div class="cr-cat-picker-head__hint">
                                {{ $linkPickerKind === 'ksef'
                                    ? 'Powiązanie przelewu z dokumentem KSeF'
                                    : 'Prawdziwy link do pozycji rejestru kosztów (nie „Dotyczy”)' }}
                            </div>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn-close btn-close-white flex-shrink-0 mt-1"
                        aria-label="Zamknij"
                        wire:click="closeLinkPicker"
                    ></button>
                </div>

                <div class="cr-cat-picker-body">
                    <input
                        type="search"
                        class="form-control form-control-sm mb-1"
                        x-model="q"
                        x-on:keydown.enter.prevent="searchServer()"
                        placeholder="Szukaj… (Enter = w bazie)"
                        aria-label="Szukaj"
                        autocomplete="off"
                    >
                    <div class="small text-muted mb-3">
                        Propozycje po kwocie/dacie; Enter szuka szerzej w bazie.
                    </div>

                    <div class="cr-concern-list">
                        @forelse($linkPickerOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf"
                                x-show="matches(@js($option['label']))"
                                x-cloak
                                wire:click="{{ $linkPickerKind === 'ksef' ? 'pickKsefLink('.$option['id'].')' : 'pickCostLink('.$option['id'].')' }}"
                                wire:loading.attr="disabled"
                            >
                                <span class="d-block">{{ $option['label'] }}</span>
                                @if(! empty($option['meta']))
                                    <span class="d-block small text-muted">{{ $option['meta'] }}</span>
                                @endif
                            </button>
                        @empty
                            <p class="small text-muted mb-0">
                                Brak propozycji{{ $linkPickerSearch !== '' ? ' dla „'.$linkPickerSearch.'”' : '' }}.
                                @if($linkPickerSearch === '')
                                    Wpisz frazę i naciśnij Enter.
                                @endif
                            </p>
                        @endforelse
                    </div>

                    @error('link')
                        <div class="alert alert-warning py-2 px-3 small mb-3">{{ $message }}</div>
                    @enderror

                    <div class="d-flex justify-content-end gap-2 mt-3 pt-2 border-top border-secondary border-opacity-25">
                        @if($linkPickerHubTxId)
                            <a
                                href="{{ route('cost-matching.index', ['tx' => $linkPickerHubTxId, 'company' => request('company'), 'mode' => 'bank']) }}"
                                class="btn btn-sm btn-outline-secondary"
                            >
                                Tablica matchingu
                            </a>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="closeLinkPicker">
                            Anuluj
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endteleport
@endif
