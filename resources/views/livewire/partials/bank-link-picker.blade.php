@if($linkPickerFor !== null)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="bank-link-picker-{{ $linkPickerFor }}-{{ $linkPickerKind }}"
            wire:click="closeLinkPicker"
            x-data="{}"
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
                                data-tip="{{ $linkPickerKind === 'ksef' ? 'Tylko faktury bez pełnego pokrycia przelewem' : 'Tylko koszty bez pełnego pokrycia przelewem' }}"
                            >Wolne</button>
                        </div>
                        @if($linkPickerKind === 'cost')
                            <div class="bank-cost-pick__sources" role="group" aria-label="Źródło kosztu">
                                <button type="button" class="bank-yn__opt {{ $linkSource === '' ? 'is-on' : '' }}" wire:click="$set('linkSource', '')">Źródła</button>
                                @foreach(\App\Models\CostEntry::sourceTypeOptions() as $code => $label)
                                    <button type="button" class="bank-yn__opt {{ $linkSource === $code ? 'is-on' : '' }}" wire:click="$set('linkSource', '{{ $code }}')">{{ $label }}</button>
                                @endforeach
                            </div>
                        @endif
                        <input
                            type="search"
                            class="form-control form-control-sm"
                            wire:model.live.debounce.300ms="linkPickerSearch"
                            placeholder="{{ $linkPickerKind === 'ksef' ? 'Kontrahent, numer FV, NIP…' : 'Nazwa kosztu…' }}"
                            aria-label="{{ $linkPickerKind === 'ksef' ? 'Szukaj faktury KSeF' : 'Szukaj kosztu' }}"
                            autocomplete="off"
                        >
                    </div>

                    <div class="cr-concern-list bank-cost-list">
                        @forelse($linkPickerOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf bank-cost-row"
                                wire:click="{{ $linkPickerKind === 'ksef' ? 'pickKsefLink('.$option['id'].')' : 'pickCostLink('.$option['id'].')' }}"
                                wire:loading.attr="disabled"
                            >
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
                            </button>
                        @empty
                            <p class="small text-muted mb-0">
                                @if($linkPickerKind === 'ksef')
                                    Brak faktur KSeF w tym zakresie. Poszerz „od–do” albo wyłącz „Wolne”.
                                @else
                                    Brak wolnych kosztów w tym zakresie. Poszerz „od–do” albo wyłącz „Wolne”.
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
