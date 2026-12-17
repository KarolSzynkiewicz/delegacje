@if($ksefPickerFor !== null)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="cost-ksef-picker-{{ $ksefPickerFor }}"
            wire:click="closeKsefPicker"
            x-data="{}"
            x-on:keydown.escape.window="$wire.closeKsefPicker()"
        >
            <div
                class="cr-cat-picker-panel cr-concern-panel"
                role="dialog"
                aria-modal="true"
                aria-label="Powiąż fakturę KSeF"
                @click.stop
                wire:loading.class="opacity-75"
            >
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true">
                            <i class="bi bi-file-earmark-text"></i>
                        </span>
                        <div>
                            <h6 class="mb-0">Faktura KSeF</h6>
                            <div class="cr-cat-picker-head__hint">Powiązanie kosztu z dokumentem KSeF, zanim powstanie przelew.</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn-close btn-close-white flex-shrink-0 mt-1"
                        aria-label="Zamknij"
                        wire:click="closeKsefPicker"
                    ></button>
                </div>

                <div class="cr-cat-picker-body">
                    <div class="bank-cost-pick">
                        <div class="bank-cost-pick__range">
                            <label>
                                <span>Od</span>
                                <input type="text" inputmode="decimal" class="form-control form-control-sm" wire:model.live.debounce.300ms="ksefAmountMin" placeholder="0,00" aria-label="Kwota od">
                            </label>
                            <label>
                                <span>Do</span>
                                <input type="text" inputmode="decimal" class="form-control form-control-sm" wire:model.live.debounce.300ms="ksefAmountMax" placeholder="0,00" aria-label="Kwota do">
                            </label>
                            <button
                                type="button"
                                class="bank-yn__opt {{ $ksefOnlyFree ? 'is-on' : '' }}"
                                wire:click="$toggle('ksefOnlyFree')"
                                data-tip="Tylko faktury bez pełnego pokrycia"
                            >Wolne</button>
                        </div>
                        <input
                            type="search"
                            class="form-control form-control-sm"
                            wire:model.live.debounce.300ms="ksefPickerSearch"
                            placeholder="Kontrahent, numer FV, NIP…"
                            aria-label="Szukaj faktury KSeF"
                            autocomplete="off"
                        >
                    </div>

                    <div class="cr-concern-list bank-cost-list">
                        @forelse($ksefPickerOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf bank-cost-row"
                                wire:click="pickKsefLink({{ $option['id'] }})"
                                wire:loading.attr="disabled"
                            >
                                <span class="bank-cost-row__main">
                                    <span class="bank-cost-row__name">{{ $option['label'] }}</span>
                                    <span class="bank-cost-row__amt font-mono">{{ $option['amount'] }}</span>
                                </span>
                                <span class="bank-cost-row__meta">
                                    <span class="bank-cost-row__src">{{ $option['source'] }}</span>
                                    @if($option['meta'] !== '')
                                        <span>{{ $option['meta'] }}</span>
                                    @endif
                                </span>
                            </button>
                        @empty
                            <p class="small text-muted mb-0">Brak faktur KSeF. Zawęź szukanie albo wyłącz „Wolne”.</p>
                        @endforelse
                    </div>

                    @error('link')
                        <div class="alert alert-warning py-2 px-3 small mb-3">{{ $message }}</div>
                    @enderror

                    <div class="d-flex justify-content-end gap-2 mt-3 pt-2 border-top border-secondary border-opacity-25">
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="closeKsefPicker">
                            Anuluj
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <style>
            .bank-yn__opt {
                appearance: none; border: 1px solid rgba(255,255,255,0.1);
                background: rgba(255,255,255,0.03); color: var(--text-muted);
                border-radius: 999px; padding: 0.12rem 0.5rem;
                font-size: 0.72rem; font-weight: 650; cursor: pointer; line-height: 1.3;
            }
            .bank-yn__opt:hover { color: var(--text-main); border-color: rgba(255,255,255,0.2); }
            .bank-yn__opt.is-on {
                color: #e9d5ff; border-color: rgba(168, 85, 247, 0.45);
                background: rgba(168, 85, 247, 0.16);
            }
            .bank-cost-pick { display: flex; flex-direction: column; gap: 0.45rem; margin-bottom: 0.65rem; }
            .bank-cost-pick__range { display: flex; align-items: flex-end; gap: 0.4rem; }
            .bank-cost-pick__range label { display: flex; flex-direction: column; gap: 0.15rem; flex: 1; min-width: 0; }
            .bank-cost-pick__range label span {
                font-size: 0.62rem; font-weight: 650; letter-spacing: 0.04em;
                text-transform: uppercase; color: var(--text-muted);
            }
            .bank-cost-list { max-height: 16rem; overflow: auto; }
            .bank-cost-row { width: 100%; text-align: left; }
            .bank-cost-row__main { display: flex; align-items: baseline; justify-content: space-between; gap: 0.6rem; }
            .bank-cost-row__name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .bank-cost-row__amt { flex-shrink: 0; font-size: 0.78rem; }
            .bank-cost-row__meta {
                display: flex; gap: 0.45rem; margin-top: 0.1rem;
                font-size: 0.68rem; color: var(--text-muted);
            }
            .bank-cost-row__src { color: #c4b5fd; font-weight: 650; letter-spacing: 0.02em; }
        </style>
    @endteleport
@endif
