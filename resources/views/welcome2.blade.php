<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Komponenty UI - Przegląd">
        </x-ui.page-header>
    </x-slot>

    <div class="container-fluid">

        <div class="mb-5 pb-4 border-bottom border-secondary border-opacity-25" id="banki">
            <h3 class="mb-1">Znaki banków</h3>
            <p class="text-muted small mb-4">
                Te same ikony co w kolumnie Źródło na liście operacji. Duży podgląd i rozmiar wiersza.
            </p>
            <div class="row g-3">
                @foreach(\App\Models\BankAccount::bankCodeOptions() as $bankCode => $bankLabel)
                    @if($bankCode === 'other')
                        @continue
                    @endif
                    <div class="col-6 col-md-4 col-xl-2">
                        <x-ui.card class="h-100 text-center px-2">
                            <div class="d-flex justify-content-center align-items-end gap-3 mb-2" style="min-height:64px">
                                <x-bank-mark :code="$bankCode" :size="48" />
                                <x-bank-mark :code="$bankCode" />
                            </div>
                            <div class="fw-semibold small">{{ $bankLabel }}</div>
                            <code class="text-muted" style="font-size: .75rem">{{ $bankCode }}</code>
                        </x-ui.card>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════════════
             ⏱ Logo systemu — warianty do wyboru + ekran inicjalizacji
             ══════════════════════════════════════════════════════════════ --}}
        @php
            $clMarks = [
                'dial' => ['Dial (obecny)', 'Pełny pierścień i wskazówki na 4:00. Neutralny, ale najmniej wyróżniający się — taki zegar ma pół rynku.'],
                'aperture' => ['Aperture', 'Pierścień pocięty na cztery segmenty, jak przysłona. Ten sam zegar, ale znak wygląda na „systemowy”, nie na ikonę budzika.'],
                'bot' => ['Bot', 'Chrono wpisany w znak: dolna połowa tarczy jest uśmiechem, minutówka nosem, oczy nad cyferblatem. Spina markę z AskChrono.'],
                'monogram' => ['Monogram C', 'Litera C zbudowana z tarczy, wskazówka godzinowa celuje w wycięcie. Najmocniej skaluje się w dół.'],
                'pulse' => ['Pulse', 'Tarcza przecięta linią pulsu — dosłowne „System czasu rzeczywistego” ze stopki landingu.'],
                'timer' => ['Timer (minutnik)', 'Pokrętło na górze i gradientowy łuk odliczania od 12 do 4:00. Czyta się jako „czas, który leci”, nie jako godzina — najbliżej tego, co system faktycznie robi.'],
            ];
        @endphp

        <div class="mb-5 pb-4 border-bottom border-secondary border-opacity-25" x-data="{ mark: 'dial' }">
            <h3 class="mb-1">
                ⏱ Logo systemu
                <span class="text-muted small fw-normal">(pięć propozycji — wybierz, podmienimy w jednym miejscu)</span>
            </h3>
            <p class="text-muted small mb-4">
                Komponent <code>&lt;x-brand-mark variant="…" /&gt;</code>. Każdy wariant trzyma się palety marki:
                gradient <code>primary→accent</code> na wskazówce minutowej, <code>--warning</code> na godzinowej,
                godzina zawsze 4:00. Najedź na znak w pasku poniżej — wskazówka robi jeden obrót.
            </p>

            <div class="row g-3 mb-4">
                @foreach($clMarks as $markKey => $markMeta)
                    <div class="col-6 col-md-4 col-xl-2">
                        <x-ui.card class="h-100 text-center" :variant="'hover'">
                            <div class="d-flex justify-content-center align-items-center gap-3 mb-3" style="min-height:96px">
                                <x-brand-mark :variant="$markKey" :size="72" />
                            </div>
                            <h6 class="mb-1">{{ $markMeta[0] }}</h6>
                            <p class="text-muted small mb-2">{{ $markMeta[1] }}</p>
                            <code class="small">variant="{{ $markKey }}"</code>
                        </x-ui.card>
                    </div>
                @endforeach
            </div>

            <p class="text-muted small mb-2">
                W realnych rozmiarach — 16 px (favicon), 32 px (landing), 40 px (navbar) — oraz obok wordmarku:
            </p>
            <div class="d-flex flex-column gap-2 mb-4">
                @foreach(array_keys($clMarks) as $markKey)
                    <div class="d-flex align-items-center gap-3 p-2 rounded border border-secondary border-opacity-25">
                        <span class="navbar-brand d-flex align-items-center gap-2 m-0 p-0">
                            <x-brand-mark :variant="$markKey" :size="40" />
                            <span class="navbar-brand-name">Chrono<span class="navbar-brand-name__accent">Logic</span></span>
                        </span>
                        <span class="ms-auto d-flex align-items-center gap-3">
                            <x-brand-mark :variant="$markKey" :size="32" />
                            <x-brand-mark :variant="$markKey" :size="24" />
                            <x-brand-mark :variant="$markKey" :size="16" />
                            <span class="small text-muted font-mono" style="min-width:5.5rem">{{ $markKey }}</span>
                        </span>
                    </div>
                @endforeach
            </div>

            <div class="p-3 rounded border border-secondary border-opacity-25">
                <h6 class="mb-1">Inicjalizacja systemu</h6>
                <p class="text-muted small mb-3">
                    Pełnoekranowa animacja startu. Przy wysyłce formularza logowania
                    (<code>data-boot-screen</code>) ekran wchodzi od razu, żeby nie było białej przerwy na czas POST-a,
                    ale całą sekwencję odgrywa dopiero pulpit — dzięki temu przeładowanie nie ucina jej w połowie.
                    Minutnik odlicza, wskazówka wiruje, kroki zapalają się po kolei na zielono,
                    pasek dobija do 100% i ekran gaśnie sam (~4 s, czystym CSS-em).
                </p>
                <button type="button" class="btn btn-sm btn-primary"
                        x-on:click="window.clShowBootScreen(true); setTimeout(() => window.clHideBootScreen(), 4400)">
                    <i class="bi bi-play-fill"></i> Pokaż pełną inicjalizację
                </button>
                <span class="text-muted small ms-2">Zamknie się sama.</span>
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════════════
             🤖 AskChrono — bot AI
             Podgląd komponentu <x-ask-chrono-bot />. Stany przełączamy
             ręcznie, żeby dopracowywać animację bez palenia tokenów API.
             ══════════════════════════════════════════════════════════════ --}}
        <div
            class="mb-5 pb-4 border-bottom border-secondary border-opacity-25"
            x-data="{
                state: 'idle',
                size: 110,
                timer: null,
                simulate() {
                    clearTimeout(this.timer);
                    this.state = 'thinking';
                    this.timer = setTimeout(() => this.state = 'done', 2200);
                },
            }"
        >
            <h3 class="mb-1">
                🤖 AskChrono — bot AI
                <span class="text-muted small fw-normal">(podgląd, żadne zapytanie do API nie leci)</span>
            </h3>
            <p class="text-muted small mb-3">
                Reużywalny komponent <code>&lt;x-ask-chrono-bot /&gt;</code>. Animacja jest w całości na CSS —
                zero JS, zero nasłuchów na <code>mousemove</code>. Stany przełączasz przyciskami poniżej,
                a w aplikacji sterują nimi propsy <code>state</code> / klasa <code>.ac-bot--thinking</code>.
            </p>

            <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-secondary"
                            :class="state === 'idle' ? 'active' : ''"
                            x-on:click="state = 'idle'">Spoczynek</button>
                    <button type="button" class="btn btn-outline-secondary"
                            :class="state === 'thinking' ? 'active' : ''"
                            x-on:click="state = 'thinking'">Myśli</button>
                    <button type="button" class="btn btn-outline-secondary"
                            :class="state === 'done' ? 'active' : ''"
                            x-on:click="state = 'done'">Gotowe</button>
                </div>

                <button type="button" class="btn btn-sm btn-primary" x-on:click="simulate()">
                    <i class="bi bi-play-fill"></i> Symuluj zapytanie (2,2 s)
                </button>

                <label class="d-flex align-items-center gap-2 small text-muted mb-0">
                    Rozmiar
                    <input type="range" class="form-range" style="width:150px"
                           min="24" max="180" step="2" x-model.number="size">
                    <span class="font-mono" x-text="size + ' px'"></span>
                </label>
            </div>

            @php
                $acCurrent = [];
                foreach (\App\Support\ChronoPersona::all() as $key => $meta) {
                    $acCurrent[$key] = [
                        $meta['name'],
                        $meta['role'],
                        $meta['blurb'],
                        'roster',
                    ];
                }

                $acCandidates = [];
                foreach (\App\Support\ChronoPersona::candidates() as $key => $meta) {
                    $replaces = $meta['replaces'] ?? null;
                    $replacesName = $replaces ? (\App\Support\ChronoPersona::name($replaces)) : null;
                    $acCandidates[$key] = [
                        $meta['name'],
                        $meta['role'],
                        $meta['blurb'],
                        $replacesName ? 'alt → '.$replacesName : 'kandydat',
                    ];
                }
            @endphp

            <p class="text-muted small mb-2 text-uppercase fw-semibold" style="letter-spacing:.06em">Aktualny roster (4)</p>
            <div class="row g-3 mb-4" :style="'--ac-size: ' + size + 'px'">
                @foreach($acCurrent as $acKey => $acMeta)
                    <div class="col-6 col-lg-3">
                        <x-ui.card class="h-100 text-center">
                            <div class="d-flex justify-content-center align-items-end mb-3" style="min-height:200px">
                                <x-ask-chrono-bot
                                    :variant="$acKey"
                                    ::class="state === 'idle' ? '' : 'ac-bot--' + state"
                                />
                            </div>
                            <h6 class="mb-0">{{ $acMeta[0] }}</h6>
                            <div class="small mb-2" style="color:#c4b5fd;font-weight:650;letter-spacing:.04em;text-transform:uppercase;font-size:.68rem">{{ $acMeta[1] }}</div>
                            <p class="text-muted small mb-2">{{ $acMeta[2] }}</p>
                            <code class="small">variant="{{ $acKey }}"</code>
                        </x-ui.card>
                    </div>
                @endforeach
            </div>

            <p class="text-muted small mb-2 text-uppercase fw-semibold" style="letter-spacing:.06em">
                Kandydaci domenowi
                <span class="fw-normal text-lowercase">(wybierzemy 4 — wygląd ma sugerować rolę)</span>
            </p>
            <div class="row g-3" :style="'--ac-size: ' + size + 'px'">
                @foreach($acCandidates as $acKey => $acMeta)
                    <div class="col-6 col-lg-4">
                        <x-ui.card class="h-100 text-center">
                            <div class="d-flex justify-content-center align-items-end mb-3" style="min-height:200px">
                                <x-ask-chrono-bot
                                    :variant="$acKey"
                                    ::class="state === 'idle' ? '' : 'ac-bot--' + state"
                                />
                            </div>
                            <h6 class="mb-0">{{ $acMeta[0] }}</h6>
                            <div class="small mb-1" style="color:#c4b5fd;font-weight:650;letter-spacing:.04em;text-transform:uppercase;font-size:.68rem">{{ $acMeta[1] }}</div>
                            <div class="small text-muted mb-2 font-mono" style="font-size:.65rem">{{ $acMeta[3] }}</div>
                            <p class="text-muted small mb-2">{{ $acMeta[2] }}</p>
                            <code class="small">variant="{{ $acKey }}"</code>
                        </x-ui.card>
                    </div>
                @endforeach
            </div>

            <div class="mt-4">
                <p class="text-muted small mb-2">
                    Czytelność w realnych rozmiarach UI — 24 px (ikona w tabeli), 40 px (przycisk), 64 px (nagłówek okna):
                </p>
                <div class="d-flex flex-wrap align-items-end gap-4">
                    @foreach(array_merge(array_keys($acCurrent), array_keys($acCandidates)) as $acKey)
                        <div class="d-flex align-items-end gap-2 p-2 rounded border border-secondary border-opacity-25">
                            <x-ask-chrono-bot :variant="$acKey" :size="24" ::class="state === 'idle' ? '' : 'ac-bot--' + state" />
                            <x-ask-chrono-bot :variant="$acKey" :size="40" ::class="state === 'idle' ? '' : 'ac-bot--' + state" />
                            <x-ask-chrono-bot :variant="$acKey" :size="64" ::class="state === 'idle' ? '' : 'ac-bot--' + state" />
                            <span class="small text-muted ms-1 align-self-center font-mono">{{ $acKey }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-4">
                <p class="text-muted small mb-2">
                    Trigger na karcie zadania — ikona warsztatu (4 boty), bo klik otwiera wybór persony, nie Chrono wprost:
                </p>
                <div class="d-flex flex-wrap align-items-end gap-3 mb-3">
                    <x-chrono.workshop-icon :size="24" />
                    <x-chrono.workshop-icon :size="36" />
                    <x-chrono.workshop-icon :size="48" />
                    <x-chrono.workshop-icon :size="64" />
                    <span class="small text-muted ms-1 align-self-center font-mono">workshop</span>
                </div>
                <button type="button" class="ac-trigger" x-on:click="simulate()">
                    <x-chrono.workshop-icon :size="40" />
                    <span class="ac-trigger__text">
                        <span class="ac-trigger__name">Chrono Assist</span>
                        <span class="ac-trigger__hint">Rozbij na podzadania</span>
                    </span>
                </button>
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════════════
             Chrono Assist — „Jak mogę Ci pomóc?”
             Koncept UI: menu akcji z podopcjami (mobile-first).
             ══════════════════════════════════════════════════════════════ --}}
        <div
            class="mb-5 pb-4 border-bottom border-secondary border-opacity-25"
            x-data="{
                path: [],
                picked: null,
                busy: false,
                ready: false,
                toast: null,
                _timer: null,
                go(key) {
                    this.path = [...this.path, key];
                    this.picked = null;
                    this.busy = false;
                    this.ready = false;
                    this.toast = null;
                    clearTimeout(this._timer);
                },
                jump(key) {
                    if (this.path[0] === key && this.path.length === 1 && !this.busy && !this.ready) {
                        this.reset();
                        return;
                    }
                    this.path = [key];
                    this.picked = null;
                    this.busy = false;
                    this.ready = false;
                    this.toast = null;
                    clearTimeout(this._timer);
                },
                back() {
                    this.path = this.path.slice(0, -1);
                    this.picked = null;
                    this.busy = false;
                    this.ready = false;
                    this.toast = null;
                    clearTimeout(this._timer);
                },
                reset() {
                    this.path = [];
                    this.picked = null;
                    this.busy = false;
                    this.ready = false;
                    this.toast = null;
                    clearTimeout(this._timer);
                },
                pick(label) {
                    clearTimeout(this._timer);
                    this.picked = label;
                    this.ready = false;
                    this.busy = true;
                    this.toast = null;
                    this._timer = setTimeout(() => {
                        this.busy = false;
                        this.ready = true;
                    }, 1000);
                },
                handleAssistClick(event) {
                    if (this.busy) return;
                    const root = event.target.closest('[data-root]');
                    if (root) {
                        this.jump(root.dataset.root);
                        return;
                    }
                    const go = event.target.closest('[data-go]');
                    if (go) {
                        this.go(go.dataset.go);
                        return;
                    }
                    const leaf = event.target.closest('[data-leaf]');
                    if (leaf) {
                        const label = leaf.querySelector('.ac-assist__option-label, .ac-assist__tile-label')?.textContent?.trim();
                        this.pick(label || leaf.dataset.leaf);
                    }
                },
            }"
        >
            <h3 class="mb-1">
                Chrono Assist
                <span class="text-muted small fw-normal">(koncept UI · stepper · bez API)</span>
            </h3>
            <p class="text-muted small mb-3">
                Komponent <code>&lt;x-chrono.assist /&gt;</code> — zespół person: każda twarz = specjalizacja.
                <strong>Argus</strong> podsumowuje, <strong>Impek</strong> wozi dane (import/export w jednej ścieżce),
                <strong>Chrono</strong> tworzy, <strong>Edi</strong> mutuje. Klik zamienia UI (stepper), bez dropdownów.
            </p>

            @php
                $assistActions = \App\Support\ChronoAssistCatalog::actions();
            @endphp

            <div class="row g-4 align-items-start">
                <div class="col-12 col-md-5 col-lg-4">
                    <div class="small text-muted text-uppercase fw-semibold mb-2" style="letter-spacing:.06em">Mobile · ~390px</div>
                    <div class="mx-auto" style="max-width:390px">
                        <div
                            class="rounded-4 p-2"
                            style="border:1px solid rgba(255,255,255,.12); background:rgba(0,0,0,.25)"
                        >
                            <div class="d-flex justify-content-center mb-2">
                                <span style="width:72px;height:5px;border-radius:999px;background:rgba(255,255,255,.15)"></span>
                            </div>

                            <div @click="handleAssistClick($event)">
                                <x-chrono.assist
                                    class="ac-assist--phone"
                                    title="Jak mogę Ci pomóc?"
                                    status="Wybierz akcję dla bieżącego filtra"
                                    :context-chips="['Status: Aktywne', 'Typ: bez Oddzwonienie']"
                                    :item-count="47"
                                    :actions="$assistActions"
                                >
                                    <x-slot:footer>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" x-on:click="reset()">
                                            Zamknij
                                        </button>
                                    </x-slot:footer>
                                </x-chrono.assist>
                            </div>

                            <template x-if="ready && !busy">
                                <p class="ac-assist__toast mt-2 mb-1">HITL gotowy — zatwierdź w następnym kroku.</p>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-md-7 col-lg-8">
                    <div class="small text-muted text-uppercase fw-semibold mb-2" style="letter-spacing:.06em">Desktop · w modalu</div>
                    <div
                        class="rounded-4 p-3 p-lg-4"
                        style="border:1px solid var(--glass-border); background:rgba(13,18,30,.45); max-width:36rem"
                        @click="handleAssistClick($event)"
                    >
                        <x-chrono.assist
                            title="Jak mogę Ci pomóc?"
                            status="Wybierz akcję dla bieżącego filtra"
                            :context-chips="['Status: Aktywne', 'Typ: bez Oddzwonienie', 'Kategoria: AI / Sprint']"
                            :item-count="47"
                            :actions="$assistActions"
                        >
                            <x-slot:footer>
                                <button type="button" class="btn btn-sm btn-outline-secondary" x-on:click="reset()">
                                    Zamknij
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-primary"
                                    x-bind:disabled="!ready || busy"
                                    x-on:click="toast = picked ? ('Kontynuuj: ' + picked) : null"
                                >
                                    Dalej
                                </button>
                            </x-slot:footer>
                        </x-chrono.assist>

                        <template x-if="toast">
                            <p class="ac-assist__toast mt-3 mb-0" x-text="toast"></p>
                        </template>
                    </div>

                    <ul class="small text-muted mt-3 mb-0 ps-3">
                        <li>Kontekst zostaje na kolejnych krokach: „Filtry [N]” + chip liczby elementów.</li>
                        <li>Mobile: pełna szerokość, dropdown = 1 filtr na linię.</li>
                        <li>Stepper bez „Wstecz” — persony u góry przełączają / wracają do root.</li>
                        <li>Impek: „Import / Export” → Importuj|Eksportuj → format.</li>
                    </ul>
                </div>
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════════════
             Navbar + pasek tytułu (x-ui.page-header)
             Ta sama konwencja co Chrono Assist: telefon ~390px + desktop.
             ══════════════════════════════════════════════════════════════ --}}
        <div class="mb-5 pb-4 border-bottom border-secondary border-opacity-25" id="clChromePreview">
            <h3 class="mb-1">
                Navbar + pasek tytułu
                <span class="text-muted small fw-normal">(mobile · desktop · bez resize okna)</span>
            </h3>
            <p class="text-muted small mb-3">
                Górny pasek to <code>layouts/navigation</code>, pod nim <code>&lt;x-ui.page-header /&gt;</code>.
                Na telefonie drugi hamburger (po prawej) rozwija opcje z przycisków.
                Prop <code>phone</code> wymusza ten układ w ramce —
                media query viewportu tu nie zadziała.
            </p>

            <div class="row g-4 align-items-start">
                <div class="col-12 col-md-5 col-lg-4">
                    <div class="small text-muted text-uppercase fw-semibold mb-2" style="letter-spacing:.06em">Mobile · ~390px</div>
                    <div class="mx-auto" style="max-width:390px">
                        <div
                            class="rounded-4 overflow-hidden"
                            style="border:1px solid rgba(255,255,255,.12); background:rgba(0,0,0,.25)"
                        >
                            <div class="d-flex justify-content-center py-2">
                                <span style="width:72px;height:5px;border-radius:999px;background:rgba(255,255,255,.15)"></span>
                            </div>

                            <nav class="navbar navbar-light cl-nav-preview cl-nav-preview--phone">
                                <div class="container-fluid px-2">
                                    <a class="navbar-brand d-flex align-items-center gap-2 m-0 p-0" href="#" onclick="return false">
                                        <x-application-logo />
                                        <span class="navbar-brand-name">Chrono<span class="navbar-brand-name__accent">Logic</span></span>
                                    </a>
                                    <button class="navbar-toggler" type="button" disabled aria-label="Menu">
                                        <span class="navbar-toggler-icon"></span>
                                    </button>
                                </div>
                            </nav>

                            <header class="app-header app-header--phone">
                                <div class="py-2 px-2">
                                    <x-ui.page-header title="Backlog" :phone="true">
                                        <x-slot:right>
                                            <a href="#" class="btn btn-sm btn-outline-secondary" onclick="return false">
                                                <i class="bi bi-calendar3 me-1"></i>Sprinty
                                            </a>
                                            <a href="#" class="btn btn-sm btn-outline-secondary" onclick="return false">
                                                <i class="bi bi-card-list me-1"></i>Widok kart
                                            </a>
                                        </x-slot:right>
                                    </x-ui.page-header>
                                </div>
                            </header>

                            <div class="px-2 pb-3">
                                <div class="rounded-3 px-3 py-3" style="border:1px dashed rgba(255,255,255,.1); min-height:4.5rem">
                                    <div class="small text-muted">Treść strony — filtry, tabela…</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-md-7 col-lg-8">
                    <div class="small text-muted text-uppercase fw-semibold mb-2" style="letter-spacing:.06em">Desktop · pełna szerokość</div>
                    <div
                        class="rounded-4 overflow-hidden"
                        style="border:1px solid var(--glass-border); background:rgba(13,18,30,.45)"
                    >
                        <nav class="navbar navbar-light cl-nav-preview">
                            <div class="container-fluid px-3">
                                <a class="navbar-brand d-flex align-items-center gap-2 m-0 py-1" href="#" onclick="return false">
                                    <x-application-logo />
                                    <span class="navbar-brand-name">Chrono<span class="navbar-brand-name__accent">Logic</span></span>
                                </a>
                                <div class="d-none d-md-flex align-items-center gap-1 ms-3">
                                    <span class="nav-link py-1 px-2 small">Pulpit</span>
                                    <span class="nav-link py-1 px-2 small active">Zadania</span>
                                    <span class="nav-link py-1 px-2 small">Magazyn</span>
                                </div>
                                <div class="ms-auto d-flex align-items-center gap-2">
                                    <span class="small text-muted">Jan Kowalski</span>
                                </div>
                            </div>
                        </nav>

                        <header class="app-header">
                            <div class="py-3 px-3">
                                <x-ui.page-header title="Backlog">
                                    <x-slot:right>
                                        <a href="#" class="btn btn-sm btn-outline-secondary" onclick="return false">
                                            <i class="bi bi-calendar3 me-1"></i>Sprinty
                                        </a>
                                        <a href="#" class="btn btn-sm btn-outline-secondary" onclick="return false">
                                            <i class="bi bi-card-list me-1"></i>Widok kart
                                        </a>
                                    </x-slot:right>
                                </x-ui.page-header>
                            </div>
                        </header>

                        <div class="px-3 pb-3">
                            <div class="rounded-3 px-3 py-3" style="border:1px dashed rgba(255,255,255,.1); min-height:4.5rem">
                                <div class="small text-muted">Treść strony — ten sam pasek, tytuł nad przyciskami.</div>
                            </div>
                        </div>
                    </div>

                    <ul class="small text-muted mt-3 mb-0 ps-3">
                        <li>Telefon: tytuł z lewej, hamburger opcji z prawej — rozwija te same przyciski.</li>
                        <li>Desktop: tytuł 2.5rem na środku, sloty lewy/prawy pod spodem.</li>
                        <li>Navbar ma własne menu; to drugie jest tylko na akcje strony.</li>
                    </ul>
                </div>
            </div>

            {{-- Vite bywa wyłączony — te same reguły co w app.css, tylko na ramkę. --}}
            <style>
                #clChromePreview .app-header.app-header--phone h2,
                #clChromePreview .app-header.app-header--phone .ui-page-header__heading {
                    font-size: 1.75rem !important;
                    line-height: 1.2 !important;
                    text-align: left !important;
                }
                #clChromePreview .cl-nav-preview--phone { padding-top: 0.3rem; padding-bottom: 0.3rem; }
                #clChromePreview .cl-nav-preview--phone .navbar-brand-name { font-size: 1.125rem; }
            </style>
        </div>

        {{-- ══════════════════════════════════════════════════════════════
             🧪 PROBE — teal2 / xuiv2
             Testowy wariant stylu zainspirowany "chronologic-landing.html":
             tło (siatka + ziarno + poświata kursora), animacje hover
             (magnetyczne przyciski, tilt kart) i czcionki (Space Grotesk +
             JetBrains Mono). W pełni odizolowany od reszty /2 i aplikacji —
             nic poza tą sekcją się nie zmienia. Traktuj jak próbkę do oceny.
             ══════════════════════════════════════════════════════════════ --}}
        <div class="mb-5 pb-4 border-bottom border-secondary border-opacity-25">
            <h3 class="mb-1">🧪 Probe — <code>teal2</code> / <code>xuiv2</code> <span class="text-muted small fw-normal">(izolowana próbka, nie wpływa na resztę appki)</span></h3>
            <p class="text-muted small mb-3">
                Wariant komponentów <code>x-ui.*</code> „podwędzony” z Twojego <code>chronologic-landing.html</code>: tło (siatka + ziarno + poświata kursora podążająca za myszką), czcionki (<code>Space Grotesk</code> + <code>JetBrains Mono</code>), akcent teal/amber/cyan zamiast niebieskiego, magnetyczne przyciski i tilt kart pod kursorem. Wszystko zamknięte w klasie <code>.xuiv2-probe</code> — jeśli się spodoba, przeniesiemy to realnie do <code>x-ui.*</code>.
            </p>

            <div class="xuiv2-probe" id="xuiv2Probe">
                <div class="xuiv2-bg-grid"></div>
                <div class="xuiv2-grain"></div>
                <div class="xuiv2-cursor-glow" id="xuiv2CursorGlow"></div>

                <div class="xuiv2-stage">
                    <span class="xuiv2-eyebrow">Design probe · v2</span>
                    <h2 class="xuiv2-h2">Ten sam system, <span class="xuiv2-accent">inny nastrój.</span></h2>
                    <p class="xuiv2-sub">Teal zamiast niebieskiego, mono zamiast grotesque'u w danych, siatka i ziarno w tle zamiast płaskiej czerni. Poniżej te same komponenty <code>x-ui.*</code> w nowej skórce.</p>

                    {{-- Przyciski (magnetyczne) --}}
                    <div class="xuiv2-row">
                        <button type="button" class="xuiv2-btn xuiv2-btn--primary xuiv2-magnetic">Zobacz jak to działa</button>
                        <button type="button" class="xuiv2-btn xuiv2-btn--ghost xuiv2-magnetic">x-ui.button ghost</button>
                        <button type="button" class="xuiv2-btn xuiv2-btn--ghost xuiv2-magnetic" disabled>Wyłączony</button>
                    </div>

                    {{-- Badge'e --}}
                    <div class="xuiv2-row mt-3">
                        <span class="xuiv2-badge xuiv2-badge--teal">Aktywne</span>
                        <span class="xuiv2-badge xuiv2-badge--amber">Uwaga</span>
                        <span class="xuiv2-badge xuiv2-badge--cyan">Info</span>
                        <span class="xuiv2-badge xuiv2-badge--muted">Zamknięte</span>
                    </div>

                    {{-- Karty (tilt pod kursorem) --}}
                    <div class="xuiv2-grid mt-4">
                        <div class="xuiv2-card xuiv2-tilt">
                            <span class="xuiv2-card-num">01</span>
                            <h3>x-ui.card</h3>
                            <p>Ta sama treść co dziś, ale hairline-grid obwódka i akcent na górnej krawędzi zamiast glassmorphic blura.</p>
                        </div>
                        <div class="xuiv2-card xuiv2-tilt xuiv2-card--featured">
                            <span class="xuiv2-featured-badge">Wyróżniona</span>
                            <span class="xuiv2-card-num">02</span>
                            <h3>x-ui.page-header</h3>
                            <p>Kicker + tytuł w Space Grotesk, dane poniżej w JetBrains Mono — ta sama hierarchia co w landingu.</p>
                        </div>
                        <div class="xuiv2-card xuiv2-tilt">
                            <span class="xuiv2-card-num">03</span>
                            <h3>x-ui.badge / input</h3>
                            <p>Formularze i etykiety zachowują dark theme, ale z cieńszą, bardziej „redakcyjną” obwódką.</p>
                        </div>
                    </div>

                    {{-- Stat band (mono) --}}
                    <div class="xuiv2-stats mt-4">
                        <div class="xuiv2-stat"><div class="xuiv2-stat-num" data-xuiv2-count="24">0</div><div class="xuiv2-stat-label">aktywne zadania</div></div>
                        <div class="xuiv2-stat"><div class="xuiv2-stat-num" data-xuiv2-count="6">0</div><div class="xuiv2-stat-label">moduły systemu</div></div>
                        <div class="xuiv2-stat"><div class="xuiv2-stat-num" data-xuiv2-count="3">0</div><div class="xuiv2-stat-label">sprinty w toku</div></div>
                        <div class="xuiv2-stat"><div class="xuiv2-stat-num" data-xuiv2-count="0">0</div><div class="xuiv2-stat-label">arkuszy potrzebnych</div></div>
                    </div>

                    {{-- Mono data-plate (tabela) --}}
                    <div class="xuiv2-plate mt-4">
                        <div class="xuiv2-plate-row xuiv2-plate-head">
                            <span>Zadanie</span><span>Status</span><span>Termin</span>
                        </div>
                        <div class="xuiv2-plate-row">
                            <span>Rozliczenie delegacji #482</span><span class="xuiv2-mono xuiv2-dot xuiv2-dot--teal">Ukończone</span><span class="xuiv2-mono">18.08.2026</span>
                        </div>
                        <div class="xuiv2-plate-row">
                            <span>Przegląd floty — Q3</span><span class="xuiv2-mono xuiv2-dot xuiv2-dot--amber">W trakcie</span><span class="xuiv2-mono">25.08.2026</span>
                        </div>
                        <div class="xuiv2-plate-row">
                            <span>Onboarding: 3 kandydatów</span><span class="xuiv2-mono xuiv2-dot xuiv2-dot--cyan">Oczekujące</span><span class="xuiv2-mono">02.09.2026</span>
                        </div>
                    </div>
                </div>
            </div>

            <style>
                #xuiv2Probe.xuiv2-probe { --xv2-anim: 1; }
                @media (prefers-reduced-motion: reduce) {
                    #xuiv2Probe.xuiv2-probe { --xv2-anim: 0; }
                }

                @import url('https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300..700&family=JetBrains+Mono:wght@400;500;600;700&display=swap');

                .xuiv2-probe {
                    --xv2-bg: #070a13;
                    --xv2-surface: #0e1421;
                    --xv2-surface-2: #131b2c;
                    --xv2-line: #1e2740;
                    --xv2-teal: #2dd4bf;
                    --xv2-teal-dim: #1a3d38;
                    --xv2-amber: #fbbf24;
                    --xv2-cyan: #22d3ee;
                    --xv2-text: #e8ecf5;
                    --xv2-muted: #7c869e;
                    --xv2-faint: #4a5268;
                    --xv2-display: 'Space Grotesk', sans-serif;
                    --xv2-mono: 'JetBrains Mono', ui-monospace, monospace;

                    position: relative;
                    isolation: isolate;
                    overflow: hidden;
                    border-radius: 16px;
                    border: 1px solid var(--xv2-line);
                    background: var(--xv2-bg);
                    padding: 48px 40px;
                }
                .xuiv2-probe *,
                .xuiv2-probe *::before,
                .xuiv2-probe *::after {
                    box-sizing: border-box;
                    font-family: var(--xv2-display);
                    color: var(--xv2-text);
                }
                .xuiv2-probe code { font-family: var(--xv2-mono); }

                .xuiv2-bg-grid {
                    position: absolute; inset: 0; z-index: 0; pointer-events: none;
                    background-image:
                        linear-gradient(to right, rgba(45,212,191,0.06) 1px, transparent 1px),
                        linear-gradient(to bottom, rgba(45,212,191,0.06) 1px, transparent 1px);
                    background-size: 42px 42px;
                    mask-image: radial-gradient(ellipse 90% 70% at 50% 0%, black 40%, transparent 100%);
                }
                .xuiv2-grain {
                    position: absolute; inset: 0; z-index: 0; pointer-events: none; opacity: .05; mix-blend-mode: overlay;
                    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='120'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='2' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
                }
                .xuiv2-cursor-glow {
                    position: absolute; top: 0; left: 0; width: 380px; height: 380px; border-radius: 50%;
                    background: radial-gradient(circle, rgba(45,212,191,0.16) 0%, transparent 70%);
                    pointer-events: none; z-index: 1; transform: translate(-50%,-50%);
                    mix-blend-mode: screen; opacity: 0; transition: opacity .3s ease;
                }
                .xuiv2-probe:hover .xuiv2-cursor-glow { opacity: 1; }
                @media (pointer: coarse) { .xuiv2-cursor-glow { display: none; } }

                .xuiv2-stage { position: relative; z-index: 2; max-width: 760px; }
                .xuiv2-eyebrow {
                    font-family: var(--xv2-mono); font-size: 11.5px; letter-spacing: .14em; text-transform: uppercase;
                    color: var(--xv2-teal); display: inline-flex; align-items: center; gap: 10px; margin-bottom: 16px;
                }
                .xuiv2-eyebrow::before { content: ''; width: 22px; height: 1px; background: var(--xv2-teal); }
                .xuiv2-h2 { font-size: clamp(26px, 3vw, 36px); font-weight: 600; letter-spacing: -0.01em; line-height: 1.15; margin: 0 0 14px; }
                .xuiv2-accent { color: var(--xv2-teal); font-style: italic; font-weight: 400; }
                .xuiv2-sub { font-size: 15px; line-height: 1.6; color: var(--xv2-muted) !important; max-width: 560px; margin: 0 0 28px; }
                .xuiv2-sub code { color: var(--xv2-cyan) !important; }

                .xuiv2-row { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }

                .xuiv2-btn {
                    font-family: var(--xv2-mono) !important; font-size: 13px; font-weight: 500;
                    padding: 11px 22px; border-radius: 7px; cursor: pointer; border: 1px solid transparent;
                    will-change: transform; transition: box-shadow .2s ease, border-color .2s ease, opacity .2s ease;
                }
                .xuiv2-btn--primary { background: var(--xv2-teal); color: #04110f !important; }
                .xuiv2-btn--primary:hover { box-shadow: 0 8px 24px rgba(45,212,191,0.32); }
                .xuiv2-btn--ghost { background: transparent; border-color: var(--xv2-line); }
                .xuiv2-btn--ghost:hover { border-color: var(--xv2-teal); color: var(--xv2-teal) !important; }
                .xuiv2-btn:disabled { opacity: .35; cursor: not-allowed; }

                .xuiv2-badge {
                    font-family: var(--xv2-mono) !important; font-size: 11px; font-weight: 600; letter-spacing: .02em;
                    padding: 5px 12px; border-radius: 20px; border: 1px solid transparent; display: inline-flex; align-items: center; gap: 6px;
                }
                .xuiv2-badge--teal  { background: rgba(45,212,191,.12); color: var(--xv2-teal) !important; border-color: rgba(45,212,191,.3); }
                .xuiv2-badge--amber { background: rgba(251,191,36,.12); color: var(--xv2-amber) !important; border-color: rgba(251,191,36,.3); }
                .xuiv2-badge--cyan  { background: rgba(34,211,238,.12); color: var(--xv2-cyan) !important; border-color: rgba(34,211,238,.3); }
                .xuiv2-badge--muted { background: rgba(124,134,158,.12); color: var(--xv2-muted) !important; border-color: rgba(124,134,158,.3); }

                .xuiv2-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1px; background: var(--xv2-line); border: 1px solid var(--xv2-line); border-radius: 12px; overflow: hidden; }
                @media (max-width: 900px) { .xuiv2-grid { grid-template-columns: 1fr; } }
                .xuiv2-card {
                    background: var(--xv2-surface); padding: 26px 22px; position: relative; overflow: hidden;
                    transition: background .3s ease, transform .12s ease; transform-style: preserve-3d; will-change: transform;
                }
                .xuiv2-card:hover { background: var(--xv2-surface-2); }
                .xuiv2-card::before {
                    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 2px; background: var(--xv2-teal);
                    transform: scaleX(0); transform-origin: left; transition: transform .4s ease;
                }
                .xuiv2-card:hover::before { transform: scaleX(1); }
                .xuiv2-card--featured { background: var(--xv2-surface-2); }
                .xuiv2-card--featured::before { transform: scaleX(1); }
                .xuiv2-featured-badge {
                    position: absolute; top: 12px; right: 14px; background: var(--xv2-teal); color: #04110f !important;
                    font-family: var(--xv2-mono) !important; font-size: 9.5px; font-weight: 700; letter-spacing: .04em;
                    padding: 4px 9px; border-radius: 20px;
                }
                .xuiv2-card-num { font-family: var(--xv2-mono) !important; font-size: 11px; color: var(--xv2-faint) !important; }
                .xuiv2-card h3 { font-size: 17px; font-weight: 600; margin: 14px 0 8px; }
                .xuiv2-card p { font-size: 13px; color: var(--xv2-muted) !important; line-height: 1.55; margin: 0; }

                .xuiv2-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 28px; border-top: 1px solid var(--xv2-line); border-bottom: 1px solid var(--xv2-line); padding: 26px 0; }
                @media (max-width: 700px) { .xuiv2-stats { grid-template-columns: repeat(2, 1fr); row-gap: 20px; } }
                .xuiv2-stat-num { font-family: var(--xv2-mono) !important; font-size: clamp(26px, 3vw, 34px); font-weight: 700; color: var(--xv2-teal) !important; line-height: 1; }
                .xuiv2-stat-label { margin-top: 8px; font-size: 12.5px; color: var(--xv2-muted) !important; }

                .xuiv2-plate { border: 1px solid var(--xv2-line); border-radius: 10px; overflow: hidden; }
                .xuiv2-plate-row { display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 10px; padding: 11px 16px; border-bottom: 1px solid var(--xv2-line); font-size: 13px; }
                .xuiv2-plate-row:last-child { border-bottom: none; }
                .xuiv2-plate-head { background: var(--xv2-surface-2); font-family: var(--xv2-mono) !important; font-size: 10.5px !important; text-transform: uppercase; letter-spacing: .08em; color: var(--xv2-faint) !important; }
                .xuiv2-mono { font-family: var(--xv2-mono) !important; font-size: 12.5px; }
                .xuiv2-dot { display: inline-flex; align-items: center; gap: 6px; }
                .xuiv2-dot::before { content: ''; width: 6px; height: 6px; border-radius: 50%; flex-shrink: 0; }
                .xuiv2-dot--teal::before  { background: var(--xv2-teal); }
                .xuiv2-dot--amber::before { background: var(--xv2-amber); }
                .xuiv2-dot--cyan::before  { background: var(--xv2-cyan); }

                @media (prefers-reduced-motion: reduce) {
                    .xuiv2-card, .xuiv2-btn { transition: none !important; }
                }
            </style>

            <script>
                (function () {
                    var root = document.getElementById('xuiv2Probe');
                    if (!root || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

                    // ── Poświata kursora ──
                    var glow = document.getElementById('xuiv2CursorGlow');
                    root.addEventListener('mousemove', function (e) {
                        var r = root.getBoundingClientRect();
                        glow.style.transform = 'translate(' + (e.clientX - r.left - 190) + 'px, ' + (e.clientY - r.top - 190) + 'px)';
                    });

                    // ── Magnetyczne przyciski ──
                    if (window.matchMedia('(pointer: fine)').matches) {
                        root.querySelectorAll('.xuiv2-magnetic').forEach(function (btn) {
                            btn.addEventListener('mousemove', function (e) {
                                var r = btn.getBoundingClientRect();
                                var x = (e.clientX - r.left - r.width / 2) * 0.35;
                                var y = (e.clientY - r.top - r.height / 2) * 0.35;
                                btn.style.transform = 'translate(' + x + 'px, ' + y + 'px)';
                            });
                            btn.addEventListener('mouseleave', function () {
                                btn.style.transform = 'translate(0, 0)';
                                btn.style.transition = 'transform .4s cubic-bezier(.16,1,.3,1)';
                                setTimeout(function () { btn.style.transition = ''; }, 400);
                            });
                        });

                        // ── Tilt kart ──
                        root.querySelectorAll('.xuiv2-tilt').forEach(function (card) {
                            card.addEventListener('mousemove', function (e) {
                                var r = card.getBoundingClientRect();
                                var px = (e.clientX - r.left) / r.width - 0.5;
                                var py = (e.clientY - r.top) / r.height - 0.5;
                                card.style.transform = 'perspective(800px) rotateY(' + (px * 6) + 'deg) rotateX(' + (-py * 6) + 'deg)';
                            });
                            card.addEventListener('mouseleave', function () {
                                card.style.transform = 'perspective(800px) rotateY(0) rotateX(0)';
                                card.style.transition = 'transform .5s ease';
                                setTimeout(function () { card.style.transition = ''; }, 500);
                            });
                        });
                    }

                    // ── Liczniki statystyk (odpalane raz, na wejście w viewport) ──
                    var counted = false;
                    function runCounters() {
                        if (counted) return;
                        counted = true;
                        root.querySelectorAll('[data-xuiv2-count]').forEach(function (el) {
                            var target = parseInt(el.dataset.xuiv2Count, 10) || 0;
                            var start = null;
                            var duration = 900;
                            function step(ts) {
                                if (!start) start = ts;
                                var progress = Math.min((ts - start) / duration, 1);
                                el.textContent = Math.round(progress * target);
                                if (progress < 1) requestAnimationFrame(step);
                            }
                            requestAnimationFrame(step);
                        });
                    }
                    if ('IntersectionObserver' in window) {
                        var io = new IntersectionObserver(function (entries) {
                            entries.forEach(function (entry) { if (entry.isIntersecting) runCounters(); });
                        }, { threshold: .4 });
                        io.observe(root);
                    } else {
                        runCounters();
                    }
                })();
            </script>
        </div>

        {{-- Logistyka (DRY): wspólne widoki z planerami wyjazdu / zjazdu — źródło: resources/views/components/logistics/ --}}
        <div class="mb-5 pb-4 border-bottom border-secondary border-opacity-25">
            <h3 class="mb-2">Komponenty logistyki <span class="text-muted small fw-normal">(<code>x-logistics.*</code>)</span></h3>
            <p class="text-muted small mb-3">
                Używane w <code>/departures/create-v2</code>, zjeździe i transferze. Nagłówek sekcji: <code>x-logistics.section-header</code>; ramka kroku trasy: <code>x-logistics.route-planning-frame</code>; wiersz dat + transport: partial <code>trip-logistics-header</code> (tylko w kontekście Livewire — podgląd pełnego wiersza tylko w planerze).
            </p>

            {{-- Ściąga: klasy CSS nagłówka planera --}}
            <div class="rounded-3 p-3 mb-4" style="background: rgba(0,0,0,0.22); border: 1px solid rgba(255,255,255,0.08);">
                <h5 class="mb-2 small fw-semibold text-uppercase text-muted" style="letter-spacing: .04em;">Ściąga — klasy nagłówka planera</h5>
                <p class="text-muted small mb-2 mb-md-3">Zdefiniowane w <code>resources/css/app.css</code> (prefiks <code>.logistics-trip-header-*</code>):</p>
                <ul class="small text-muted mb-3 ps-3" style="line-height: 1.65;">
                    <li><code>.logistics-trip-header-row</code> — wiersz Bootstrap (daty | Czym | szczegóły)</li>
                    <li><code>.logistics-trip-header-card</code> — karta kolumny; <code>min-height: 106px</code></li>
                    <li><code>.logistics-trip-header-card--invalid</code> — mocna obwódka błędu (daty / brak trybu / lotniska niekompletne)</li>
                    <li><code>.logistics-trip-header-card--invalid-soft</code> — krok „Typ punktu” (lotnisko / dworzec)</li>
                    <li><code>.logistics-trip-header-control</code> — input / select / przyciski w nagłówku</li>
                    <li><code>.logistics-trip-header-control-row</code> — rząd przycisków (np. Czym, Lotnisko/Dworzec)</li>
                    <li><code>.logistics-trip-header-hint</code> — podpowiedzi i komunikaty (<code>font-size: 0.72rem</code>)</li>
                </ul>
                <p class="text-muted small mb-2">Partial hubów (Start/Cel, bez Livewire nie renderuj): <code>resources/views/components/logistics/partials/trip-header-hub-select.blade.php</code></p>
                <div class="row g-2 mb-0">
                    <div class="col-md-4">
                        <div class="rounded-2 p-2 small text-muted logistics-trip-header-card" style="border: 1px solid rgba(255,255,255,0.12);">Karta bazowa <code>.logistics-trip-header-card</code></div>
                    </div>
                    <div class="col-md-4">
                        <div class="rounded-2 p-2 small text-muted logistics-trip-header-card logistics-trip-header-card--invalid">Stan błędu <code>--invalid</code></div>
                    </div>
                    <div class="col-md-4">
                        <div class="rounded-2 p-2 small text-muted logistics-trip-header-card logistics-trip-header-card--invalid-soft">Krok typu punktu <code>--invalid-soft</code></div>
                    </div>
                </div>
            </div>

            @php
                $demoVehicle = (object) ['capacity' => 5, 'brand' => 'Volkswagen', 'model' => 'Transporter'];
                $demoSeats = [
                    0 => ['employee_id' => null, 'position' => 'driver', 'external_driver' => true],
                    1 => ['employee_id' => 101, 'position' => 'passenger', 'external_driver' => false],
                    2 => ['employee_id' => 102, 'position' => 'passenger', 'external_driver' => false],
                    3 => ['employee_id' => null, 'position' => 'passenger', 'external_driver' => false],
                    4 => ['employee_id' => null, 'position' => 'passenger', 'external_driver' => false],
                ];
                $demoEmployees = collect([
                    (object) ['id' => 101, 'first_name' => 'Anna', 'last_name' => 'Kowalska', 'full_name' => 'Anna Kowalska', 'image_url' => null],
                    (object) ['id' => 102, 'first_name' => 'Jan', 'last_name' => 'Nowak', 'full_name' => 'Jan Nowak', 'image_url' => null],
                ]);
            @endphp

            <div class="mb-3">
                <x-logistics.section-header title="Przykład nagłówka sekcji (jak wyjazd / zjazd)" />
                <x-logistics.route-planning-frame title="Przykład ramy planowania trasy (slot)" class="mb-3">
                    <p class="text-muted small mb-0">Tu trafi zawartość komponentu trasy (np. <code>step4-route-planning</code> w planerze wyjazdu) lub odpowiednik w transferze — jedna spójna obwódka.</p>
                </x-logistics.route-planning-frame>
            </div>

            <div class="rounded-3 p-3 mb-3" style="background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08);">
                <h5 class="mb-3 small fw-semibold text-muted">Ściąga — <code>x-logistics.transport-mode-toggle</code></h5>
                <p class="text-muted small mb-3">Props: <code>mode</code> (<code>null</code>|<code>public</code>|<code>own</code>), <code>hub-kind</code> (<code>airport</code>|<code>station</code>|null), <code>interactive</code>, <code>required</code>. Etykiety przycisku publicznego w PHP: <code>TransportModeToggle</code>.</p>
                <div class="row g-3 align-items-stretch mb-3">
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="text-muted small mb-1">Brak wyboru (wymagane)</div>
                        <x-logistics.transport-mode-toggle :mode="null" :interactive="false" />
                    </div>
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="text-muted small mb-1">Publiczny + własny (nieaktywne)</div>
                        <x-logistics.transport-mode-toggle mode="public" :interactive="false" />
                    </div>
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="text-muted small mb-1">Własny</div>
                        <x-logistics.transport-mode-toggle mode="own" :interactive="false" />
                    </div>
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="text-muted small mb-1">Publiczny — hub lotnisko → „Samolot”</div>
                        <x-logistics.transport-mode-toggle mode="public" hub-kind="airport" :interactive="false" />
                    </div>
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="text-muted small mb-1">Publiczny — hub dworzec → „Bus / pociąg”</div>
                        <x-logistics.transport-mode-toggle mode="public" hub-kind="station" :interactive="false" />
                    </div>
                </div>
                <x-logistics.vehicle-seat-grid
                    :vehicle="$demoVehicle"
                    :vehicle-seats="$demoSeats"
                    :selected-employees="$demoEmployees"
                    wire-key-prefix="catalog-lvs"
                    :interactive="false"
                />
            </div>
            <pre class="small text-muted mb-2 p-3 rounded-3" style="background: rgba(0,0,0,0.25); font-size: 0.72rem; overflow-x: auto;"><code>&lt;x-logistics.vehicle-seat-grid
    :vehicle="$selectedVehicle"
    :vehicle-seats="$vehicleSeats"
    :selected-employees="$this->selectedEmployees"
    wire-key-prefix="vs"
/&gt;</code></pre>
            <pre class="small text-muted mb-2 p-3 rounded-3" style="background: rgba(0,0,0,0.25); font-size: 0.72rem; overflow-x: auto;"><code>&lt;x-logistics.transport-mode-toggle
    :mode="$transportMode"
    :hub-kind="$publicTransportHubKind"
/&gt;</code></pre>
            <pre class="small text-muted mb-0 p-3 rounded-3" style="background: rgba(0,0,0,0.25); font-size: 0.72rem; overflow-x: auto;"><code>@@include('components.logistics.trip-logistics-header', [
    'tripLogisticsHeader' => [
        'title' => 'Szczegóły wyjazdu',     // albo zjazdu
        'firstWire' => 'departureDate',    // albo returnDate
        'firstLabel' => 'Data wyjazdu',
        'datesHelp' => '…',
        'vehiclePoolHint' => 'departure',  // albo 'return'
    ],
])
// W widoku Livewire: $endDate, $transportMode, $publicTransportHubKind, …</code></pre>
        </div>

        {{-- Planer wyjazdu: krok 1 — przypisania (klasy .s1-*) --}}
        <div class="mb-5 pb-4 border-bottom border-secondary border-opacity-25">
            <h3 class="mb-2">Planer wyjazdu — krok 1 <span class="text-muted small fw-normal">(<code>x-departure.planner-step1-assignments-styles</code>)</span></h3>
            <p class="text-muted small mb-3">
                Arkusz CSS dla <code>resources/views/livewire/steps/step1-project-assignments.blade.php</code> (prefiks <code>.s1-*</code>: karty pracowników, bloki projektów, strefy drop, chipy). Podgląd statyczny — w planerze ten sam markup jest podpięty pod Livewire (drag &amp; drop).
            </p>

            <x-departure.planner-step1-assignments-styles />

            <div class="rounded-3 p-3 mb-3" style="background: rgba(0,0,0,0.22); border: 1px solid rgba(255,255,255,0.08);">
                <h5 class="mb-2 small fw-semibold text-uppercase text-muted" style="letter-spacing: .04em;">Ściąga — klasy <code>.s1-*</code></h5>
                <ul class="small text-muted mb-0 ps-3" style="line-height: 1.65;">
                    <li><code>.s1-panel</code>, <code>.s1-filters</code>, <code>.s1-hint</code> — layout lewej kolumny</li>
                    <li><code>.s1-emp-card</code>, <code>.s1-emp-avatar</code>, <code>.s1-emp-role-pill</code> — karta pracownika (lista)</li>
                    <li><code>.s1-project-block</code>, <code>.s1-roles-grid</code>, <code>.s1-role-card</code>, <code>.s1-gap-pill</code> — projekt i role</li>
                    <li><code>.s1-drop-zone</code>, <code>.s1-assigned-chip</code> — przeciąganie i przypisania</li>
                    <li><code>.s1-full-banner</code>, <code>.s1-pagination-*</code>, <code>.s1-empty-state</code> — komunikaty i paginacja</li>
                </ul>
            </div>

            <div class="row g-3 align-items-stretch">
                <div class="col-lg-5">
                    <x-ui.card class="s1-panel">
                        <div class="fw-semibold s1-panel-title mb-2">Dostępni pracownicy</div>
                        <div class="s1-filters">
                            <input type="text" class="form-control form-control-sm" placeholder="Szukaj pracownika…" readonly tabindex="-1" aria-hidden="true">
                        </div>
                        <div class="s1-hint">
                            <i class="bi bi-grip-horizontal"></i>
                            Przeciągnij pracownika na rolę po prawej
                        </div>
                        <div class="s1-emp-card s1-emp-card--static">
                            <div class="s1-emp-avatar">AK</div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="s1-emp-name text-truncate">Anna Kowalska</div>
                                <div class="s1-emp-roles">
                                    <span class="s1-emp-role-pill">Monter</span>
                                    <span class="s1-emp-role-pill">BHP</span>
                                </div>
                            </div>
                            <i class="bi bi-grip-vertical text-muted s1-grip-icon"></i>
                        </div>
                        <div class="s1-full-banner mb-0">
                            <i class="bi bi-exclamation-circle-fill"></i>
                            Przykład: brak miejsca w aucie (banner)
                        </div>
                    </x-ui.card>
                </div>
                <div class="col-lg-7">
                    <x-ui.card class="s1-panel">
                        <div class="fw-semibold s1-panel-title mb-1">Jakich ludzi brakuje po przyjeździe?</div>
                        <div class="s1-section-subtitle mb-3">Braki w rolach — demo układu (bez danych z API).</div>
                        <div class="s1-project-block mb-0">
                            <div class="s1-project-header">
                                <div class="s1-project-name">Projekt demonstracyjny</div>
                                <div class="s1-project-loc">
                                    <i class="bi bi-geo-alt-fill s1-project-loc-icon"></i>
                                    Warszawa
                                </div>
                            </div>
                            <div class="s1-roles-grid">
                                <div class="s1-role-card">
                                    <div class="s1-role-header">
                                        <span class="s1-role-name">Elektryk</span>
                                        <span class="s1-gap-pill">
                                            <i class="bi bi-person-dash"></i>
                                            1 brak.
                                        </span>
                                    </div>
                                    <div class="s1-drop-zone s1-drop-zone--static">
                                        <i class="bi bi-person-plus s1-drop-zone-icon"></i>
                                        <span class="s1-drop-hint">Przeciągnij pracownika na tę rolę</span>
                                    </div>
                                    <div class="s1-assigned-list">
                                        <div class="s1-assigned-chip">
                                            <div class="s1-chip-avatar">JN</div>
                                            <span class="s1-chip-name">Jan Nowak</span>
                                            <span class="s1-chip-remove opacity-50" title="(demo)"><i class="bi bi-x-lg"></i></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </x-ui.card>
                </div>
            </div>

            <pre class="small text-muted mb-0 mt-3 p-3 rounded-3" style="background: rgba(0,0,0,0.25); font-size: 0.72rem; overflow-x: auto;"><code>&lt;x-departure.planner-step1-assignments-styles /&gt;</code></pre>
        </div>

        {{-- Forum dummy: karta / kreator / otwarty wątek --}}
        <div class="mb-5" id="forumPostPreview" x-data="forumDummy()">
            <h3 class="mb-1">Forum — karta, kreator, podgląd</h3>
            <p class="text-muted small mb-4">
                Dummy. Kreator po lewej steruje kartą i otwartym wątkiem po prawej / poniżej. Nic się nie zapisuje.
            </p>

            <div class="forum-kicker">Na liście</div>
            <article class="forum-post mb-5" aria-labelledby="forum-post-title">
                <div class="forum-post__content">
                    <div class="forum-post__topline">
                        <div class="forum-post__author">
                            <x-ui.avatar initials="MW" size="40px" :border="false" />
                            <div class="forum-post__author-meta">
                                <span class="forum-post__name">Marta Wiśniewska</span>
                                <span class="forum-post__time font-mono">4 wrz 2026 · 14:20</span>
                            </div>
                        </div>
                        <div class="forum-post__tags">
                            <span class="forum-post__pin" title="Przypięty" x-show="pinned" x-cloak>
                                <i class="bi bi-pin-angle-fill"></i>
                                Przypięty
                            </span>
                            <x-ui.badge variant="info"><span x-text="category">Logistyka</span></x-ui.badge>
                            <x-ui.badge variant="accent"><span x-text="tag">Instrukcja</span></x-ui.badge>
                        </div>
                    </div>

                    <h2 id="forum-post-title" class="forum-post__title" x-text="displayTitle()">Jak działają nowe wyjazdy</h2>
                    <p class="forum-post__excerpt" x-text="excerpt()"></p>

                    <div class="forum-post__footer">
                        <span class="forum-post__stat">
                            <i class="bi bi-chat-dots"></i>
                            8 odpowiedzi
                        </span>
                        <span class="forum-post__stat">
                            <i class="bi bi-eye"></i>
                            142
                        </span>
                        <span class="forum-post__stat">
                            <i class="bi bi-hand-thumbs-up"></i>
                            11
                        </span>
                        <span class="forum-post__read">
                            Czytaj dalej
                            <i class="bi bi-arrow-right"></i>
                        </span>
                    </div>
                </div>

                <div class="forum-post__cover" aria-hidden="true" x-show="cover" x-cloak>
                    @include('welcome2-forum-cover')
                </div>
            </article>

            <div class="forum-kicker">Kreator + podgląd na żywo</div>
            <div class="row g-4 mb-5">
                <div class="col-lg-6">
                    <x-ui.card label="Nowy wątek">
                        <form x-on:submit.prevent="publish()">
                            <div class="mb-3">
                                <x-ui.input
                                    type="text"
                                    name="forum_title"
                                    id="forum_title"
                                    label="Tytuł"
                                    placeholder="O czym jest wątek?"
                                    maxlength="80"
                                    x-model="title"
                                />
                                <div class="forum-char font-mono"><span x-text="title.length">0</span>/80</div>
                            </div>

                            <div class="mb-3">
                                <x-ui.input
                                    type="textarea"
                                    name="forum_body"
                                    id="forum_body"
                                    label="Treść"
                                    placeholder="Pisz zwykłym tekstem. Pusta linia = nowy akapit."
                                    rows="11"
                                    x-model="body"
                                />
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <x-ui.input type="select" name="forum_category" id="forum_category" label="Kategoria" x-model="category">
                                        <option>Logistyka</option>
                                        <option>Ogłoszenie</option>
                                        <option>Pytanie</option>
                                        <option>Poradnik</option>
                                    </x-ui.input>
                                </div>
                                <div class="col-sm-6">
                                    <x-ui.input type="select" name="forum_tag" id="forum_tag" label="Etykieta" x-model="tag">
                                        <option>Instrukcja</option>
                                        <option>Zmiana</option>
                                        <option>FAQ</option>
                                        <option>—</option>
                                    </x-ui.input>
                                </div>
                            </div>

                            <div class="forum-cover-drop mb-3">
                                <div class="forum-cover-drop__icon"><i class="bi bi-image"></i></div>
                                <div>
                                    <div class="fw-semibold">Okładka</div>
                                    <div class="text-muted small">Upuść obrazek albo zostaw ilustrację wyjazdu. Dummy — bez uploadu.</div>
                                </div>
                                <label class="form-check mb-0 ms-auto">
                                    <input class="form-check-input" type="checkbox" x-model="cover">
                                    <span class="form-check-label">Pokaż</span>
                                </label>
                            </div>

                            <div class="form-check mb-4">
                                <input class="form-check-input" type="checkbox" id="forum_pinned" x-model="pinned">
                                <label class="form-check-label" for="forum_pinned">Przypnij na górze tablicy</label>
                            </div>

                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <x-ui.button variant="ghost" type="button">Anuluj</x-ui.button>
                                <x-ui.button variant="ghost" type="button" x-on:click="publish()">Zapisz szkic</x-ui.button>
                                <x-ui.button variant="primary" type="submit" action="save">Opublikuj</x-ui.button>
                                <span class="forum-flash font-mono" x-show="flash" x-cloak x-text="flash"></span>
                            </div>
                        </form>
                    </x-ui.card>
                </div>
                <div class="col-lg-6">
                    <div class="forum-composer__preview">
                        <div class="forum-kicker">Podgląd karty</div>
                        <article class="forum-post forum-post--compact">
                            <div class="forum-post__content">
                                <div class="forum-post__topline">
                                    <div class="forum-post__author">
                                        <x-ui.avatar initials="MW" size="32px" :border="false" />
                                        <div class="forum-post__author-meta">
                                            <span class="forum-post__name">Marta Wiśniewska</span>
                                            <span class="forum-post__time font-mono">teraz · szkic</span>
                                        </div>
                                    </div>
                                    <div class="forum-post__tags">
                                        <span class="forum-post__pin" x-show="pinned" x-cloak>
                                            <i class="bi bi-pin-angle-fill"></i>
                                            Przypięty
                                        </span>
                                        <x-ui.badge variant="info"><span x-text="category"></span></x-ui.badge>
                                    </div>
                                </div>
                                <h2 class="forum-post__title" x-text="displayTitle()"></h2>
                                <p class="forum-post__excerpt" x-text="excerpt()"></p>
                            </div>
                            <div class="forum-post__cover" x-show="cover" x-cloak>
                                @include('welcome2-forum-cover')
                            </div>
                        </article>
                    </div>
                </div>
            </div>

            <div class="forum-kicker">Otwarty wątek</div>
            <article class="forum-thread">
                <div class="forum-thread__nav">
                    <i class="bi bi-arrow-left"></i>
                    Tablica
                </div>

                <div class="forum-post__cover forum-thread__cover" x-show="cover" x-cloak>
                    @include('welcome2-forum-cover')
                </div>

                <div class="forum-thread__head">
                    <div class="forum-post__author">
                        <x-ui.avatar initials="MW" size="44px" :border="false" />
                        <div class="forum-post__author-meta">
                            <span class="forum-post__name">Marta Wiśniewska</span>
                            <span class="forum-post__time font-mono">4 wrz 2026 · 14:20</span>
                        </div>
                    </div>
                    <div class="forum-post__tags">
                        <span class="forum-post__pin" x-show="pinned" x-cloak>
                            <i class="bi bi-pin-angle-fill"></i>
                            Przypięty
                        </span>
                        <x-ui.badge variant="info"><span x-text="category"></span></x-ui.badge>
                        <x-ui.badge variant="accent"><span x-text="tag"></span></x-ui.badge>
                    </div>
                </div>

                <h1 class="forum-thread__title" x-text="displayTitle()"></h1>

                <div class="forum-thread__body">
                    <template x-for="(para, i) in paragraphs()" :key="i">
                        <p x-text="para"></p>
                    </template>
                </div>

                <div class="forum-thread__actions">
                    <button type="button" class="forum-action-btn">
                        <i class="bi bi-hand-thumbs-up"></i>
                        11
                    </button>
                    <button type="button" class="forum-action-btn">
                        <i class="bi bi-chat-dots"></i>
                        Odpowiedz
                    </button>
                    <span class="forum-post__stat ms-auto">
                        <i class="bi bi-eye"></i>
                        142 wyświetlenia
                    </span>
                </div>
            </article>

            <div class="forum-thread-replies">
                <div class="forum-kicker mb-2">Odpowiedzi · 3 z 8</div>

                <article class="comment-item">
                    <div class="comment-item__head">
                        <div class="comment-item__who">
                            <x-ui.avatar initials="JN" size="28px" :border="false" />
                            <div class="comment-item__meta">
                                <span class="comment-item__name">Jan Nowak</span>
                                <span class="comment-item__time">4 wrz 2026 · 15:02</span>
                            </div>
                        </div>
                    </div>
                    <div class="comment-item__body">
                        Czyli jak ktoś ma już godziny na projekcie, nie zmienię mu projektu z poziomu wyjazdu?
                    </div>
                </article>

                <article class="comment-item">
                    <div class="comment-item__head">
                        <div class="comment-item__who">
                            <x-ui.avatar initials="MW" size="28px" :border="false" />
                            <div class="comment-item__meta">
                                <span class="comment-item__name">Marta Wiśniewska</span>
                                <span class="comment-item__time">4 wrz 2026 · 15:11</span>
                                <span class="comment-item__reply-tag">odpowiedź</span>
                            </div>
                        </div>
                    </div>
                    <div class="comment-item__body">
                        Dokładnie. Trzeba najpierw domknąć godziny albo zostawić to przypisanie. Sam wyjazd nie nadpisuje time logów.
                    </div>
                </article>

                <article class="comment-item">
                    <div class="comment-item__head">
                        <div class="comment-item__who">
                            <x-ui.avatar initials="AK" size="28px" :border="false" />
                            <div class="comment-item__meta">
                                <span class="comment-item__name">Anna Kowalska</span>
                                <span class="comment-item__time">5 wrz 2026 · 09:18</span>
                            </div>
                        </div>
                    </div>
                    <div class="comment-item__body">
                        A bilet — waluta zawsze 3 znaki, tak? PLN / EUR i nic więcej?
                    </div>
                </article>

                <div class="comments-composer mt-3">
                    <textarea class="comments-composer-input" rows="2" placeholder="Odpowiedz na wątek…" readonly tabindex="-1"></textarea>
                    <div class="comments-composer-toolbar">
                        <span class="comments-icon-btn" title="Załącznik (dummy)"><i class="bi bi-paperclip"></i></span>
                        <button type="button" class="comments-icon-btn comments-send-btn" title="Wyślij (dummy)">
                            <i class="bi bi-arrow-return-left"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <script>
            function forumDummy() {
                return {
                    title: 'Jak działają nowe wyjazdy',
                    body: 'Wyjazd to jeden rekord logistyczny: data, trasa i lista osób. Nie składasz już projektu, auta i noclegu obok siebie — planer spina to w jedną całość.\n\nKogoś dopisujesz tylko wtedy, gdy w dniu startu jest w bazie. Jeśli system widzi osobę na projekcie albo w drodze, nie puści jej do tego wyjazdu.\n\nPlaner idzie trzema krokami. Najpierw projekt i role, potem nocleg, na końcu auto albo koszt biletu — gdy jedziecie komunikacją, waluta ma mieć trzy znaki.\n\nPrzy edycji obsady nagłówka nie ruszasz: daty, auto i trasa to zmiana na samym wyjeździe, nie przy dopisywaniu ludzi.',
                    category: 'Logistyka',
                    tag: 'Instrukcja',
                    pinned: true,
                    cover: true,
                    flash: '',
                    excerpt() {
                        const t = (this.body || '').trim().replace(/\s+/g, ' ');
                        if (!t) return 'Zacznij pisać treść — tu pojawi się skrót na kartę.';
                        return t.length > 220 ? t.slice(0, 217) + '…' : t;
                    },
                    paragraphs() {
                        const parts = (this.body || '').split(/\n\n+/).map((s) => s.trim()).filter(Boolean);
                        return parts.length ? parts : ['Treść wątku pojawi się tutaj.'];
                    },
                    displayTitle() {
                        return (this.title || '').trim() || 'Bez tytułu';
                    },
                    publish() {
                        this.flash = 'Dummy — nic nie zapisuję.';
                        clearTimeout(this._flashT);
                        this._flashT = setTimeout(() => { this.flash = ''; }, 2800);
                    },
                };
            }
        </script>

        <style>
            #forumPostPreview .forum-post {
                display: flex;
                align-items: stretch;
                gap: 2rem;
                padding: 1.75rem 1.85rem;
                background: var(--bg-card);
                backdrop-filter: blur(8px);
                -webkit-backdrop-filter: blur(8px);
                border: 1px solid var(--glass-border);
                border-radius: 20px;
                position: relative;
                overflow: hidden;
                cursor: default;
            }
            #forumPostPreview .forum-post::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                height: 2px;
                background: linear-gradient(135deg, var(--primary), var(--accent));
                transform: scaleX(1);
                transform-origin: left;
            }
            #forumPostPreview .forum-post__content {
                flex: 1 1 0;
                min-width: 0;
                display: flex;
                flex-direction: column;
                gap: 0.85rem;
            }
            #forumPostPreview .forum-post__topline {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.75rem 1rem;
                flex-wrap: wrap;
            }
            #forumPostPreview .forum-post__author {
                display: flex;
                align-items: center;
                gap: 0.7rem;
                min-width: 0;
            }
            #forumPostPreview .forum-post__author-meta {
                display: flex;
                flex-direction: column;
                gap: 0.05rem;
                min-width: 0;
            }
            #forumPostPreview .forum-post__name {
                font-weight: 600;
                color: var(--text-main);
                line-height: 1.2;
            }
            #forumPostPreview .forum-post__time {
                font-size: 0.72rem;
                color: var(--text-muted);
                letter-spacing: 0.02em;
            }
            #forumPostPreview .forum-post__tags {
                display: flex;
                align-items: center;
                gap: 0.4rem;
                flex-wrap: wrap;
            }
            #forumPostPreview .forum-post__pin {
                display: inline-flex;
                align-items: center;
                gap: 0.3rem;
                font-size: 0.72rem;
                font-weight: 600;
                letter-spacing: 0.04em;
                text-transform: uppercase;
                color: var(--warning);
                background: rgba(245, 158, 11, 0.12);
                border: 1px solid rgba(245, 158, 11, 0.28);
                border-radius: 999px;
                padding: 0.18rem 0.6rem;
            }
            #forumPostPreview .forum-post__title {
                font-size: clamp(1.35rem, 2.4vw, 1.85rem);
                font-weight: 700;
                line-height: 1.2;
                margin: 0;
                color: var(--text-main);
            }
            #forumPostPreview .forum-post__excerpt {
                margin: 0;
                color: var(--text-muted);
                font-size: 0.98rem;
                line-height: 1.65;
                max-width: 42rem;
            }
            #forumPostPreview .forum-post__footer {
                display: flex;
                align-items: center;
                gap: 1.1rem;
                flex-wrap: wrap;
                margin-top: auto;
                padding-top: 0.35rem;
            }
            #forumPostPreview .forum-post__stat {
                display: inline-flex;
                align-items: center;
                gap: 0.35rem;
                color: var(--text-muted);
                font-size: 0.82rem;
            }
            #forumPostPreview .forum-post__stat i {
                color: var(--primary);
                opacity: 0.85;
            }
            #forumPostPreview .forum-post__read {
                margin-left: auto;
                display: inline-flex;
                align-items: center;
                gap: 0.4rem;
                font-size: 0.82rem;
                font-weight: 600;
                background: linear-gradient(135deg, var(--primary), var(--accent));
                -webkit-background-clip: text;
                background-clip: text;
                color: transparent;
            }
            #forumPostPreview .forum-post__cover {
                flex: 0 0 min(42%, 22rem);
                display: flex;
                flex-direction: column;
                justify-content: center;
                gap: 1rem;
                padding: 1.35rem 1.4rem;
                border-radius: 16px;
                border: 1px solid rgba(59, 130, 246, 0.22);
                background:
                    radial-gradient(120% 80% at 100% 0%, rgba(168, 85, 247, 0.22), transparent 55%),
                    radial-gradient(90% 70% at 0% 100%, rgba(59, 130, 246, 0.18), transparent 50%),
                    rgba(7, 10, 19, 0.45);
                min-height: 14rem;
            }
            #forumPostPreview .forum-post__cover-kicker {
                font-size: 0.68rem;
                letter-spacing: 0.14em;
                text-transform: uppercase;
                color: var(--text-muted);
            }
            #forumPostPreview .forum-post__route {
                display: flex;
                align-items: center;
                gap: 0.55rem;
                color: var(--text-main);
                font-weight: 600;
                font-size: 0.95rem;
            }
            #forumPostPreview .forum-post__route i {
                color: var(--primary);
                font-size: 1.15rem;
            }
            #forumPostPreview .forum-post__route-line {
                flex: 1;
                height: 1px;
                background: linear-gradient(90deg, var(--primary), var(--accent));
                opacity: 0.7;
            }
            #forumPostPreview .forum-post__pin-dot::before {
                content: '';
                display: inline-block;
                width: 0.45rem;
                height: 0.45rem;
                border-radius: 50%;
                background: var(--primary);
                margin-right: 0.4rem;
                box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.25);
                vertical-align: middle;
            }
            #forumPostPreview .forum-post__pin-dot--end::before {
                background: var(--accent);
                box-shadow: 0 0 0 3px rgba(168, 85, 247, 0.28);
            }
            #forumPostPreview .forum-post__cover-when {
                font-size: 0.75rem;
                color: var(--text-muted);
            }
            #forumPostPreview .forum-post__steps {
                list-style: none;
                margin: 0;
                padding: 0;
                display: flex;
                flex-direction: column;
                gap: 0.4rem;
            }
            #forumPostPreview .forum-post__steps li {
                display: flex;
                align-items: center;
                gap: 0.55rem;
                font-size: 0.85rem;
                color: var(--text-main);
            }
            #forumPostPreview .forum-post__steps li span {
                width: 1.35rem;
                height: 1.35rem;
                border-radius: 6px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 0.7rem;
                font-weight: 700;
                font-family: 'JetBrains Mono', ui-monospace, monospace;
                background: linear-gradient(135deg, var(--primary), var(--accent));
                color: #fff;
            }
            #forumPostPreview .forum-post__faces {
                display: flex;
                margin-top: 0.15rem;
            }
            #forumPostPreview .forum-post__faces span {
                width: 1.85rem;
                height: 1.85rem;
                border-radius: 50%;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 0.62rem;
                font-weight: 700;
                color: #fff;
                background: linear-gradient(135deg, var(--accent), var(--primary));
                box-shadow: 0 0 0 2px #0b1020;
                margin-left: -0.45rem;
            }
            #forumPostPreview .forum-post__faces span:first-child {
                margin-left: 0;
            }
            #forumPostPreview .forum-kicker {
                font-size: 0.68rem;
                letter-spacing: 0.14em;
                text-transform: uppercase;
                color: var(--text-muted);
                font-weight: 600;
                margin-bottom: 0.7rem;
            }
            #forumPostPreview .forum-char {
                font-size: 0.7rem;
                color: var(--text-muted);
                text-align: right;
                margin-top: 0.3rem;
            }
            #forumPostPreview .forum-flash {
                font-size: 0.72rem;
                color: var(--warning);
            }
            #forumPostPreview .forum-cover-drop {
                display: flex;
                align-items: center;
                gap: 0.85rem;
                padding: 0.9rem 1rem;
                border-radius: 14px;
                border: 1px dashed var(--glass-border);
                background: rgba(255, 255, 255, 0.02);
            }
            #forumPostPreview .forum-cover-drop__icon {
                width: 2.4rem;
                height: 2.4rem;
                border-radius: 10px;
                display: flex;
                align-items: center;
                justify-content: center;
                background: linear-gradient(135deg, var(--primary), var(--accent));
                color: #fff;
                font-size: 1.1rem;
                flex-shrink: 0;
            }
            #forumPostPreview .forum-post--compact {
                flex-direction: column;
                padding: 1.15rem 1.2rem;
                gap: 1rem;
            }
            #forumPostPreview .forum-post--compact .forum-post__cover {
                flex: none;
                width: 100%;
                min-height: 0;
                padding: 1rem 1.1rem;
                gap: 0.65rem;
            }
            #forumPostPreview .forum-post--compact .forum-post__title {
                font-size: 1.25rem;
            }
            #forumPostPreview .forum-post--compact .forum-post__steps {
                display: none;
            }
            @media (min-width: 992px) {
                #forumPostPreview .forum-composer__preview {
                    position: sticky;
                    top: 1rem;
                }
            }
            #forumPostPreview .forum-thread {
                display: flex;
                flex-direction: column;
                gap: 1.25rem;
                padding: 1.5rem 1.65rem 1.75rem;
                background: var(--bg-card);
                backdrop-filter: blur(8px);
                -webkit-backdrop-filter: blur(8px);
                border: 1px solid var(--glass-border);
                border-radius: 20px;
                position: relative;
                overflow: hidden;
            }
            #forumPostPreview .forum-thread::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                height: 2px;
                background: linear-gradient(135deg, var(--primary), var(--accent));
            }
            #forumPostPreview .forum-thread__nav {
                display: inline-flex;
                align-items: center;
                gap: 0.45rem;
                font-size: 0.82rem;
                color: var(--text-muted);
                width: fit-content;
            }
            #forumPostPreview .forum-thread__cover.forum-post__cover {
                flex: none;
                width: 100%;
                min-height: 0;
            }
            #forumPostPreview .forum-thread__head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.75rem 1rem;
                flex-wrap: wrap;
            }
            #forumPostPreview .forum-thread__title {
                font-size: clamp(1.5rem, 2.6vw, 2.1rem);
                font-weight: 700;
                line-height: 1.2;
                margin: 0;
                color: var(--text-main);
            }
            #forumPostPreview .forum-thread__body {
                max-width: 42rem;
            }
            #forumPostPreview .forum-thread__body p {
                margin: 0 0 1rem;
                color: var(--text-muted);
                font-size: 1.02rem;
                line-height: 1.7;
            }
            #forumPostPreview .forum-thread__body p:last-child {
                margin-bottom: 0;
            }
            #forumPostPreview .forum-thread__actions {
                display: flex;
                align-items: center;
                gap: 0.6rem;
                flex-wrap: wrap;
                padding-top: 0.35rem;
                border-top: 1px solid var(--glass-border);
            }
            #forumPostPreview .forum-action-btn {
                appearance: none;
                border: 1px solid var(--glass-border);
                background: rgba(255, 255, 255, 0.03);
                color: var(--text-main);
                border-radius: 999px;
                padding: 0.35rem 0.8rem;
                font-size: 0.82rem;
                display: inline-flex;
                align-items: center;
                gap: 0.4rem;
            }
            #forumPostPreview .forum-action-btn i {
                color: var(--primary);
            }
            #forumPostPreview .forum-thread-replies {
                margin-top: 0.75rem;
                padding: 1rem 1.25rem 1.25rem;
                border: 1px solid var(--glass-border);
                border-radius: 16px;
                background: var(--bg-card);
            }
            @media (max-width: 991.98px) {
                #forumPostPreview .forum-post {
                    flex-direction: column;
                    padding: 1.35rem 1.25rem;
                    gap: 1.25rem;
                }
                #forumPostPreview .forum-post__cover {
                    flex-basis: auto;
                    width: 100%;
                    min-height: 0;
                }
                #forumPostPreview .forum-post__read {
                    margin-left: 0;
                }
            }
        </style>
        <hr class="mb-5">

        <h3 class="mb-4">Komponenty x-ui.*</h3>

        {{-- x-ui.button --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.button</h4>
            <p class="text-muted small">Varianty: primary, ghost, danger, warning, success | Action: create, edit, save, delete, back, view</p>
            <div class="d-flex gap-2 flex-wrap mb-3">
                <x-ui.button variant="primary" action="create">Dodaj</x-ui.button>
                <x-ui.button variant="ghost" action="edit">Edytuj</x-ui.button>
                <x-ui.button variant="danger" action="delete">Usuń</x-ui.button>
                <x-ui.button variant="success" action="save">Zapisz</x-ui.button>
                <x-ui.button variant="ghost" action="back">Powrót</x-ui.button>
                <x-ui.button variant="ghost" action="view">Zobacz</x-ui.button>
                <x-ui.button variant="primary" href="{{ route('home') }}">Link</x-ui.button>
            </div>
        </div>
        <hr>

        {{-- x-ui.badge --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.badge</h4>
            <p class="text-muted small">Varianty: success, danger, warning, info, accent</p>
            <div class="d-flex gap-2 flex-wrap mb-3">
                <x-ui.badge variant="success">Sukces</x-ui.badge>
                <x-ui.badge variant="danger">Błąd</x-ui.badge>
                <x-ui.badge variant="warning">Ostrzeżenie</x-ui.badge>
                <x-ui.badge variant="info">Info</x-ui.badge>
                <x-ui.badge variant="accent">Akcent</x-ui.badge>
            </div>
        </div>
        <hr>

        {{-- x-ui.clickable-badge --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.clickable-badge</h4>
            <p class="text-muted small">Varianty: success, danger, warning, info, accent | Props: href, route, routeParams | Hover effect podobny do przycisku</p>
            <div class="d-flex gap-2 flex-wrap mb-3">
                <x-ui.clickable-badge variant="success" href="{{ route('home') }}">Sukces (link)</x-ui.clickable-badge>
                <x-ui.clickable-badge variant="danger" href="{{ route('home') }}">Błąd (link)</x-ui.clickable-badge>
                <x-ui.clickable-badge variant="warning" href="{{ route('home') }}">Ostrzeżenie (link)</x-ui.clickable-badge>
                <x-ui.clickable-badge variant="info" route="home">Info (route)</x-ui.clickable-badge>
                <x-ui.clickable-badge variant="accent" href="{{ route('home') }}">Akcent (link)</x-ui.clickable-badge>
            </div>
            <p class="text-muted small mb-0">Najedź myszką na badge'y powyżej, aby zobaczyć efekt hover (podobny do przycisków).</p>
        </div>
        <hr>

        {{-- x-ui.card --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.card</h4>
            <p class="text-muted small">Varianty: default, hover, elevated | Props: label</p>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <x-ui.card label="Karta z etykietą">
                        <p class="mb-0">To jest zawartość karty z etykietą.</p>
                    </x-ui.card>
                </div>
                <div class="col-md-4 mb-3">
                    <x-ui.card variant="hover">
                        <p class="mb-0">Karta z efektem hover.</p>
                    </x-ui.card>
                </div>
                <div class="col-md-4 mb-3">
                    <x-ui.card variant="elevated">
                        <p class="mb-0">Karta z podniesionym efektem.</p>
                    </x-ui.card>
                </div>
            </div>
        </div>
        <hr>

        {{-- x-ui.page-header --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.page-header</h4>
            <p class="text-muted small">
                Sloty: left / right. Mobile i ramka telefonu: zobacz
                <a href="#clChromePreview">Navbar + pasek tytułu</a> wyżej.
            </p>
            <x-ui.card>
                <x-ui.page-header title="Przykładowy nagłówek">
                    <x-slot name="left">
                        <x-ui.button variant="ghost" action="back">Powrót</x-ui.button>
                    </x-slot>
                    <x-slot name="right">
                        <x-ui.button variant="primary" action="create">Dodaj</x-ui.button>
                    </x-slot>
                </x-ui.page-header>
            </x-ui.card>
        </div>
        <hr>

        {{-- x-ui.input --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.input</h4>
            <p class="text-muted small">Type: text, textarea, select, checkbox, date, email, password, number, file</p>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <x-ui.input type="text" name="test_text" label="Tekst" placeholder="Wpisz tekst" />
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.input type="email" name="test_email" label="Email" placeholder="email@example.com" />
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.input type="date" name="test_date" label="Data" />
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.input type="number" name="test_number" label="Liczba" />
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.input type="textarea" name="test_textarea" label="Textarea" rows="3" />
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.input type="select" name="test_select" label="Select">
                        <option value="">Wybierz...</option>
                        <option value="1">Opcja 1</option>
                        <option value="2">Opcja 2</option>
                    </x-ui.input>
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.input type="checkbox" name="test_checkbox" label="Checkbox" />
                </div>
            </div>
        </div>
        <hr>

        {{-- x-ui.empty-state --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.empty-state</h4>
            <p class="text-muted small">Props: icon, message, inTable, colspan | Slot dla przycisku</p>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <x-ui.card>
                        <x-ui.empty-state icon="inbox" message="Brak danych">
                            <x-ui.button variant="primary" action="create">Dodaj pierwszy element</x-ui.button>
                        </x-ui.empty-state>
                    </x-ui.card>
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.card>
                        <x-ui.empty-state icon="car-front" message="Brak pojazdów" />
                    </x-ui.card>
                </div>
            </div>
        </div>
        <hr>

        {{-- x-ui.alert --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.alert</h4>
            <p class="text-muted small">Varianty: info, success, danger, warning | Props: icon, title, dismissible</p>
            <div class="mb-3">
                <x-ui.alert variant="success" title="Sukces!" dismissible>
                    Operacja zakończona pomyślnie.
                </x-ui.alert>
            </div>
            <div class="mb-3">
                <x-ui.alert variant="danger" title="Błąd!" dismissible>
                    Wystąpił błąd podczas operacji.
                </x-ui.alert>
            </div>
            <div class="mb-3">
                <x-ui.alert variant="warning" title="Ostrzeżenie!" dismissible>
                    Uwaga: Sprawdź wprowadzone dane.
                </x-ui.alert>
            </div>
            <div class="mb-3">
                <x-ui.alert variant="info" title="Informacja" dismissible>
                    To jest komunikat informacyjny.
                </x-ui.alert>
            </div>
        </div>
        <hr>

        {{-- x-ui.table-header --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.table-header</h4>
            <p class="text-muted small">Slot: actions</p>
            <x-ui.card>
                <x-ui.table-header title="Tytuł tabeli" subtitle="Podtytuł">
                    <x-slot name="actions">
                        <x-ui.button variant="ghost" class="btn-sm">Akcja</x-ui.button>
                    </x-slot>
                </x-ui.table-header>
            </x-ui.card>
        </div>
        <hr>

        {{-- x-ui.avatar --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.avatar</h4>
            <p class="text-muted small">Props: imageUrl, initials, size, shape (circle, square, rounded), border</p>
            <div class="d-flex gap-3 align-items-center mb-3">
                <x-ui.avatar initials="JD" size="50px" />
                <x-ui.avatar initials="AB" size="60px" shape="square" />
                <x-ui.avatar initials="CD" size="70px" shape="rounded" />
            </div>
        </div>
        <hr>

        {{-- x-ui.person --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.person</h4>
            <p class="text-muted small">Kompaktowy element z avatarem, imieniem i emailem. Props: user, showEmail, avatarSize, avatarShape, link, nameClass, emailClass</p>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <x-ui.card>
                        <h6 class="mb-3">Bez linku (domyślnie)</h6>
                        @if(auth()->check())
                            <x-ui.person :user="auth()->user()" />
                        @else
                            <x-ui.person :user="(object)['name' => 'Jan Kowalski', 'email' => 'jan.kowalski@example.com']" />
                        @endif
                    </x-ui.card>
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.card>
                        <h6 class="mb-3">Z linkiem</h6>
                        @if(auth()->check())
                            <x-ui.person :user="auth()->user()" :link="true" />
                        @else
                            <x-ui.person :user="(object)['name' => 'Anna Nowak', 'email' => 'anna.nowak@example.com']" />
                            <div class="small text-muted mt-2">(link wymaga zalogowanego usera / modelu Eloquent)</div>
                        @endif
                    </x-ui.card>
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.card>
                        <h6 class="mb-3">Bez emaila</h6>
                        @if(auth()->check())
                            <x-ui.person :user="auth()->user()" :show-email="false" />
                        @else
                            <x-ui.person :user="(object)['name' => 'Piotr Wiśniewski']" :show-email="false" />
                        @endif
                    </x-ui.card>
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.card>
                        <h6 class="mb-3">Mniejszy avatar (32px)</h6>
                        @if(auth()->check())
                            <x-ui.person :user="auth()->user()" avatar-size="32px" />
                        @else
                            <x-ui.person :user="(object)['name' => 'Maria Zielińska', 'email' => 'maria.zielinska@example.com']" avatar-size="32px" />
                        @endif
                    </x-ui.card>
                </div>
            </div>
            <div class="mb-3">
                <x-ui.card>
                    <h6 class="mb-3">W tabeli (przykład użycia)</h6>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Użytkownik</th>
                                    <th>Rola</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>
                                        @if(auth()->check())
                                            <x-ui.person :user="auth()->user()" avatar-size="32px" />
                                        @else
                                            <x-ui.person :user="(object)['name' => 'Jan Kowalski', 'email' => 'jan.kowalski@example.com']" avatar-size="32px" />
                                        @endif
                                    </td>
                                    <td><x-ui.badge variant="info">Admin</x-ui.badge></td>
                                    <td><x-ui.badge variant="success">Aktywny</x-ui.badge></td>
                                </tr>
                                <tr>
                                    <td>
                                        <x-ui.person :user="(object)['name' => 'Anna Nowak', 'email' => 'anna.nowak@example.com']" avatar-size="32px" />
                                    </td>
                                    <td><x-ui.badge variant="accent">Manager</x-ui.badge></td>
                                    <td><x-ui.badge variant="success">Aktywny</x-ui.badge></td>
                                </tr>
                                <tr>
                                    <td>
                                        <x-ui.person :user="(object)['name' => 'Piotr Wiśniewski', 'email' => 'piotr.wisniewski@example.com']" avatar-size="32px" />
                                    </td>
                                    <td><x-ui.badge variant="warning">User</x-ui.badge></td>
                                    <td><x-ui.badge variant="danger">Nieaktywny</x-ui.badge></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </x-ui.card>
            </div>
        </div>
        <hr>

        {{-- weekly-overview assigned row: ocena | uprawnienia + pasek kierownika --}}
        <div class="mb-4">
            <h4 class="fw-semibold">Przypisany pracownik — ocena i uprawnienia</h4>
            <p class="text-muted small">
                Pod nazwą jeden pasek: ocena <code>|</code> uprawnienia (stack ikon jak uczestnicy wyjazdu).
                Kierownik: lewy pasek i tag <code>wo-lead-tag</code>, bez osobnej ramki.
            </p>
            <table class="table align-middle weekly-overview-assigned-table mb-0">
                <tbody>
                    <tr class="wo-assigned-row is-site-lead">
                        <td>
                            <div class="wo-emp">
                                <span class="wo-lead-tag">Kierownik</span>
                                <x-ui.person :user="(object)['name' => 'Magdalena Jaworski']" :show-email="false" avatar-size="40px" />
                                <div class="wo-emp-meta">
                                    <x-ui.rating :score="8.8" />
                                    <span class="wo-emp-meta__rule" aria-hidden="true"></span>
                                    <span class="doc-chip-stack">
                                        <span class="doc-chip" title="Prawo jazdy"><i class="bi bi-car-front"></i></span>
                                        <span class="doc-chip" title="A1"><i class="bi bi-file-earmark-text"></i></span>
                                        <span class="doc-chip" title="Umowa"><i class="bi bi-file-earmark-check"></i></span>
                                    </span>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <tr class="wo-assigned-row">
                        <td>
                            <div class="wo-emp">
                                <x-ui.person :user="(object)['name' => 'Maria Dudek']" :show-email="false" avatar-size="40px" />
                                <div class="wo-emp-meta">
                                    <x-ui.rating :show-empty="true" />
                                    <span class="wo-emp-meta__rule" aria-hidden="true"></span>
                                    <x-planner-document-icons :show-empty="true" stacked />
                                </div>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <hr>

        {{-- x-ui.progress --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.progress</h4>
            <p class="text-muted small">Props: value, max, showLabel, variant (default, success, danger, warning)</p>
            <div class="mb-3">
                <x-ui.progress value="25" max="100" showLabel />
            </div>
            <div class="mb-3">
                <x-ui.progress value="50" max="100" variant="success" showLabel />
            </div>
            <div class="mb-3">
                <x-ui.progress value="75" max="100" variant="warning" showLabel />
            </div>
            <div class="mb-3">
                <x-ui.progress value="90" max="100" variant="danger" showLabel />
            </div>
        </div>
        <hr>

        {{-- x-ui.detail-item --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.detail-item</h4>
            <p class="text-muted small">Props: label, fullWidth</p>
            <x-ui.card>
                <x-ui.detail-list>
                    <x-ui.detail-item label="Nazwa">Wartość 1</x-ui.detail-item>
                    <x-ui.detail-item label="Opis">Wartość 2</x-ui.detail-item>
                    <x-ui.detail-item label="Pełna szerokość" fullWidth>Wartość 3</x-ui.detail-item>
                </x-ui.detail-list>
            </x-ui.card>
        </div>
        <hr>

        {{-- x-ui.detail-list --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.detail-list</h4>
            <p class="text-muted small">Kontener dla x-ui.detail-item</p>
            <x-ui.card>
                <x-ui.detail-list>
                    <x-ui.detail-item label="Pole 1">Wartość 1</x-ui.detail-item>
                    <x-ui.detail-item label="Pole 2">Wartość 2</x-ui.detail-item>
                </x-ui.detail-list>
            </x-ui.card>
        </div>
        <hr>

        {{-- x-ui.image-preview --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.image-preview</h4>
            <p class="text-muted small">Props: inputId, previewId, imgId, currentImage, currentImageUrl, showCurrentImage</p>
            <x-ui.card>
                <x-ui.image-preview />
            </x-ui.card>
        </div>
        <hr>

        {{-- x-ui.errors --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.errors</h4>
            <p class="text-muted small">Wyświetla błędy walidacji</p>
            <x-ui.card>
                <p class="text-muted small">Komponent automatycznie wyświetla błędy z sesji.</p>
            </x-ui.card>
        </div>
        <hr>

        {{-- x-tooltip --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-tooltip</h4>
            <p class="text-muted small">Komponent tooltip z żaróweczką - wyświetla wskazówkę na hover. Props: title (domyślnie "Wskazówka"), text (opcjonalny tekst przed żaróweczką)</p>
            <x-ui.card>
                <p class="mb-3">
                    To jest zwykły tekst, a 
                    <x-tooltip title="Wskazówka" text="tutaj">
                        Żółta żaróweczka = hint. Tooltip wyskakuje tylko na ten fragment tekstu.
                    </x-tooltip>
                    i reszta zdania bez żadnych efektów.
                </p>
                <p class="mb-3">
                    Przykład użycia w badge: 
                    <span class="badge bg-primary">
                        Status 
                        <x-tooltip title="Informacja">
                            Ten badge pokazuje aktualny status przypisania pracownika do projektu.
                        </x-tooltip>
                    </span>
                </p>
                <p class="mb-0">
                    Przykład tylko z żaróweczką (bez tekstu przed): 
                    <x-tooltip title="Szczegóły">
                        To jest przykład użycia komponentu bez tekstu przed żaróweczką - tylko ikona.
                    </x-tooltip>
                </p>
            </x-ui.card>
        </div>
        <hr>

        {{-- x-ui.delete-form --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.delete-form</h4>
            <p class="text-muted small">Props: url, message, buttonClass, buttonVariant, buttonText</p>
            <x-ui.delete-form url="#" message="Czy na pewno chcesz usunąć?" />
        </div>
        <hr>

        {{-- x-ui.navbar --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.navbar</h4>
            <p class="text-muted small">
                Stary komponent katalogowy. Realny pasek aplikacji + mobile:
                <a href="#clChromePreview">Navbar + pasek tytułu</a>.
            </p>
            <x-ui.card>
                <x-ui.navbar brand="Stocznia PRO" brandUrl="#">
                    <x-ui.button variant="ghost" class="text-white">Menu 1</x-ui.button>
                    <x-ui.button variant="ghost" class="text-white">Menu 2</x-ui.button>
                </x-ui.navbar>
            </x-ui.card>
        </div>
        <hr>

        <h3 class="mb-4 mt-5">Komponenty luzem</h3>

        {{-- action-buttons --}}
        <div class="mb-4">
            <h4 class="fw-semibold">action-buttons</h4>
            <p class="text-muted small">Props: viewRoute, editRoute, deleteRoute, deleteMessage, size, resource</p>
            <x-action-buttons
                viewRoute="#"
                editRoute="#"
                deleteRoute="#"
                deleteMessage="Czy na pewno chcesz usunąć?"
            />
        </div>
        <hr>

        {{-- x-ui.action-buttons --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.action-buttons</h4>
            <p class="text-muted small">Props: viewRoute, editRoute, deleteRoute, deleteMessage, size, gap, class | Slot dla custom przycisków</p>
            <div class="mb-3">
                <x-ui.action-buttons
                    viewRoute="#"
                    editRoute="#"
                    deleteRoute="#"
                    deleteMessage="Czy na pewno chcesz usunąć?"
                />
            </div>
            <div class="mb-3">
                <x-ui.action-buttons>
                    <x-ui.button variant="primary" class="btn-sm">Custom 1</x-ui.button>
                    <x-ui.button variant="ghost" class="btn-sm">Custom 2</x-ui.button>
                </x-ui.action-buttons>
            </div>
        </div>
        <hr>

        <h3 class="mb-4 mt-5">Klasy Bootstrap przepisane w app.css</h3>

        {{-- Karty --}}
        <div class="mb-4">
            <h4 class="fw-semibold">.card, .card-body, .card-header</h4>
            <p class="text-muted small">Glassmorphism z backdrop-filter</p>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Nagłówek karty</h5>
                        </div>
                        <div class="card-body">
                            <p class="mb-0">To jest zawartość karty z przepisanymi stylami.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="card">
                        <div class="card-body">
                            <p class="mb-0">Karta bez nagłówka.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <hr>

        {{-- Przyciski --}}
        <div class="mb-4">
            <h4 class="fw-semibold">.btn, .btn-primary, .btn-outline-secondary, .btn-danger, .btn-warning, .btn-success</h4>
            <p class="text-muted small">Przepisane z gradientami i efektami hover</p>
            <div class="d-flex gap-2 flex-wrap mb-3">
                <button class="btn btn-primary">Primary</button>
                <button class="btn btn-outline-secondary">Ghost</button>
                <button class="btn btn-danger">Danger</button>
                <button class="btn btn-warning">Warning</button>
                <button class="btn btn-success">Success</button>
            </div>
        </div>
        <hr>

        {{-- Formularze --}}
        <div class="mb-4">
            <h4 class="fw-semibold">.form-control, .form-select, .form-label</h4>
            <p class="text-muted small">Przepisane z dark theme</p>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Input</label>
                    <input type="text" class="form-control" placeholder="Wpisz tekst">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Select</label>
                    <select class="form-select">
                        <option>Opcja 1</option>
                        <option>Opcja 2</option>
                    </select>
                </div>
            </div>
        </div>
        <hr>

        {{-- Badge --}}
        <div class="mb-4">
            <h4 class="fw-semibold">.badge, .badge-success, .badge-danger, .badge-info, .badge-warning, .badge-accent</h4>
            <p class="text-muted small">Przepisane z przezroczystym tłem</p>
            <div class="d-flex gap-2 flex-wrap mb-3">
                <span class="badge badge-success">Success</span>
                <span class="badge badge-danger">Danger</span>
                <span class="badge badge-info">Info</span>
                <span class="badge badge-warning">Warning</span>
                <span class="badge badge-accent">Accent</span>
            </div>
        </div>
        <hr>

        {{-- Tabela --}}
        <div class="mb-4">
            <h4 class="fw-semibold">.table, .table thead th, .table tbody tr, .table td</h4>
            <p class="text-muted small">Przepisane z odstępami między wierszami</p>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Kolumna 1</th>
                            <th>Kolumna 2</th>
                            <th>Kolumna 3</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Wiersz 1</td>
                            <td>Dane</td>
                            <td>Info</td>
                        </tr>
                        <tr>
                            <td>Wiersz 2</td>
                            <td>Dane</td>
                            <td>Info</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <hr>

        {{-- Alerty --}}
        <div class="mb-4">
            <h4 class="fw-semibold">.alert, .alert-success, .alert-danger, .alert-warning, .alert-info</h4>
            <p class="text-muted small">Przepisane z border-left</p>
            <div class="mb-3">
                <div class="alert alert-success">Sukces!</div>
            </div>
            <div class="mb-3">
                <div class="alert alert-danger">Błąd!</div>
            </div>
            <div class="mb-3">
                <div class="alert alert-warning">Ostrzeżenie!</div>
            </div>
            <div class="mb-3">
                <div class="alert alert-info">Informacja</div>
            </div>
        </div>
        <hr>

        {{-- Progress --}}
        <div class="mb-4">
            <h4 class="fw-semibold">.progress-ui, .progress-bar-ui</h4>
            <p class="text-muted small">Własne klasy dla progress bar</p>
            <div class="progress-ui mb-3">
                <div class="progress-bar-ui" style="width: 50%;"></div>
            </div>
        </div>
        <hr>

        {{-- Utility classes --}}
        <div class="mb-4">
            <h4 class="fw-semibold">Klasy utility: .text-primary, .text-accent, .text-muted, .text-success, .text-warning, .text-danger</h4>
            <p class="text-muted small">Przepisane kolory tekstu</p>
            <div class="d-flex gap-3 flex-wrap mb-3">
                <span class="text-primary">Primary</span>
                <span class="text-accent">Accent</span>
                <span class="text-muted">Muted</span>
                <span class="text-success">Success</span>
                <span class="text-warning">Warning</span>
                <span class="text-danger">Danger</span>
            </div>
        </div>
        <hr>

        {{-- Background classes --}}
        <div class="mb-4">
            <h4 class="fw-semibold">Klasy tła: .bg-white, .bg-light, .bg-body</h4>
            <p class="text-muted small">Przepisane na dark theme</p>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <div class="bg-white p-3 rounded">.bg-white</div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="bg-light p-3 rounded">.bg-light</div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="bg-body p-3 rounded border">.bg-body</div>
                </div>
            </div>
        </div>
        <hr>

        {{-- Border classes --}}
        <div class="mb-4">
            <h4 class="fw-semibold">Klasy border: .border, .border-top, .border-bottom, .border-start, .border-end</h4>
            <p class="text-muted small">Przepisane z glass-border</p>
            <div class="row">
                <div class="col-md-3 mb-3">
                    <div class="p-3 border">.border</div>
                </div>
                <div class="col-md-3 mb-3">
                    <div class="p-3 border-top">.border-top</div>
                </div>
                <div class="col-md-3 mb-3">
                    <div class="p-3 border-bottom">.border-bottom</div>
                </div>
                <div class="col-md-3 mb-3">
                    <div class="p-3 border-start">.border-start</div>
                </div>
            </div>
        </div>
        <hr>

        {{-- Avatar --}}
        <div class="mb-4">
            <h4 class="fw-semibold">.avatar-ui</h4>
            <p class="text-muted small">Własna klasa dla avatarów</p>
            <div class="d-flex gap-3 align-items-center mb-3">
                <div class="avatar-ui">JD</div>
                <div class="avatar-ui">AB</div>
                <div class="avatar-ui">CD</div>
            </div>
        </div>
        <hr>

        {{-- Paginacja --}}
        <div class="mb-4">
            <h4 class="fw-semibold">.pagination, .page-link</h4>
            <p class="text-muted small">Przepisana paginacja z info o rekordach</p>
            <nav class="d-flex align-items-center justify-content-between">
                <div>
                    <p class="small text-muted mb-0">
                        Pokazano <span class="fw-semibold">1</span> do <span class="fw-semibold">10</span> z <span class="fw-semibold">25</span> wyników
                    </p>
                </div>
                <div>
                    <ul class="pagination mb-0">
                        <li class="page-item disabled"><span class="page-link"><i class="bi bi-chevron-left" style="font-size: 0.75rem;"></i></span></li>
                        <li class="page-item active"><span class="page-link">1</span></li>
                        <li class="page-item"><a class="page-link" href="#">2</a></li>
                        <li class="page-item"><a class="page-link" href="#">3</a></li>
                        <li class="page-item"><a class="page-link" href="#"><i class="bi bi-chevron-right" style="font-size: 0.75rem;"></i></a></li>
                    </ul>
                </div>
            </nav>
        </div>
        <hr>

        <h3 class="mb-4 mt-5">Layout - Podział kontenera na kolumny</h3>

        {{-- 2 kolumny --}}
        <div class="mb-4">
            <h4 class="fw-semibold">Podział na 2 kolumny (col-md-6)</h4>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <x-ui.card>
                        <h5>Lewa kolumna</h5>
                        <p class="mb-0">Zawartość lewej kolumny</p>
                    </x-ui.card>
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.card>
                        <h5>Prawa kolumna</h5>
                        <p class="mb-0">Zawartość prawej kolumny</p>
                    </x-ui.card>
                </div>
            </div>
        </div>
        <hr>

        {{-- 3 kolumny --}}
        <div class="mb-4">
            <h4 class="fw-semibold">Podział na 3 kolumny (col-md-4)</h4>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <x-ui.card>
                        <h5>Kolumna 1</h5>
                        <p class="mb-0">Zawartość kolumny 1</p>
                    </x-ui.card>
                </div>
                <div class="col-md-4 mb-3">
                    <x-ui.card>
                        <h5>Kolumna 2</h5>
                        <p class="mb-0">Zawartość kolumny 2</p>
                    </x-ui.card>
                </div>
                <div class="col-md-4 mb-3">
                    <x-ui.card>
                        <h5>Kolumna 3</h5>
                        <p class="mb-0">Zawartość kolumny 3</p>
                    </x-ui.card>
                </div>
            </div>
        </div>
        <hr>

        {{-- Nierówny podział --}}
        <div class="mb-4">
            <h4 class="fw-semibold">Nierówny podział (col-md-8 + col-md-4)</h4>
            <div class="row">
                <div class="col-md-8 mb-3">
                    <x-ui.card>
                        <h5>Główna kolumna (8/12)</h5>
                        <p class="mb-0">Szersza kolumna główna</p>
                    </x-ui.card>
                </div>
                <div class="col-md-4 mb-3">
                    <x-ui.card>
                        <h5>Boczna kolumna (4/12)</h5>
                        <p class="mb-0">Węższa kolumna boczna</p>
                    </x-ui.card>
                </div>
            </div>
        </div>
        <hr>

        {{-- Zagnieżdżanie --}}
        <div class="mb-4">
            <h4 class="fw-semibold">Zagnieżdżanie (zazębianie) - Przykład 1</h4>
            <p class="text-muted small">Karta z wewnętrznym podziałem na kolumny</p>
            <x-ui.card>
                <h5 class="mb-3">Główna karta</h5>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <x-ui.card variant="hover">
                            <h6>Zagnieżdżona karta 1</h6>
                            <p class="mb-0 small">Karta wewnątrz karty</p>
                        </x-ui.card>
                    </div>
                    <div class="col-md-6 mb-3">
                        <x-ui.card variant="hover">
                            <h6>Zagnieżdżona karta 2</h6>
                            <p class="mb-0 small">Karta wewnątrz karty</p>
                        </x-ui.card>
                    </div>
                </div>
            </x-ui.card>
        </div>
        <hr>

        {{-- Zagnieżdżanie 2 --}}
        <div class="mb-4">
            <h4 class="fw-semibold">Zagnieżdżanie (zazębianie) - Przykład 2</h4>
            <p class="text-muted small">Komponenty wewnątrz kart z podziałem</p>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <x-ui.card>
                        <h5 class="mb-3">Karta z komponentami</h5>
                        <div class="mb-3">
                            <x-ui.input type="text" name="nested1" label="Input w karcie" />
                        </div>
                        <div class="mb-3">
                            <x-ui.badge variant="info">Badge w karcie</x-ui.badge>
                        </div>
                        <x-ui.button variant="primary" class="btn-sm">Przycisk w karcie</x-ui.button>
                    </x-ui.card>
                </div>
                <div class="col-md-6 mb-3">
                    <x-ui.card>
                        <h5 class="mb-3">Karta z tabelą</h5>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Nazwa</th>
                                        <th>Wartość</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>Pole 1</td>
                                        <td>Wartość 1</td>
                                    </tr>
                                    <tr>
                                        <td>Pole 2</td>
                                        <td>Wartość 2</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </x-ui.card>
                </div>
            </div>
        </div>
        <hr>

        {{-- Zagnieżdżanie 3 --}}
        <div class="mb-4">
            <h4 class="fw-semibold">Zagnieżdżanie (zazębianie) - Przykład 3</h4>
            <p class="text-muted small">Kompleksowy layout z wieloma poziomami</p>
            <x-ui.card>
                <h5 class="mb-4">Główna sekcja</h5>
                <div class="row">
                    <div class="col-md-8 mb-3">
                        <x-ui.card variant="hover">
                            <h6 class="mb-3">Sekcja główna</h6>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <x-ui.input type="text" name="nested2" label="Pole 1" />
                                </div>
                                <div class="col-md-6 mb-3">
                                    <x-ui.input type="text" name="nested3" label="Pole 2" />
                                </div>
                            </div>
                            <x-ui.button variant="primary" class="btn-sm">Akcja</x-ui.button>
                        </x-ui.card>
                    </div>
                    <div class="col-md-4 mb-3">
                        <x-ui.card variant="hover">
                            <h6 class="mb-3">Panel boczny</h6>
                            <div class="mb-3">
                                <x-ui.badge variant="success">Status</x-ui.badge>
                            </div>
                            <div class="mb-3">
                                <x-ui.progress value="75" max="100" showLabel />
                            </div>
                            <x-ui.empty-state icon="info-circle" message="Brak dodatkowych danych" />
                        </x-ui.card>
                    </div>
                </div>
            </x-ui.card>
        </div>
        <hr>

    </div>

    <div class="ui-tooltip">
        <i class="bi bi-info-circle ui-tooltip-icon"></i>
    
        <span style="position:relative; cursor:help; text-decoration:underline dotted; text-underline-offset:3px;">
            Najedź tutaj
            <span style="
                position:absolute;
                top:130%;
                left:50%;
                transform:translateX(-50%);
                min-width:220px;
                background:rgba(20,20,20,0.9);
                color:#fff;
                padding:10px 14px;
                border-radius:10px;
                box-shadow:0 10px 30px rgba(0,0,0,.35);
                font-size:13px;
                line-height:1.4;
                opacity:0;
                pointer-events:none;
                transition:opacity .15s ease, transform .15s ease;
                z-index:999;
            ">
                <span style="display:flex; gap:8px; align-items:flex-start;">
                    <i class="bi bi-info-circle" style="color:#3b82f6; margin-top:2px;"></i>
                    <span>
                        To jest wskazówka wyświetlana po najechaniu na tekst.
                    </span>
                </span>
            </span>
        </span>
        
        <style>
        span:hover > span {
            opacity:1;
            transform:translateX(-50%) translateY(4px);
        }
        </style>

        {{-- x-ui.cal --}}
        <div class="mb-4">
            <h4 class="fw-semibold">x-ui.cal</h4>
            <p class="text-muted small">Komponent kalendarza miesięcznego w ciemnym stylu. Props: startDate, days, availability, selectedStartDate, selectedEndDate, onDateClick</p>
            <div class="row">
                <div class="col-12 mb-3">
                    @php
                        $startDate = \Carbon\Carbon::now();
                        $availability = [];
                        for ($i = 0; $i < 30; $i++) {
                            $date = $startDate->copy()->addDays($i);
                            $dateKey = $date->format('Y-m-d');
                            // Przykładowe dane - dostępne w dni powszednie, niedostępne w weekendy
                            $availability[$dateKey] = [
                                'can_assign' => !$date->isWeekend(),
                                'reason' => $date->isWeekend() ? 'Weekend' : null,
                            ];
                        }
                    @endphp
                    <x-ui.cal 
                        :startDate="$startDate"
                        :days="30"
                        :availability="$availability"
                    />
                </div>
            </div>
            <div class="row">
                <div class="col-12 mb-3">
                    <p class="text-muted small mb-2">Przykład z wybranym zakresem dat:</p>
                    @php
                        $startDate2 = \Carbon\Carbon::now();
                        $availability2 = [];
                        for ($i = 0; $i < 30; $i++) {
                            $date = $startDate2->copy()->addDays($i);
                            $dateKey = $date->format('Y-m-d');
                            $availability2[$dateKey] = [
                                'can_assign' => !$date->isWeekend(),
                                'reason' => $date->isWeekend() ? 'Weekend' : null,
                            ];
                        }
                        $selectedStart = $startDate2->copy()->addDays(5);
                        $selectedEnd = $startDate2->copy()->addDays(10);
                    @endphp
                    <x-ui.cal 
                        :startDate="$startDate2"
                        :days="30"
                        :availability="$availability2"
                        :selectedStartDate="$selectedStart->format('Y-m-d')"
                        :selectedEndDate="$selectedEnd->format('Y-m-d')"
                    />
                </div>
            </div>
        </div>
        <hr>

    </div>

    {{-- Tu tylko na potrzeby podglądu — w aplikacji siedzi w layoucie gościa. --}}
    <x-boot-screen />

</x-app-layout>
