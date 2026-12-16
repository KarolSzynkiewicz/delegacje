{{-- Dopiero odpowiedź Livewire uruchamia potwierdzenie. Jedno miejsce także dla całej paczki. --}}
<div class="bank-edi-status" role="status" aria-live="polite" aria-atomic="true"
     x-data="{ message: '', category: '', accepted: false, timer: null, destroy() { clearTimeout(this.timer) } }"
     @bank-proposals-reviewed.window="
        clearTimeout(timer);
        accepted = $event.detail.accepted;
        message = !accepted ? 'Odrzucono propozycję' : ($event.detail.count === 1
            ? 'Zatwierdzono propozycję' : 'Zatwierdzone propozycje: ' + $event.detail.count);
        const labels = Object.values($event.detail.categories ?? {});
        category = labels.length === 1 ? 'Kategoria: ' + labels[0]
            : (labels.length ? 'Uzupełnione kategorie: ' + labels.length : '');
        timer = setTimeout(() => message = '', category ? 3000 : 2200);
     ">
    <div class="bank-edi-receipt" x-cloak x-show="message" :class="{ 'is-accepted': accepted }"
         x-transition:leave="edi-leave" x-transition:leave-end="edi-leave-end">
        <x-ask-chrono-bot variant="visor" :size="36" />
        <span>
            <span x-text="message"></span>
            <span class="bank-edi-receipt__category" x-show="category" x-text="category"></span>
        </span>
        <i class="bi" :class="accepted ? 'bi-check-circle-fill' : 'bi-x-circle'" aria-hidden="true"></i>
    </div>
</div>

@script
<script>
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const visible = selector => [...$wire.$el.querySelectorAll(selector)].find(el => el.offsetWidth);

    // Livewire przekazuje efekty odpowiedzi tuż przed podmianą DOM. Mierzymy dopiero
    // wtedy, żeby przewijanie podczas zapisu nie rozjechało początku i końca ruchu.
    $wire.$hook('effect', ({ effects }) => {
        if (!effects.html || reducedMotion.matches) return;
        for (const { name, params } of effects.dispatches ?? []) {
            if (name !== 'bank-proposals-reviewed' || !params.accepted || params.linkIds?.length !== 1) continue;
            const [id] = params.linkIds;
            const card = visible(`[data-ksef-link="${id}"]`);
            if (!card) continue;
            const from = card.getBoundingClientRect();
            if (from.bottom <= 0 || from.top >= innerHeight) continue;

            const copy = card.cloneNode(true);
            copy.inert = true;
            copy.setAttribute('x-ignore', '');
            copy.removeAttribute('wire:key');
            copy.removeAttribute('data-ksef-link');
            copy.classList.remove('is-landed');
            copy.classList.add('ksef-collapse');

            requestAnimationFrame(() => {
                const icon = visible(`.bank-doc-ico[data-edi-confirmed~="${id}"]`);
                if (!icon || reducedMotion.matches) return;
                const to = icon.getBoundingClientRect();
                if (to.bottom <= 0 || to.top >= innerHeight) return;

                // Lokalnie w ramce: kopia dziedziczy styl karty i przewija się razem z nią.
                const dx = to.left - from.left;
                const dy = to.top - from.top;
                Object.assign(copy.style, {
                    left: -dx + 'px', top: -dy + 'px',
                    width: from.width + 'px', height: from.height + 'px',
                });
                icon.parentElement.append(copy);
                const fold = copy.animate([
                    { transform: 'none', opacity: 1 },
                    { opacity: 1, offset: .72 },
                    { transform: `translate(${dx}px, ${dy}px) scale(${to.width / from.width}, ${to.height / from.height})`, opacity: 0 },
                ], { duration: 480, easing: 'cubic-bezier(.45,0,.25,1)', fill: 'forwards' });
                fold.onfinish = fold.oncancel = () => copy.remove();
                icon.classList.add('ksef-received');
                const receive = icon.getAnimations().find(a => a.animationName === 'ksef-receive');
                if (receive) receive.onfinish = receive.oncancel = () => icon.classList.remove('ksef-received');
                else icon.classList.remove('ksef-received');
            });
        }
    });

    $wire.on('bank-proposals-reviewed', ({ accepted, linkIds, categories }) => {
        if (!accepted || !linkIds?.length || reducedMotion.matches) return;
        const ids = new Set(linkIds.map(String));

        // Po podmianie DOM przez Livewire mierzymy tylko widoczne, właśnie zatwierdzone pozycje.
        requestAnimationFrame(() => {
            const effects = [];
            for (const source of $wire.$el.querySelectorAll('.bank-ctx-card[data-edi-confirmed]')) {
                const id = source.dataset.ediConfirmed.split(' ').find(key => ids.has(key));
                if (!id) continue;
                const from = source.getBoundingClientRect();
                if (!from.width || from.bottom < 0 || from.top > innerHeight) continue;

                const row = source.closest('.bank-ops-row, .bank-card-child, .cr-card');
                const field = categories?.[id] ? row?.querySelector('[data-edi-category]') : null;
                effects.push({ id, source, from, field, to: field?.getBoundingClientRect() });
            }

            for (const { id, source, from, field, to } of effects) {
                source.classList.add('edi-confirmed');
                if (to?.width) {
                    // Na telefonie cel jest pod kosztem, na komputerze po prawej.
                    const below = to.top >= from.bottom;
                    const x = below ? from.width / 2 : from.width;
                    const y = below ? from.height : from.height / 2;
                    source.style.setProperty('--edi-x', x + 'px');
                    source.style.setProperty('--edi-y', y + 'px');
                    source.style.setProperty('--edi-dx', (to.left - from.left - x + (below ? to.width / 2 : 0)) + 'px');
                    source.style.setProperty('--edi-dy', (to.top - from.top - y + (below ? 0 : to.height / 2)) + 'px');
                    source.classList.add('edi-transfer');
                    field.style.setProperty('--edi-letters', Math.min(24, categories[id].length));
                    field.classList.add('edi-filled');
                }
                setTimeout(() => {
                    source.classList.remove('edi-confirmed', 'edi-transfer');
                    field?.classList.remove('edi-filled');
                    for (const key of ['x', 'y', 'dx', 'dy']) source.style.removeProperty('--edi-' + key);
                    field?.style.removeProperty('--edi-letters');
                }, 1400);
            }
        });
    });
</script>
@endscript

<style>
    .bank-edi-status {
        position: fixed; inset: auto 0 max(1.5rem, env(safe-area-inset-bottom));
        z-index: 1060; display: flex; justify-content: center; pointer-events: none;
    }
    .bank-edi-receipt {
        --result: var(--text-muted);
        display: flex; align-items: center; gap: .65rem; max-width: calc(100vw - 1.5rem);
        padding: .4rem 1rem .4rem .65rem; border-radius: 16px;
        color: var(--text-main); font-size: .9rem; font-weight: 650;
        background: var(--bg-body); border: 1px solid var(--result);
        box-shadow: 0 12px 32px var(--bg-body);
    }
    .bank-edi-receipt.is-accepted { --result: var(--success); }
    .bank-edi-receipt__category {
        display: block; margin-top: .12rem; color: var(--edi-ink); font-size: .8rem;
    }
    .bank-edi-receipt i { color: var(--result); font-size: 1.25rem; }
    .bank-edi-check { width: 1.05rem; height: 1.05rem; }
    .bank-ksef-saving { display: none; padding-bottom: .4em; }
    .bank-proposal[data-ksef-link] .bank-proposal__action--accept:disabled { opacity: 1; }
    .bank-proposal[data-ksef-link] :disabled .bank-ksef-saving { display: block; }
    .bank-proposal[data-ksef-link] :disabled .bank-edi-check { display: none; }
    .bank-doc-ico-wrap > .bank-proposal.ksef-collapse {
        position: absolute; z-index: 3; margin: 0; overflow: hidden; pointer-events: none;
        transform-origin: top left; box-sizing: border-box; background-color: var(--bg-body);
    }
    .bank-ops-ux :is(.bank-proposal, .bank-proposal-bulk, .bank-edi-receipt) .ac-bot * {
        animation: none; transition: none;
    }
    :is(.bank-proposal:has(.bank-proposal__action--accept:is(:hover, :focus-visible)),
        .bank-proposal-bulk:is(:hover, :focus-visible), .bank-edi-receipt.is-accepted) {
        & .ac-bot__eyes { opacity: 0; }
        & .ac-bot__eyes-happy, & .ac-bot__aura { opacity: 1; }
    }

    @media (prefers-reduced-motion: no-preference) {
        .edi-confirmed, .edi-filled {
            animation: edi-seal .72s ease-out;
        }
        .bank-ctx-card.edi-confirmed { position: relative; }
        .bank-ctx-card.edi-confirmed::before {
            content: '✓'; position: absolute; top: -.45rem; right: 2.1rem;
            width: 1.35rem; height: 1.35rem; display: grid; place-items: center;
            border-radius: 50%; background: var(--success); color: var(--bg-body);
            font-size: .88rem; font-weight: 800; box-shadow: 0 0 0 3px var(--bg-body);
            animation: edi-stamp 1.15s ease-out both; pointer-events: none;
        }
        .bank-zone__body:has(.edi-transfer) { z-index: 3; }
        .edi-transfer::after {
            content: ''; position: absolute; left: var(--edi-x); top: var(--edi-y);
            width: 8px; height: 8px; margin: -5px; border-radius: 50%; pointer-events: none;
            background: var(--text-main); box-shadow: 0 0 5px 2px var(--success), 0 0 14px 4px var(--edi-edge);
            animation: edi-transfer .38s .12s ease-in-out both;
        }
        .edi-filled { animation-delay: .44s; }
        .edi-filled > :first-child, .bank-edi-receipt__category {
            animation: edi-arrive .24s .42s backwards;
        }
        .edi-filled > :last-child {
            background: linear-gradient(var(--edi-ink), var(--edi-ink)) no-repeat 0 50% / 2px 92%;
            animation: edi-type .48s .58s steps(var(--edi-letters), end) both;
        }
        /* Ten sam, spokojny ruch dla kosztu i faktury: bez skanu przy scrollu. */
        .bank-proposal, .bank-proposal-bulk { transition: border-color .18s, box-shadow .18s; }
        .bank-edi-light { position: absolute; inset: -1px; border-radius: inherit; pointer-events: none; }
        .bank-edi-face, .bank-proposal-bulk .ac-bot { transition: transform .22s ease; }
        .bank-proposal:is(:hover, :focus-within):not([inert]) .bank-edi-face,
        .bank-proposal-bulk:is(:hover, :focus-visible) .ac-bot { transform: translateY(-2px) rotate(-8deg); }
        .bank-proposal__action { transition: transform .16s, color .16s, background-color .16s; }
        .bank-proposal__action:is(:hover, :focus-visible) { transform: translateY(-2px); }
        .bank-proposal__action:active { transform: translateY(0); }
        .bank-proposal__action--accept:is(:hover, :focus-visible) path {
            stroke-dasharray: 1; animation: edi-draw .36s ease-out;
        }
        .bank-proposal:has(.bank-proposal__action--reject:is(:hover, :focus-visible)) .bank-edi-face,
        .bank-edi-receipt:not(.is-accepted) .ac-bot { animation: edi-no .45s ease-out; }
        .bank-proposal:has(.bank-proposal__action--accept:is(:hover, :focus-visible)) .bank-edi-face,
        .bank-edi-receipt.is-accepted .ac-bot { animation: edi-yes .5s ease-out; }
        .bank-edi-receipt { animation: edi-arrive .28s ease-out; }
        .bank-edi-receipt.edi-leave { transition: opacity .18s, transform .18s; }
        .bank-edi-receipt.edi-leave-end { opacity: 0; transform: translateY(6px); }
        .bank-proposal.ksef-collapse { animation: ksef-fold .32s ease-out forwards; }
        .bank-proposal.ksef-collapse > * { animation: ksef-fade .18s .06s ease-in both; }
        .bank-doc-ico.ksef-received { animation: ksef-receive .74s ease-out; }
        .bank-doc-ico.ksef-received i { position: relative; }
        .bank-doc-ico.ksef-received i::after {
            content: '✓'; position: absolute; inset: -.08rem; display: grid; place-items: center;
            background: var(--success); color: var(--bg-body); border-radius: 50%;
            font: 800 .7rem/1 sans-serif; animation: ksef-check .74s ease-out both;
        }
        .bank-edi-receipt.is-accepted i { position: relative; }
        .bank-edi-receipt.is-accepted i::after {
            content: ''; position: absolute; inset: 0; margin: auto;
            width: 1.2rem; height: 1.2rem; border-radius: 50%;
            border: 2px dotted var(--success); animation: edi-sparks .58s .12s ease-out both;
        }
    }
    @keyframes edi-seal {
        0%, 50% {
            border-color: var(--success);
            background-color: color-mix(in srgb, var(--success) 20%, transparent);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--success) 15%, transparent);
        }
    }
    @keyframes edi-stamp {
        0% { opacity: 0; transform: translateY(-6px) rotate(-25deg); }
        18%, 78% { opacity: 1; transform: none; }
        100% { opacity: 0; transform: translateY(-4px); }
    }
    @keyframes edi-transfer {
        from { opacity: 0; transform: translate(0, 0); }
        18%, 82% { opacity: 1; }
        to { opacity: 0; transform: translate(var(--edi-dx), var(--edi-dy)); }
    }
    @keyframes edi-type {
        from { clip-path: inset(0 calc(100% - 2px) 0 0); background-position-x: 0; }
        to { clip-path: inset(0); background-position-x: calc(100% + 2px); }
    }
    @keyframes ksef-fade { to { opacity: 0; } }
    @keyframes ksef-fold {
        to { border-color: var(--accent); background-color: var(--accent); border-radius: 22px; }
    }
    @keyframes ksef-receive {
        0%, 36% { opacity: 0; }
        52%, 72% {
            opacity: 1; border-color: var(--success);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--success) 15%, transparent);
        }
    }
    @keyframes ksef-check {
        0%, 44%, 100% { opacity: 0; }
        55%, 88% { opacity: 1; }
    }
    @keyframes edi-draw { from { stroke-dashoffset: 1; } to { stroke-dashoffset: 0; } }
    @keyframes edi-no {
        20%, 60% { transform: translateX(-3px) rotate(-9deg); }
        40%, 80% { transform: translateX(3px) rotate(7deg); }
    }
    @keyframes edi-yes {
        25%, 70% { transform: translateY(2px) rotate(6deg); }
        50% { transform: translateY(-3px) rotate(-4deg); }
    }
    @keyframes edi-arrive { from { opacity: 0; transform: translateY(10px); } }
    @keyframes edi-sparks {
        from { opacity: 1; transform: scale(.85); }
        to { opacity: 0; transform: scale(2.2) rotate(25deg); }
    }
</style>
