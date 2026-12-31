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
        .ol-docs { border: 1px solid var(--glass-border); border-radius: 16px; padding: 1rem; background: rgba(8, 12, 22, 0.45); }
        .ol-docs li + li { margin-top: .35rem; }
        @media (max-width: 991.98px) {
            .ol-flow { grid-template-columns: 1fr; }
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
            Dokumentacja SOD
        </button>
    </div>

    @if($showDocs)
        <div class="ol-docs mb-3">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                <strong>Jak działa ścieżka urlopu</strong>
                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="toggleDocs">Zamknij</button>
            </div>
            <ul class="small mb-0 ps-3">
                <li><strong>I</strong> — kroki po kolei. <strong>LUB</strong> — kilka kart naraz, wystarczy jedna decyzja; pozostałe karty się zamykają.</li>
                <li><strong>Bezpośredni przełożony</strong> — pierwszy kierownik w działach pracownika. Gdy pracownik jest w kilku działach, system bierze pierwszy dział z kierownikiem.</li>
                <li>Kierownik składający własny wniosek idzie do kierownika działu nadrzędnego. System to zapisuje w historii wniosku.</li>
                <li>Brak działu albo pion bez kierownika eskaluje do CEO. Pracownik i historia wniosku dostają komunikat, bez cichego podstawienia.</li>
                <li><strong>Kierownik wybranego działu</strong> — dla osób z organizacji idzie do wskazanego kierownika. Gdy wniosek składa sam ten kierownik albo dział nie ma obsady, eskalacja idzie do CEO.</li>
                <li><strong>W górę hierarchii</strong> — kolejka obowiązkowych akceptacji: każdy kolejny kierownik po poprzednim. To nie jest eskalacja po czasie. Pusty poziom jest pomijany. Pusty cały pion eskaluje do CEO z komunikatem.</li>
                <li>CEO nie musi mieć działu. Wniosek CEO zatwierdza się automatycznie.</li>
                <li>Dział bez kierownika, brak CEO przy kroku CEO oraz łączenie „w górę” z inną rolą przez LUB blokują zapis polityki.</li>
            </ul>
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
