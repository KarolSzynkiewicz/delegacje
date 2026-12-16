<div>
    <dialog class="bank-preview" wire:ignore.self aria-label="Podgląd powiązania"
            x-data="{ busy: false }"
            @bank-link-preview.window="
                busy = true;
                $el.showModal();
                await $wire.open($event.detail.id, $event.detail.axis);
                if (!$wire.src) busy = false;
            "
            @keydown.escape.stop @click.self="$el.close()">
        <section>
            <div class="bank-preview__bar">
                <strong>{{ $title }}</strong>
                <div class="bank-preview__actions">
                    @if($href)
                        <a href="{{ $href }}" target="_blank" rel="noopener" class="bank-preview__full"
                           data-tip="Otwórz pełną stronę">
                            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                            <span>Pełny widok</span>
                        </a>
                    @endif
                    <button type="button" aria-label="Zamknij podgląd" autofocus @click="$el.closest('dialog').close()">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
            <div class="bank-preview__body">
                @error('preview')
                    <p class="bank-preview__error" role="alert">{{ $message }}</p>
                @enderror
                @if($src)
                    <div class="bank-preview__loading" x-show="busy" x-cloak role="status">Wczytywanie…</div>
                    <iframe
                        wire:key="bank-preview-frame-{{ md5($src) }}"
                        class="bank-preview__frame"
                        title="{{ $title }}"
                        src="{{ $src }}"
                        @load="busy = false"
                    ></iframe>
                @elseif(! $errors->has('preview'))
                    <p class="bank-preview__hint">Wybierz koszt albo fakturę KSeF.</p>
                @endif
            </div>
        </section>
    </dialog>
    <style>
        body:has(.bank-preview[open]) { overflow: hidden; }
        .bank-preview {
            width: min(52rem, calc(100vw - 1.25rem));
            height: min(88dvh, 54rem);
            max-height: 88dvh;
            padding: 0; margin: auto;
            color: #f1f5f9; background: #0d1322;
            border: 1px solid rgba(255,255,255,.1);
            border-radius: 18px;
            box-shadow: 0 20px 68px #0007;
            overflow: hidden;
        }
        .bank-preview::backdrop { background: rgba(2, 6, 16, .72); }
        .bank-preview > section {
            display: flex; flex-direction: column; height: 100%; min-height: 0;
        }
        .bank-preview__bar {
            display: flex; align-items: center; justify-content: space-between; gap: .65rem;
            flex: none; padding: .65rem .8rem .65rem 1rem;
            background: #151c30; border-bottom: 1px solid rgba(255,255,255,.1);
        }
        .bank-preview__bar strong {
            min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
            font-size: .92rem;
        }
        .bank-preview__actions { display: flex; align-items: center; gap: .4rem; flex-shrink: 0; }
        .bank-preview__full {
            display: inline-flex; align-items: center; gap: .3rem;
            padding: .35rem .55rem; border-radius: 8px;
            color: #bfdbfe; text-decoration: none; font-size: .76rem; font-weight: 650;
            border: 1px solid rgba(255,255,255,.1);
        }
        .bank-preview__full:hover { color: #fff; border-color: rgba(96,165,250,.45); }
        .bank-preview__bar button {
            display: grid; place-items: center; width: 2rem; height: 2rem;
            color: #f1f5f9; background: rgba(255,255,255,.1); border: 0; border-radius: 9px;
        }
        .bank-preview__bar button:hover { background: var(--primary); }
        .bank-preview__body { position: relative; flex: 1; min-height: 0; background: #0d1322; }
        .bank-preview__frame {
            display: block; width: 100%; height: 100%; border: 0; background: #0d1322;
        }
        .bank-preview__loading, .bank-preview__error, .bank-preview__hint {
            position: absolute; inset: 0; display: grid; place-items: center;
            margin: 0; padding: 1.25rem; text-align: center; color: #cbd5e1;
            background: #0d1322;
        }
        .bank-preview__error { color: #fca5a5; }
        @media (max-width: 639.98px) {
            .bank-preview { width: calc(100vw - .75rem); height: min(92dvh, 100%); border-radius: 14px; }
            .bank-preview__full span { display: none; }
        }
        @media (prefers-reduced-motion: no-preference) {
            .bank-preview[open], .bank-detail-modal__card { animation: bank-open .18s ease-out; }
            @keyframes bank-open { from { opacity: 0; transform: translateY(7px); } }
        }
    </style>
</div>
