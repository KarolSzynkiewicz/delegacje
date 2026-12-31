<x-ui.card>
    <style>
        .ol-flow { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(16rem, 0.9fr); gap: 1.1rem; align-items: start; }
        .ol-flow__title { font-size: 1.05rem; font-weight: 650; margin: 0 0 .35rem; }
        .ol-flow__lead { color: var(--text-muted); font-size: .86rem; margin: 0 0 1rem; max-width: 46rem; }
        .ol-step { position: relative; border: 1px solid var(--glass-border); border-radius: 16px; padding: .9rem 1rem 1rem; background: rgba(8, 12, 22, 0.35); }
        .ol-step__head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: .8rem; }
        .ol-step__name { display: flex; align-items: center; gap: .55rem; font-size: .92rem; font-weight: 600; }
        .ol-step__num { width: 1.45rem; height: 1.45rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: .75rem; background: rgba(148, 163, 184, 0.16); color: #e2e8f0; }
        .ol-step__x { border: 0; background: transparent; color: var(--text-muted); font-size: 1.15rem; line-height: 1; padding: .1rem .25rem; }
        .ol-step__x:hover { color: #f8fafc; }
        .ol-step__roles { display: flex; flex-wrap: wrap; align-items: center; gap: .55rem; }
        .ol-chip-wrap { position: relative; }
        .ol-chip { display: flex; align-items: center; gap: .65rem; min-width: 13.5rem; max-width: 100%; padding: .55rem .7rem; border-radius: 12px; border: 1px solid rgba(148, 163, 184, 0.22); background: rgba(15, 23, 42, 0.72); color: inherit; text-align: left; }
        .ol-chip.is-open { border-color: rgba(168, 85, 247, 0.85); box-shadow: 0 0 0 1px rgba(168, 85, 247, 0.35); }
        .ol-chip__code { min-width: 2rem; height: 2rem; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; font-size: .68rem; font-weight: 700; letter-spacing: .02em; }
        .ol-chip__code--blue { background: rgba(59, 130, 246, 0.18); color: #93c5fd; }
        .ol-chip__code--violet { background: rgba(168, 85, 247, 0.2); color: #d8b4fe; }
        .ol-chip__code--gold { background: rgba(245, 158, 11, 0.18); color: #fbbf24; }
        .ol-chip__text { display: flex; flex-direction: column; min-width: 0; flex: 1; }
        .ol-chip__label { font-size: .86rem; font-weight: 600; line-height: 1.2; }
        .ol-chip__sub { font-size: .72rem; color: var(--text-muted); }
        .ol-chip__caret { color: var(--text-muted); font-size: .75rem; }
        .ol-chip__remove { border: 0; background: transparent; color: var(--text-muted); padding: 0 .15rem; }
        .ol-or { display: inline-flex; align-items: center; justify-content: center; min-width: 2.3rem; height: 1.45rem; padding: 0 .45rem; border-radius: 999px; background: rgba(245, 158, 11, 0.16); color: #fbbf24; font-size: .68rem; font-weight: 700; letter-spacing: .04em; }
        .ol-add-or { border: 1px dashed rgba(148, 163, 184, 0.35); background: transparent; color: var(--text-muted); border-radius: 10px; padding: .45rem .7rem; font-size: .82rem; }
        .ol-add-or:hover { color: #e2e8f0; border-color: rgba(168, 85, 247, 0.55); }
        .ol-menu { position: absolute; z-index: 20; top: calc(100% + .4rem); left: 0; width: min(22rem, 78vw); padding: .55rem; border-radius: 14px; border: 1px solid var(--glass-border); background: rgba(10, 14, 26, 0.96); box-shadow: 0 18px 40px rgba(0, 0, 0, 0.45); }
        .ol-menu__group { padding: .35rem .55rem .2rem; color: var(--text-muted); font-size: .68rem; letter-spacing: .08em; text-transform: uppercase; }
        .ol-menu__item { width: 100%; display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; border: 0; background: transparent; color: inherit; text-align: left; border-radius: 10px; padding: .55rem .6rem; }
        .ol-menu__item:hover, .ol-menu__item.is-active { background: rgba(168, 85, 247, 0.16); }
        .ol-menu__hint { color: var(--text-muted); font-size: .74rem; white-space: nowrap; flex-shrink: 0; }
        .ol-and { display: flex; align-items: center; gap: .55rem; padding: .55rem 0 .55rem .35rem; color: var(--text-muted); font-size: .8rem; }
        .ol-and__badge { width: 1.35rem; height: 1.35rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; background: rgba(34, 197, 94, 0.16); color: #86efac; font-size: .72rem; font-weight: 700; }
        .ol-dept { margin-top: .7rem; max-width: 22rem; }
        .ol-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .55rem; margin-top: .9rem; }
        .ol-preview { border: 1px solid var(--glass-border); border-radius: 16px; padding: 1rem; background: rgba(8, 12, 22, 0.35); }
        .ol-preview h4 { font-size: .95rem; margin: 0 0 .15rem; }
        .ol-preview__lead { color: var(--text-muted); font-size: .78rem; margin: 0 0 .85rem; }
        .ol-preview__step { border: 1px solid rgba(148, 163, 184, 0.14); border-radius: 12px; padding: .7rem .75rem; margin-bottom: .45rem; }
        .ol-preview__kicker { color: var(--text-muted); font-size: .68rem; letter-spacing: .06em; text-transform: uppercase; margin-bottom: .4rem; }
        .ol-preview__person { display: flex; align-items: center; gap: .45rem; font-size: .84rem; margin: .2rem 0; }
        .ol-preview__dot { width: .45rem; height: .45rem; border-radius: 999px; background: #a855f7; }
        .ol-preview__note { color: #fbbf24; font-size: .75rem; margin: .4rem 0 0; }
        .ol-preview__arrow { text-align: center; color: var(--text-muted); font-size: .8rem; margin: .15rem 0 .4rem; }
        .ol-preview__sum { font-size: .84rem; font-weight: 600; margin: .7rem 0 .35rem; }
        .ol-preview__foot { color: var(--text-muted); font-size: .75rem; margin: 0; }
        .ol-docs {
            position: relative;
            overflow: hidden;
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            padding: 1.25rem 1.2rem 1.35rem;
            background:
                radial-gradient(120% 80% at 100% 0%, rgba(168, 85, 247, 0.16), transparent 52%),
                radial-gradient(90% 70% at 0% 100%, rgba(59, 130, 246, 0.14), transparent 48%),
                rgba(8, 12, 22, 0.5);
        }
        .ol-docs__top { display: flex; justify-content: space-between; align-items: flex-start; gap: .85rem; margin-bottom: 1.15rem; }
        .ol-docs__kicker { display: block; color: var(--text-muted); font-size: .7rem; letter-spacing: .1em; text-transform: uppercase; margin-bottom: .3rem; }
        .ol-docs__title { font-size: clamp(1.25rem, 2.2vw, 1.7rem); font-weight: 700; margin: 0 0 .55rem; letter-spacing: -.02em; }
        .ol-docs__lead { color: var(--text-muted); font-size: .92rem; line-height: 1.65; margin: 0; max-width: 46rem; }
        .ol-docs__section { margin-top: 1.25rem; }
        .ol-docs__heading { font-size: .98rem; font-weight: 650; margin: 0 0 .7rem; }
        .ol-docs__grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .7rem; }
        .ol-docs__grid--roles { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .ol-docs__card {
            border: 1px solid rgba(148, 163, 184, 0.16);
            border-radius: 16px;
            padding: .9rem .95rem 1rem;
            background: rgba(13, 18, 30, 0.42);
        }
        .ol-docs__badge {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 2.1rem; height: 1.55rem; padding: 0 .55rem; border-radius: 999px;
            font-size: .68rem; font-weight: 700; letter-spacing: .04em; margin-bottom: .55rem;
        }
        .ol-docs__badge--and { background: rgba(34, 197, 94, 0.16); color: #86efac; }
        .ol-docs__badge--or { background: rgba(245, 158, 11, 0.16); color: #fbbf24; }
        .ol-docs__badge--violet { background: rgba(168, 85, 247, 0.18); color: #d8b4fe; }
        .ol-docs__badge--blue { background: rgba(59, 130, 246, 0.18); color: #93c5fd; }
        .ol-docs__badge--gold { background: rgba(245, 158, 11, 0.18); color: #fbbf24; }
        .ol-docs__card h4 { font-size: .9rem; font-weight: 650; margin: 0 0 .35rem; }
        .ol-docs__card p { color: var(--text-muted); font-size: .82rem; line-height: 1.55; margin: 0; }
        .ol-docs__notes { display: grid; gap: .55rem; }
        .ol-docs__note {
            display: grid; grid-template-columns: auto 1fr; gap: .7rem; align-items: start;
            border: 1px solid rgba(148, 163, 184, 0.14); border-radius: 14px;
            padding: .75rem .85rem; background: rgba(13, 18, 30, 0.35);
        }
        .ol-docs__note i { color: #93c5fd; margin-top: .15rem; }
        .ol-docs__note strong { display: block; font-size: .86rem; margin-bottom: .15rem; }
        .ol-docs__note span { color: var(--text-muted); font-size: .82rem; line-height: 1.5; }
        .ol-docs__example {
            margin-top: 1.25rem; border-radius: 16px; padding: 1rem 1.05rem 1.1rem;
            border: 1px solid rgba(59, 130, 246, 0.28);
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.12), rgba(168, 85, 247, 0.12));
        }
        .ol-docs__flow { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem .55rem; margin-top: .75rem; }
        .ol-docs__pill {
            display: inline-flex; align-items: center; gap: .35rem;
            padding: .42rem .8rem; border-radius: 999px;
            background: rgba(15, 23, 42, 0.72); border: 1px solid var(--glass-border);
            font-size: .8rem; font-weight: 600;
        }
        .ol-docs__pill--done { border-color: rgba(34, 197, 94, 0.35); color: #86efac; }
        .ol-docs__arrow { color: var(--text-muted); font-size: .85rem; }
        @media (max-width: 991.98px) {
            .ol-flow { grid-template-columns: 1fr; }
            .ol-docs__grid, .ol-docs__grid--roles { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 575.98px) {
            .ol-docs__grid, .ol-docs__grid--roles { grid-template-columns: 1fr; }
            .ol-docs__flow { flex-direction: column; align-items: flex-start; }
            .ol-docs__arrow { transform: rotate(90deg); margin-left: .7rem; }
        }
    </style>

    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-2">
        <div>
            <h3 class="ol-flow__title">Polityka zatwierdzania urlopów</h3>
            <p class="ol-flow__lead mb-0">
                Ułóż przepływ: kroki łączysz przez <strong>I</strong> (wszyscy po kolei), a w kroku możesz dodać kilka osób przez <strong>lub</strong> (wystarczy jedna).
                Każdy zatwierdzający dostaje własną kartę wniosku.
            </p>
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="toggleDocs">
            Jak to działa
        </button>
    </div>

    @if($showDocs)
        <div class="ol-docs cl-reveal mb-3" x-data x-init="$nextTick(() => window.clRevealScan?.($el))">
            <div class="ol-docs__top">
                <div>
                    <span class="ol-docs__kicker">Ścieżka urlopu</span>
                    <h3 class="ol-docs__title">Jak zatwierdzany jest urlop?</h3>
                    <p class="ol-docs__lead">
                        Po złożeniu wniosku odpowiednie osoby dostają go do akceptacji. Jeśli ktokolwiek go odrzuci, wniosek się kończy odmową.
                        Urlop zatwierdzony jest po ostatniej akceptacji, aktywne wnioski blokują limit dni urlopowych do czasu rozpatrzenia.
                    </p>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="toggleDocs">Zamknij</button>
            </div>

            <section class="ol-docs__section">
                <h4 class="ol-docs__heading">Kolejność akceptacji</h4>
                <div class="ol-docs__grid" data-cl-reveal-items>
                    <article class="ol-docs__card">
                        <span class="ol-docs__badge ol-docs__badge--and">I</span>
                        <h4>Jeden po drugim</h4>
                        <p>Kroki zatwierdzenia wykonywane są „jeden po drugim”. Osoba występująca w następnym kroku otrzyma wniosek dopiero, gdy poprzedni krok jest zakończony powodzeniem.</p>
                    </article>
                    <article class="ol-docs__card">
                        <span class="ol-docs__badge ol-docs__badge--or">LUB</span>
                        <h4>Wystarczy jedna osoba</h4>
                        <p>Kilka osób zatwierdzających w ramach jednego kroku oznacza „wystarczy jedna osoba”. Wszyscy dostają wniosek naraz, a gdy ktoś podejmie decyzję, pozostali nie muszą już nic robić. Stąd łącznik „lub”.</p>
                    </article>
                </div>
            </section>

            <section class="ol-docs__section">
                <h4 class="ol-docs__heading">Kto może zatwierdzać?</h4>
                <div class="ol-docs__grid ol-docs__grid--roles" data-cl-reveal-items>
                    <article class="ol-docs__card">
                        <span class="ol-docs__badge ol-docs__badge--violet">BP</span>
                        <h4>Bezpośredni przełożony</h4>
                        <p>Czyli kierownik danego działu. Jeśli go nie ma, wniosek trafia poziom wyżej.</p>
                    </article>
                    <article class="ol-docs__card">
                        <span class="ol-docs__badge ol-docs__badge--blue">KD</span>
                        <h4>Kierownik wybranego działu</h4>
                        <p>Konkretny, wskazany kierownik, np. działu HR.</p>
                    </article>
                    <article class="ol-docs__card">
                        <span class="ol-docs__badge ol-docs__badge--gold">CEO</span>
                        <h4>CEO</h4>
                        <p>Prezes firmy.</p>
                    </article>
                </div>
            </section>

            <section class="ol-docs__section">
                <h4 class="ol-docs__heading">Sytuacje szczególne</h4>
                <div class="ol-docs__notes" data-cl-reveal-items>
                    <div class="ol-docs__note">
                        <i class="bi bi-person-check"></i>
                        <div>
                            <strong>Jesteś kierownikiem?</strong>
                            <span>Nie zatwierdzasz własnego urlopu. Przy opcji „Bezpośredni przełożony” robi to kierownik poziom wyżej, a przy „Kierownik wybranego działu” (jeśli to Ty) robi to CEO.</span>
                        </div>
                    </div>
                    <div class="ol-docs__note">
                        <i class="bi bi-diagram-3"></i>
                        <div>
                            <strong>Nie ma odpowiedniego kierownika albo nie masz działu?</strong>
                            <span>Wniosek trafia do CEO.</span>
                        </div>
                    </div>
                    <div class="ol-docs__note">
                        <i class="bi bi-lightning-charge"></i>
                        <div>
                            <strong>Urlop CEO</strong>
                            <span>Zatwierdza się automatycznie.</span>
                        </div>
                    </div>
                    <div class="ol-docs__note">
                        <i class="bi bi-people"></i>
                        <div>
                            <strong>Ta sama osoba w kilku krokach?</strong>
                            <span>Dostaje wniosek tylko raz.</span>
                        </div>
                    </div>
                </div>
            </section>

            <section class="ol-docs__example cl-reveal">
                <span class="ol-docs__kicker">Przykład (obecne ustawienie)</span>
                <div class="ol-docs__flow">
                    <span class="ol-docs__pill">Składasz wniosek</span>
                    <span class="ol-docs__arrow">→</span>
                    <span class="ol-docs__pill">akceptuje go Twój przełożony</span>
                    <span class="ol-docs__arrow">→</span>
                    <span class="ol-docs__pill">akceptuje go CEO</span>
                    <span class="ol-docs__arrow">→</span>
                    <span class="ol-docs__pill ol-docs__pill--done">urlop zatwierdzony ✅</span>
                </div>
            </section>
        </div>
    @endif

    @foreach($orgWarnings as $warning)
        <x-ui.alert variant="warning" class="mb-3">{{ $warning }}</x-ui.alert>
    @endforeach
    @error('steps')
        <x-ui.alert variant="danger" class="mb-3">{{ $message }}</x-ui.alert>
    @enderror

    <div class="ol-flow">
        <div>
            @foreach($steps as $stepIndex => $step)
                @if($stepIndex > 0)
                    <div class="ol-and">
                        <span class="ol-and__badge">I</span>
                        <span>po zatwierdzeniu kroku {{ $stepIndex }} wniosek trafia dalej</span>
                    </div>
                @endif

                <div class="ol-step" wire:key="leave-step-{{ $stepIndex }}">
                    <div class="ol-step__head">
                        <div class="ol-step__name">
                            <span class="ol-step__num">{{ $stepIndex + 1 }}</span>
                            <span>Krok {{ $stepIndex + 1 }} · Kto zatwierdza</span>
                        </div>
                        @if(count($steps) > 1)
                            <button type="button" class="ol-step__x" wire:click="removeStep({{ $stepIndex }})" aria-label="Usuń krok {{ $stepIndex + 1 }}">×</button>
                        @endif
                    </div>

                    <div class="ol-step__roles">
                        @foreach($step['roles'] as $roleIndex => $role)
                            @php
                                $roleEnum = \App\Enums\OfficeLeaveApproverRole::tryFrom($role['type'] ?? '');
                                $menuKey = $stepIndex.'-'.$roleIndex;
                                $departmentName = null;
                                if (($role['type'] ?? '') === 'department_head' && ! empty($role['department_id'])) {
                                    $departmentName = optional($departments->firstWhere('id', (int) $role['department_id']))->name;
                                }
                            @endphp
                            @if($roleIndex > 0)
                                <span class="ol-or">LUB</span>
                            @endif
                            <div class="ol-chip-wrap" wire:key="leave-step-{{ $stepIndex }}-role-{{ $roleIndex }}" @if($openMenu === $menuKey) x-data @click.outside="$wire.closeMenu()" @endif>
                                <div class="d-flex align-items-center gap-1">
                                    <button
                                        type="button"
                                        class="ol-chip {{ $openMenu === $menuKey ? 'is-open' : '' }}"
                                        wire:click="toggleMenu({{ $stepIndex }}, {{ $roleIndex }})"
                                    >
                                        <span class="ol-chip__code ol-chip__code--{{ $roleEnum?->tone() ?? 'blue' }}">{{ $roleEnum?->code() ?? '?' }}</span>
                                        <span class="ol-chip__text">
                                            <span class="ol-chip__label">{{ $roleEnum?->label() ?? 'Wybierz rolę' }}</span>
                                            <span class="ol-chip__sub">{{ $departmentName ?: ($roleEnum?->subtitle() ?? '') }}</span>
                                        </span>
                                        <span class="ol-chip__caret">▾</span>
                                    </button>
                                    @if(count($step['roles']) > 1)
                                        <button type="button" class="ol-chip__remove" wire:click="removeAlternative({{ $stepIndex }}, {{ $roleIndex }})" aria-label="Usuń tę osobę z kroku">×</button>
                                    @endif
                                </div>

                                @if($openMenu === $menuKey)
                                    <div class="ol-menu" role="listbox">
                                        @foreach($roleGroups as $group)
                                            <div class="ol-menu__group">{{ $group['group'] }}</div>
                                            @foreach($group['roles'] as $option)
                                                <button
                                                    type="button"
                                                    class="ol-menu__item {{ ($role['type'] ?? '') === $option->value ? 'is-active' : '' }}"
                                                    wire:click="chooseRole({{ $stepIndex }}, {{ $roleIndex }}, '{{ $option->value }}')"
                                                >
                                                    <span>{{ $option->label() }}</span>
                                                    <span class="ol-menu__hint">{{ $option->subtitle() }}</span>
                                                </button>
                                            @endforeach
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach

                        <button type="button" class="ol-add-or" wire:click="addAlternative({{ $stepIndex }})">+ lub</button>
                    </div>

                    @foreach($step['roles'] as $roleIndex => $role)
                        @if(($role['type'] ?? '') === 'department_head')
                            <div class="ol-dept">
                                <label class="form-label small mb-1" for="ol-dept-{{ $stepIndex }}-{{ $roleIndex }}">Dział</label>
                                <select
                                    id="ol-dept-{{ $stepIndex }}-{{ $roleIndex }}"
                                    class="form-select form-select-sm"
                                    wire:model.live="steps.{{ $stepIndex }}.roles.{{ $roleIndex }}.department_id"
                                >
                                    <option value="">Wybierz dział…</option>
                                    @foreach($departments as $department)
                                        <option value="{{ $department->id }}" @disabled(! $department->head_user_id)>
                                            {{ $department->name }}{{ $department->head_user_id ? '' : ' · brak kierownika' }}
                                        </option>
                                    @endforeach
                                </select>
                                @error("steps.{$stepIndex}.roles.{$roleIndex}.department_id")
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>
                        @endif
                    @endforeach
                </div>
            @endforeach

            <div class="ol-actions">
                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="addStep">+ Dodaj krok I</button>
                <button type="button" class="btn btn-sm btn-primary" wire:click="savePolicy">Zapisz</button>
                @if($policyFlash)
                    <span class="small text-success">{{ $policyFlash }}</span>
                @endif
            </div>

            <p class="small text-muted mb-0 mt-3">
                Kierownika działu i CEO ustawiasz w konfiguratorze działów powyżej.
            </p>
        </div>

        <aside class="ol-preview">
            <h4>Podgląd przepływu</h4>
            <p class="ol-preview__lead">Co się stanie po złożeniu wniosku</p>

            @foreach($preview['steps'] as $previewIndex => $previewStep)
                @if($previewIndex > 0)
                    <div class="ol-preview__arrow">↓</div>
                @endif
                <div class="ol-preview__step">
                    <div class="ol-preview__kicker">{{ $previewStep['title'] }}</div>
                    @foreach($previewStep['people'] as $person)
                        <div class="ol-preview__person">
                            <span class="ol-preview__dot"></span>
                            <span>{{ $person }}</span>
                        </div>
                    @endforeach
                    @if($previewStep['note'])
                        <p class="ol-preview__note">{{ $previewStep['note'] }}</p>
                    @endif
                </div>
            @endforeach

            <p class="ol-preview__sum">{{ $preview['summary'] }}</p>
            <p class="ol-preview__foot">Odrzucenie na dowolnym kroku kończy wniosek. Ta sama osoba w kilku krokach dostaje kartę raz.</p>
        </aside>
    </div>
</x-ui.card>
