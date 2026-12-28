/**
 * Popupy listy wyciągów otwierają się lokalnie.
 * Pełny render Livewire tej zakładki waży megabajty, więc klik nie czeka na morph.
 */
export function registerBankPickers() {
    if (typeof window === 'undefined' || window.__bankPickersBound) return;
    window.__bankPickersBound = true;

    const state = {
        componentId: null,
        kind: null,
        pickerFor: null,
        linkKind: null,
        concernType: 'project',
        concernKeys: [],
    };

    const picker = (kind) => {
        const owner = state.componentId;
        if (owner) {
            const owned = document.querySelector(`[data-bank-picker="${kind}"][data-bank-owner="${owner}"]`);
            if (owned) return owned;
        }
        return document.querySelector(`[data-bank-picker="${kind}"]`);
    };

    const component = () => state.componentId ? window.Livewire?.find(state.componentId) : null;

    function hideAll() {
        document.querySelectorAll('[data-bank-picker]').forEach((node) => {
            node.hidden = true;
        });
        state.kind = null;
    }

    function show(kind) {
        hideAll();
        const node = picker(kind);
        if (!node) return null;
        node.hidden = false;
        state.kind = kind;
        const search = node.querySelector('input[type="search"]');
        if (search) {
            search.value = '';
            search.dispatchEvent(new Event('input', { bubbles: true }));
            queueMicrotask(() => search.focus({ preventScroll: true }));
        }
        return node;
    }

    function componentIdFrom(el) {
        return el.closest('[wire\\:id]')?.getAttribute('wire:id') || null;
    }

    function markSelected(root, predicate) {
        root.querySelectorAll('.cr-cat-picker-leaf').forEach((leaf) => {
            leaf.classList.toggle('cr-cat-picker-leaf--on', predicate(leaf));
        });
    }

    function openCategory(trigger) {
        const node = show('category');
        if (!node) return;
        const bulk = String(trigger.dataset.pickerFor || '').startsWith('all:');
        const title = node.querySelector('[data-bank-picker-title]');
        const hint = node.querySelector('[data-bank-picker-hint]');
        if (title) title.textContent = bulk ? 'Wspólna kategoria' : 'Kategoria kosztu';
        if (hint) {
            hint.textContent = bulk
                ? 'Ustaw tę samą kategorię P&L na wszystkich podpozycjach'
                : 'Klasyfikacja przelewu bankowego';
        }
        const selected = trigger.dataset.selectedCategory || '';
        markSelected(node, (leaf) => leaf.dataset.catLeaf === selected);
    }

    function openMpk(trigger) {
        const node = show('mpk');
        if (!node) return;
        const type = trigger.dataset.mpkType || '';
        const id = trigger.dataset.mpkId || '';
        markSelected(node, (leaf) => {
            if (leaf.dataset.mpkType === 'company') return type === 'company' || type === '';
            return leaf.dataset.mpkType === type && String(leaf.dataset.mpkId || '') === String(id);
        });
    }

    function renderConcernOptions(options, selectedKeys) {
        const node = picker('concern');
        const list = node?.querySelector('[data-concern-list]');
        if (!list) return;
        state.concernKeys = selectedKeys || [];
        list.replaceChildren();
        if (!options?.length) {
            const empty = document.createElement('p');
            empty.className = 'small text-muted mb-0';
            empty.textContent = 'Brak wyników.';
            list.append(empty);
            return;
        }
        options.forEach((option) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'cr-cat-picker-leaf';
            button.dataset.concernId = String(option.id);
            button.textContent = option.label;
            const key = `${state.concernType}:${option.id}`;
            if (state.concernKeys.includes(key)) button.classList.add('cr-cat-picker-leaf--on');
            list.append(button);
        });
        const search = node.querySelector('input[type="search"]');
        if (search?.value) filterConcernList(search.value);
    }

    function filterConcernList(term) {
        const needle = String(term || '').trim().toLowerCase();
        picker('concern')?.querySelectorAll('[data-concern-id]').forEach((button) => {
            button.hidden = needle !== '' && !button.textContent.toLowerCase().includes(needle);
        });
    }

    function setConcernTypeButtons(type) {
        picker('concern')?.querySelectorAll('[data-concern-type]').forEach((button) => {
            button.classList.toggle('cr-concern-type--on', button.dataset.concernType === type);
        });
    }

    async function loadConcernOptions(term = '') {
        const wire = component();
        if (!wire) return;
        const list = picker('concern')?.querySelector('[data-concern-list]');
        if (list) list.innerHTML = '<p class="small text-muted mb-0">Szukam…</p>';
        await wire.call('concernPickerCatalog', state.pickerFor || '', state.concernType, term);
    }

    function openConcern(trigger) {
        const node = show('concern');
        if (!node) return;
        state.concernType = trigger.dataset.concernType || 'project';
        setConcernTypeButtons(state.concernType);
        loadConcernOptions('');
    }

    function renderLinkOptions(payload) {
        const node = picker('link');
        if (!node) return;
        const title = node.querySelector('[data-bank-picker-title]');
        const hint = node.querySelector('[data-bank-picker-hint]');
        const ksef = payload.kind === 'ksef';
        if (title) title.textContent = ksef ? 'Faktura KSeF' : 'Koszt z rejestru';
        if (hint) {
            hint.textContent = ksef
                ? 'Powiązanie przelewu z dokumentem KSeF'
                : 'Prawdziwy link do pozycji rejestru kosztów (nie „Dotyczy”)';
        }
        const min = node.querySelector('[data-link-min]');
        const max = node.querySelector('[data-link-max]');
        if (min && payload.min != null) min.value = payload.min;
        if (max && payload.max != null) max.value = payload.max;
        node.querySelector('[data-link-sources]')?.toggleAttribute('hidden', ksef);
        const search = node.querySelector('[data-link-search]');
        if (search) search.placeholder = ksef ? 'Kontrahent, numer FV, NIP…' : 'Nazwa kosztu…';
        const hub = node.querySelector('[data-link-hub]');
        if (hub) {
            if (payload.hub) {
                hub.hidden = false;
                hub.href = payload.hub;
            } else {
                hub.hidden = true;
            }
        }
        const list = node.querySelector('[data-link-list]');
        if (!list) return;
        list.replaceChildren();
        const options = payload.options || [];
        if (!options.length) {
            const empty = document.createElement('p');
            empty.className = 'small text-muted mb-0';
            empty.textContent = ksef
                ? 'Brak faktur KSeF. Zawęź szukanie albo wyłącz „Wolne”.'
                : 'Brak wolnych kosztów w tym zakresie. Poszerz „od–do” albo wyłącz „Wolne”.';
            list.append(empty);
            return;
        }
        options.forEach((option) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'cr-cat-picker-leaf bank-cost-row';
            button.dataset.linkId = String(option.id);
            button.innerHTML = `<span class="bank-cost-row__main"><span class="bank-cost-row__name"></span><span class="bank-cost-row__amt font-mono"></span></span><span class="bank-cost-row__meta"><span class="bank-cost-row__src"></span><span data-link-meta></span></span>`;
            button.querySelector('.bank-cost-row__name').textContent = option.label || '';
            button.querySelector('.bank-cost-row__amt').textContent = option.amount || '';
            button.querySelector('.bank-cost-row__src').textContent = option.source || '';
            const meta = button.querySelector('[data-link-meta]');
            if (option.meta) meta.textContent = option.meta;
            else meta.remove();
            list.append(button);
        });
    }

    async function loadLinkOptions() {
        const wire = component();
        const node = picker('link');
        if (!wire || !node) return;
        const list = node.querySelector('[data-link-list]');
        if (list) list.innerHTML = '<p class="small text-muted mb-0">Szukam…</p>';
        await wire.call(
            'linkPickerCatalog',
            state.pickerFor || '',
            state.linkKind || 'cost',
            node.querySelector('[data-link-min]')?.value || '',
            node.querySelector('[data-link-max]')?.value || '',
            node.querySelector('[data-link-search]')?.value || '',
            node.querySelector('[data-link-source].is-on')?.dataset.linkSource || '',
            node.querySelector('[data-link-free]')?.classList.contains('is-on') ?? true,
        );
    }

    function openLink(trigger) {
        const node = show('link');
        if (!node) return;
        state.linkKind = trigger.dataset.linkKind || 'cost';
        const free = node.querySelector('[data-link-free]');
        free?.classList.add('is-on');
        node.querySelectorAll('[data-link-source]').forEach((button) => {
            button.classList.toggle('is-on', (button.dataset.linkSource || '') === '');
        });
        const search = node.querySelector('[data-link-search]');
        if (search) search.value = '';
        loadLinkOptions();
    }

    function openFromTrigger(trigger) {
        state.componentId = componentIdFrom(trigger);
        state.pickerFor = trigger.dataset.pickerFor || null;
        const kind = trigger.dataset.bankOpen;
        if (kind === 'category') openCategory(trigger);
        if (kind === 'mpk') openMpk(trigger);
        if (kind === 'concern') openConcern(trigger);
        if (kind === 'link') openLink(trigger);
        if (kind === 'detail') {
            window.Livewire?.dispatch('bank-open-detail', { id: Number(trigger.dataset.detailId) });
        }
    }

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-bank-open]');
        if (trigger) {
            event.preventDefault();
            openFromTrigger(trigger);
            return;
        }

        const backdrop = event.target.closest('[data-bank-picker]');
        if (backdrop && event.target === backdrop) {
            hideAll();
            return;
        }

        const close = event.target.closest('[data-bank-picker-close]');
        if (close) {
            hideAll();
            return;
        }

        const cat = event.target.closest('[data-bank-picker="category"] [data-cat-leaf]');
        if (cat) {
            const wire = component();
            const leaf = cat.dataset.catLeaf;
            hideAll();
            if (!wire || !leaf) return;
            if (state.pickerFor) wire.call('pickCategory', leaf, state.pickerFor);
            else wire.call('pickCategory', leaf);
            return;
        }

        const mpk = event.target.closest('[data-bank-picker="mpk"] [data-mpk-type]');
        if (mpk) {
            const wire = component();
            const type = mpk.dataset.mpkType;
            const id = mpk.dataset.mpkId ? Number(mpk.dataset.mpkId) : null;
            hideAll();
            if (!wire || !type) return;
            if (state.pickerFor) wire.call('pickMpk', type, id, state.pickerFor);
            else wire.call('pickMpk', type, id);
            return;
        }

        const concernType = event.target.closest('[data-bank-picker="concern"] [data-concern-type]');
        if (concernType) {
            state.concernType = concernType.dataset.concernType;
            setConcernTypeButtons(state.concernType);
            loadConcernOptions(picker('concern')?.querySelector('input[type="search"]')?.value || '');
            return;
        }

        const concern = event.target.closest('[data-bank-picker="concern"] [data-concern-id]');
        if (concern) {
            const wire = component();
            if (!wire) return;
            const id = Number(concern.dataset.concernId);
            if (state.pickerFor) wire.call('pickConcernable', id, state.pickerFor, state.concernType);
            else wire.call('pickConcernable', id, null, state.concernType);
            concern.classList.toggle('cr-cat-picker-leaf--on');
            return;
        }

        const clearConcern = event.target.closest('[data-bank-picker="concern"] [data-concern-clear]');
        if (clearConcern) {
            const wire = component();
            hideAll();
            if (!wire) return;
            if (state.pickerFor) wire.call('clearConcernable', state.pickerFor);
            else wire.call('clearConcernable');
            return;
        }

        const restoreMpk = event.target.closest('[data-bank-picker="mpk"] [data-mpk-clear]');
        if (restoreMpk) {
            const wire = component();
            hideAll();
            if (!wire) return;
            if (state.pickerFor) wire.call('clearMpk', state.pickerFor);
            else wire.call('clearMpk');
            return;
        }

        const linkSource = event.target.closest('[data-bank-picker="link"] [data-link-source]');
        if (linkSource) {
            picker('link')?.querySelectorAll('[data-link-source]').forEach((button) => button.classList.remove('is-on'));
            linkSource.classList.add('is-on');
            loadLinkOptions();
            return;
        }

        const linkFree = event.target.closest('[data-bank-picker="link"] [data-link-free]');
        if (linkFree) {
            linkFree.classList.toggle('is-on');
            loadLinkOptions();
            return;
        }

        const link = event.target.closest('[data-bank-picker="link"] [data-link-id]');
        if (link) {
            const wire = component();
            const id = Number(link.dataset.linkId);
            hideAll();
            if (!wire || !id) return;
            if (state.linkKind === 'ksef') wire.call('pickKsefLink', id);
            else wire.call('pickCostLink', id);
        }
    }, true);

    let linkTimer = null;
    document.addEventListener('input', (event) => {
        const concernSearch = event.target.closest('[data-bank-picker="concern"] input[type="search"]');
        if (concernSearch) {
            filterConcernList(concernSearch.value);
            return;
        }
        if (!event.target.closest('[data-bank-picker="link"]')) return;
        clearTimeout(linkTimer);
        linkTimer = setTimeout(() => loadLinkOptions(), 280);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && state.kind) hideAll();
        if (event.key === 'Enter' && event.target.closest('[data-bank-picker="concern"] input[type="search"]')) {
            event.preventDefault();
            loadConcernOptions(event.target.value);
        }
    });

    function preferredBankLayout() {
        return window.matchMedia('(min-width: 768px)').matches ? 'table' : 'cards';
    }

    function syncBankLayout(attempt = 0) {
        const want = preferredBankLayout();
        document.cookie = `bank_ops_layout=${want};path=/;max-age=31536000;samesite=lax`;
        const host = document.querySelector('.bank-ops-ux')?.closest('[wire\\:id]');
        const id = host?.getAttribute('wire:id');
        const wire = id ? window.Livewire?.find(id) : null;
        if (!wire) {
            if (attempt < 40) window.setTimeout(() => syncBankLayout(attempt + 1), 50);
            return;
        }
        const current = typeof wire.get === 'function' ? wire.get('listLayout') : wire.listLayout;
        if (current && current !== want && current !== 'both') {
            wire.call('setListLayout', want);
        }
    }

    function bindBankPickerEvents() {
        if (!window.Livewire || window.__bankPickerEvents) return;
        window.__bankPickerEvents = true;
        window.Livewire.on('bank-concern-options', (payload) => {
            const data = Array.isArray(payload) ? payload[0] : payload;
            if (data?.type) state.concernType = data.type;
            renderConcernOptions(data?.options || [], data?.selected || []);
        });
        window.Livewire.on('bank-link-options', (payload) => {
            const data = Array.isArray(payload) ? payload[0] : payload;
            renderLinkOptions(data || {});
        });
        syncBankLayout();
        window.matchMedia('(min-width: 768px)').addEventListener('change', () => syncBankLayout());
    }

    document.addEventListener('livewire:init', bindBankPickerEvents);
    document.addEventListener('livewire:initialized', () => syncBankLayout());
    bindBankPickerEvents();
}
