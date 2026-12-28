@teleport('body')
    <div
        class="cr-cat-picker-backdrop"
        data-bank-picker="concern"
        data-bank-owner="{{ $bankPickerOwner ?? '' }}"
        hidden
        wire:ignore
        wire:key="bank-concern-picker-static"
    >
        <div
            class="cr-cat-picker-panel cr-concern-panel"
            role="dialog"
            aria-modal="true"
            aria-label="Wybierz, czego dotyczy przelew"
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
                    data-bank-picker-close
                ></button>
            </div>

            <div class="cr-cat-picker-body">
                <div class="cr-concern-types mb-3">
                    @foreach($concernableTypeOptions as $type => $label)
                        <button
                            type="button"
                            class="cr-concern-type"
                            data-concern-type="{{ $type }}"
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>

                <input
                    type="search"
                    class="form-control form-control-sm mb-1"
                    placeholder="Szukaj… (Enter = w bazie)"
                    aria-label="Szukaj obiektu"
                    autocomplete="off"
                >
                <div class="small text-muted mb-3">Filtrowanie listy lokalnie; Enter szuka w bazie.</div>

                <div class="cr-concern-list" data-concern-list>
                    @if(($concernablePickerFor ?? null) !== null || ($concernablePickerOpen ?? false))
                        @forelse($concernableOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf {{ in_array(($concernablePickerType ?? '').':'.$option['id'], $pickerSelectedConcernKeys ?? [], true) ? 'cr-cat-picker-leaf--on' : '' }}"
                                data-concern-id="{{ $option['id'] }}"
                            >
                                {{ $option['label'] }}
                            </button>
                        @empty
                            <p class="small text-muted mb-0">Brak wyników{{ ($concernableSearch ?? '') !== '' ? ' dla „'.$concernableSearch.'”' : '' }}.</p>
                        @endforelse
                    @endif
                </div>

                <div class="d-flex justify-content-between align-items-center gap-2 mt-3 pt-2 border-top border-secondary border-opacity-25">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-concern-clear>
                        Wyczyść tagi
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bank-picker-close>
                        Gotowe
                    </button>
                </div>
            </div>
        </div>
    </div>
@endteleport
