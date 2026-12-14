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
                    @if($linkPickerKind === 'cost')
                        <div class="bank-cost-pick">
                            <div class="bank-cost-pick__range">
                                <label>
                                    <span>Od</span>
                                    <input type="text" inputmode="decimal" class="form-control form-control-sm" wire:model.live.debounce.300ms="linkAmountMin" placeholder="0,00" aria-label="Kwota od">
                                </label>
                                <label>
                                    <span>Do</span>
                                    <input type="text" inputmode="decimal" class="form-control form-control-sm" wire:model.live.debounce.300ms="linkAmountMax" placeholder="0,00" aria-label="Kwota do">
                                </label>
                                <button
                                    type="button"
                                    class="bank-yn__opt {{ $linkOnlyFree ? 'is-on' : '' }}"
                                    wire:click="$toggle('linkOnlyFree')"
                                    title="Tylko koszty bez pełnego pokrycia przelewem"
                                >Wolne</button>
                            </div>
                            <div class="bank-cost-pick__sources" role="group" aria-label="Źródło kosztu">
                                <button type="button" class="bank-yn__opt {{ $linkSource === '' ? 'is-on' : '' }}" wire:click="$set('linkSource', '')">Źródła</button>
                                @foreach(\App\Models\CostEntry::sourceTypeOptions() as $code => $label)
                                    <button type="button" class="bank-yn__opt {{ $linkSource === $code ? 'is-on' : '' }}" wire:click="$set('linkSource', '{{ $code }}')">{{ $label }}</button>
                                @endforeach
                            </div>
                            <input
                                type="search"
                                class="form-control form-control-sm"
                                wire:model.live.debounce.300ms="linkPickerSearch"
                                placeholder="Nazwa kosztu…"
                                aria-label="Szukaj kosztu"
                                autocomplete="off"
                            >
                        </div>
                    @else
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
                    @endif

                    <div class="cr-concern-list {{ $linkPickerKind === 'cost' ? 'bank-cost-list' : '' }}">
                        @forelse($linkPickerOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf bank-cost-row"
                                @if($linkPickerKind !== 'cost')
                                    x-show="matches(@js($option['label']))"
                                    x-cloak
                                @endif
                                wire:click="{{ $linkPickerKind === 'ksef' ? 'pickKsefLink('.$option['id'].')' : 'pickCostLink('.$option['id'].')' }}"
                                wire:loading.attr="disabled"
                            >
                                @if($linkPickerKind === 'cost')
                                    <span class="bank-cost-row__main">
                                        <span class="bank-cost-row__name">{{ $option['label'] }}</span>
                                        <span class="bank-cost-row__amt font-mono">{{ $option['amount'] ?? '' }}</span>
                                    </span>
                                    <span class="bank-cost-row__meta">
                                        <span class="bank-cost-row__src">{{ $option['source'] ?? '' }}</span>
                                        @if(! empty($option['meta']))
                                            <span>{{ $option['meta'] }}</span>
                                        @endif
                                    </span>
                                @else
                                    <span class="d-block">{{ $option['label'] }}</span>
                                    @if(! empty($option['meta']))
                                        <span class="d-block small text-muted">{{ $option['meta'] }}</span>
                                    @endif
                                @endif
                            </button>
                        @empty
                            <p class="small text-muted mb-0">
                                @if($linkPickerKind === 'cost')
                                    Brak wolnych kosztów w tym zakresie. Poszerz „od–do” albo wyłącz „Wolne”.
                                @else
                                    Brak propozycji{{ $linkPickerSearch !== '' ? ' dla „'.$linkPickerSearch.'”' : '' }}.
                                    @if($linkPickerSearch === '')
                                        Wpisz frazę i naciśnij Enter.
                                    @endif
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
