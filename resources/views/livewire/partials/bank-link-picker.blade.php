@teleport('body')
    <div
        class="cr-cat-picker-backdrop"
        data-bank-picker="link"
        data-bank-owner="{{ $bankPickerOwner ?? '' }}"
        hidden
        wire:ignore
        wire:key="bank-link-picker-static"
    >
        <div
            class="cr-cat-picker-panel cr-concern-panel"
            role="dialog"
            aria-modal="true"
            aria-label="Powiąż koszt albo fakturę"
            @click.stop
        >
            <div class="cr-cat-picker-head">
                <div class="cr-cat-picker-head__title">
                    <span class="cr-cat-picker-head__icon" aria-hidden="true">
                        <i class="bi bi-journal-text"></i>
                    </span>
                    <div>
                        <h6 class="mb-0" data-bank-picker-title>Koszt z rejestru</h6>
                        <div class="cr-cat-picker-head__hint" data-bank-picker-hint>Prawdziwy link do pozycji rejestru kosztów (nie „Dotyczy”)</div>
                    </div>
                </div>
                <button
                    type="button"
                    class="btn-close btn-close-white flex-shrink-0 mt-1"
                    aria-label="Zamknij"
                    data-bank-picker-close
                ></button>
            </div>

            <div class="cr-cat-picker-body">
                <div class="bank-cost-pick">
                    <div class="bank-cost-pick__range">
                        <label>
                            <span>Od</span>
                            <input type="text" inputmode="decimal" class="form-control form-control-sm" data-link-min placeholder="0,00" aria-label="Kwota od">
                        </label>
                        <label>
                            <span>Do</span>
                            <input type="text" inputmode="decimal" class="form-control form-control-sm" data-link-max placeholder="0,00" aria-label="Kwota do">
                        </label>
                        <button
                            type="button"
                            class="bank-yn__opt is-on"
                            data-link-free
                            data-tip="Tylko pozycje bez pełnego pokrycia przelewem"
                        >Wolne</button>
                    </div>
                    <div class="bank-cost-pick__sources" role="group" aria-label="Źródło kosztu" data-link-sources>
                        <button type="button" class="bank-yn__opt is-on" data-link-source="">Źródła</button>
                        @foreach(\App\Models\CostEntry::sourceTypeOptions() as $code => $label)
                            <button type="button" class="bank-yn__opt" data-link-source="{{ $code }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <input
                        type="search"
                        class="form-control form-control-sm"
                        data-link-search
                        placeholder="Nazwa kosztu…"
                        aria-label="Szukaj kosztu albo faktury"
                        autocomplete="off"
                    >
                </div>

                <div class="cr-concern-list bank-cost-list" data-link-list>
                    @if(($linkPickerFor ?? null) !== null)
                        @forelse($linkPickerOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf bank-cost-row"
                                data-link-id="{{ $option['id'] }}"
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
                                @if(($linkPickerKind ?? '') === 'ksef')
                                    Brak faktur KSeF. Zawęź szukanie albo wyłącz „Wolne”.
                                @else
                                    Brak wolnych kosztów w tym zakresie. Poszerz „od–do” albo wyłącz „Wolne”.
                                @endif
                            </p>
                        @endforelse
                    @endif
                </div>

                @error('link')
                    <div class="alert alert-warning py-2 px-3 small mb-3">{{ $message }}</div>
                @enderror

                <div class="d-flex justify-content-end gap-2 mt-3 pt-2 border-top border-secondary border-opacity-25">
                    <a
                        href="{{ route('cost-matching.index') }}"
                        class="btn btn-sm btn-outline-secondary"
                        data-link-hub
                        hidden
                    >
                        Tablica matchingu
                    </a>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bank-picker-close>
                        Anuluj
                    </button>
                </div>
            </div>
        </div>
    </div>
@endteleport
