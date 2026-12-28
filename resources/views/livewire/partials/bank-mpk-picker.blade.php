@php
    $mpkPickerVisible = $mpkPickerVisible ?? ($mpkPickerFor ?? null) !== null;
    $mpkPickerBulk = $mpkPickerBulk ?? str_starts_with((string) ($mpkPickerFor ?? ''), 'all:');
    $mpkPickerKey = $mpkPickerKey ?? (string) ($mpkPickerFor ?? ($transaction->id ?? 'class'));
    $selectedType = $selectedMpkType ?? ($pickerSelectedMpkType ?? ($transaction->mpk_type ?? null));
    $selectedId = $selectedMpkId ?? ($pickerSelectedMpkId ?? ($transaction->mpk_id ?? null));
    $departments = $mpkCatalog['departments'] ?? [];
    $projects = $mpkCatalog['projects'] ?? [];
    $departmentTree = array_map(fn (array $department) => [
        'id' => (int) $department['id'],
        'parent' => isset($department['parent_id']) ? (int) $department['parent_id'] : null,
        'label' => (string) $department['label'],
    ], $departments);
@endphp

@if($mpkPickerVisible)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="bank-mpk-picker-{{ $mpkPickerKey }}"
            wire:click="closeMpkPicker"
            x-data="{
                q: '',
                depts: @js($departmentTree),
                matches(label) {
                    const needle = String(this.q || '').trim().toLowerCase();
                    if (!needle) return true;
                    return String(label || '').toLowerCase().includes(needle);
                },
                anyMatch(labels) {
                    if (!String(this.q || '').trim()) return true;
                    return (labels || []).some((label) => this.matches(label));
                },
                deptVisible(id) {
                    const needle = String(this.q || '').trim().toLowerCase();
                    if (!needle) return true;
                    const byId = Object.fromEntries(this.depts.map((dept) => [dept.id, dept]));
                    const selfOrChild = (nodeId) => {
                        const node = byId[nodeId];
                        if (!node) return false;
                        if (String(node.label || '').toLowerCase().includes(needle)) return true;
                        return this.depts.some((dept) => dept.parent === nodeId && selfOrChild(dept.id));
                    };
                    if (selfOrChild(id)) return true;
                    let parent = byId[id]?.parent;
                    while (parent) {
                        if (String(byId[parent]?.label || '').toLowerCase().includes(needle)) return true;
                        parent = byId[parent]?.parent;
                    }
                    return false;
                },
                anyDept() {
                    if (!String(this.q || '').trim()) return true;
                    return this.depts.some((dept) => this.deptVisible(dept.id));
                }
            }"
            x-on:keydown.escape.window="$wire.closeMpkPicker()"
        >
            <div
                class="cr-cat-picker-panel cr-mpk-picker-panel"
                role="dialog"
                aria-modal="true"
                aria-label="Wybierz MPK"
                @click.stop
                wire:loading.class="opacity-75"
            >
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true">
                            <i class="bi bi-diagram-3"></i>
                        </span>
                        <div>
                            <h6 class="mb-0">{{ $mpkPickerBulk ? 'Wspólne MPK' : 'MPK' }}</h6>
                            <div class="cr-cat-picker-head__hint">{{ $mpkPickerBulk ? 'Ustaw to samo MPK na wszystkich podpozycjach' : 'Cała firma, dział albo projekt — jeden klik' }}</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn-close btn-close-white flex-shrink-0 mt-1"
                        aria-label="Zamknij"
                        wire:click="closeMpkPicker"
                    ></button>
                </div>

                <div class="cr-cat-picker-body">
                    <input
                        type="search"
                        class="form-control form-control-sm mb-3"
                        x-model="q"
                        placeholder="Szukaj działu albo projektu…"
                        aria-label="Szukaj MPK"
                        autocomplete="off"
                    >

                    <div class="cr-cat-picker-grid cr-mpk-picker-grid">
                        <div class="cr-cat-picker-col" x-show="matches('Cała firma')">
                            <div class="cr-cat-picker-col__title">Firma</div>
                            <div class="cr-cat-picker-col__leaves">
                                <button
                                    type="button"
                                    class="cr-cat-picker-leaf {{ $selectedType === 'company' ? 'cr-cat-picker-leaf--on' : '' }}"
                                    wire:click="pickMpk('company')"
                                    wire:loading.attr="disabled"
                                >Cała firma</button>
                            </div>
                        </div>

                        <div class="cr-cat-picker-col" x-show="anyDept()">
                            <div class="cr-cat-picker-col__title">Działy</div>
                            <div class="cr-cat-picker-col__leaves">
                                @forelse($departments as $option)
                                    @php
                                        $depth = (int) ($option['depth'] ?? 0);
                                        $under = $option['under'] ?? null;
                                    @endphp
                                    <button
                                        type="button"
                                        class="cr-cat-picker-leaf cr-mpk-dept {{ $depth > 0 ? 'cr-mpk-dept--child' : '' }} {{ $selectedType === 'department' && (int) $selectedId === (int) $option['id'] ? 'cr-cat-picker-leaf--on' : '' }}"
                                        style="--depth: {{ $depth }}"
                                        x-show="deptVisible({{ (int) $option['id'] }})"
                                        wire:click="pickMpk('department', {{ (int) $option['id'] }})"
                                        wire:loading.attr="disabled"
                                        @if($depth > 0) aria-label="{{ $option['label'] }}, poddział{{ $under ? ' w '.$under : '' }}" @endif
                                    >
                                        <span class="cr-mpk-dept__name">{{ $option['label'] }}</span>
                                        @if($under)
                                            <span class="cr-mpk-dept__under">poddział · {{ $under }}</span>
                                        @endif
                                    </button>
                                @empty
                                    <p class="small text-muted mb-0">Brak działów.</p>
                                @endforelse
                            </div>
                        </div>

                        <div class="cr-cat-picker-col" x-show="anyMatch(@js(array_column($projects, 'label')))">
                            <div class="cr-cat-picker-col__title">Projekty</div>
                            <div class="cr-cat-picker-col__leaves">
                                @forelse($projects as $option)
                                    <button
                                        type="button"
                                        class="cr-cat-picker-leaf {{ $selectedType === 'project' && (int) $selectedId === (int) $option['id'] ? 'cr-cat-picker-leaf--on' : '' }}"
                                        x-show="matches(@js($option['label']))"
                                        wire:click="pickMpk('project', {{ (int) $option['id'] }})"
                                        wire:loading.attr="disabled"
                                    >{{ $option['label'] }}</button>
                                @empty
                                    <p class="small text-muted mb-0">Brak projektów.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <p class="small text-muted mb-0 mt-2" x-show="q.trim() && !matches('Cała firma') && !anyDept() && !anyMatch(@js(array_column($projects, 'label')))" x-cloak>
                        Brak wyników.
                    </p>

                    <div class="d-flex justify-content-between align-items-center gap-2 mt-3 pt-2 border-top border-secondary border-opacity-25">
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearMpk" wire:loading.attr="disabled">
                            Przywróć automatyczne MPK
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="closeMpkPicker" wire:loading.attr="disabled">
                            Anuluj
                        </button>
                    </div>
                </div>
            </div>
        <style>
        .cr-mpk-picker-panel { width: min(860px, calc(100vw - 1.7rem)); }
        .cr-mpk-picker-grid { display: grid; grid-template-columns: minmax(8.5rem, 0.7fr) minmax(0, 1.05fr) minmax(0, 1.25fr); gap: 0.85rem 1rem; }
        .cr-mpk-picker-panel .cr-cat-picker-backdrop,
        .cr-cat-picker-backdrop:has(.cr-mpk-picker-panel) {
            position: fixed; inset: 0; z-index: 1080;
            display: flex; align-items: center; justify-content: center;
            padding: max(0.85rem, env(safe-area-inset-top)) 0.85rem max(0.85rem, env(safe-area-inset-bottom));
            background: rgba(2, 6, 14, 0.72);
            backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
        }
        .cr-mpk-picker-panel {
            position: relative;
            max-height: min(88vh, 780px);
            display: flex; flex-direction: column; overflow: hidden;
            border-radius: 16px;
            border: 1px solid rgba(148, 163, 184, 0.28);
            background: linear-gradient(180deg, rgba(30, 41, 59, 0.98), rgba(11, 16, 28, 0.98));
            box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.04) inset, 0 24px 64px rgba(0, 0, 0, 0.55);
            color: var(--text-main);
        }
        .cr-mpk-picker-panel .cr-cat-picker-head {
            display: flex; align-items: flex-start; justify-content: space-between; gap: 0.75rem;
            padding: 1rem 1.05rem 0.85rem;
            border-bottom: 1px solid rgba(148, 163, 184, 0.18);
        }
        .cr-mpk-picker-panel .cr-cat-picker-head__title { display: flex; align-items: center; gap: 0.65rem; min-width: 0; }
        .cr-mpk-picker-panel .cr-cat-picker-head__icon {
            width: 2.1rem; height: 2.1rem; border-radius: 10px;
            display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.22), rgba(168, 85, 247, 0.18));
            border: 1px solid rgba(59, 130, 246, 0.28); color: #93c5fd;
        }
        .cr-mpk-picker-panel .cr-cat-picker-head h6 { margin: 0; font-size: 0.98rem; font-weight: 650; color: var(--text-main); }
        .cr-mpk-picker-panel .cr-cat-picker-head__hint { font-size: 0.72rem; color: var(--text-muted); margin-top: 0.15rem; }
        .cr-mpk-picker-panel .cr-cat-picker-body { padding: 0.85rem 1.05rem 1.05rem; overflow-y: auto; min-height: 0; }
        .cr-mpk-picker-panel .cr-cat-picker-col__title {
            font-size: 0.65rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase;
            color: var(--text-muted); padding-bottom: 0.45rem;
            border-bottom: 1px solid rgba(148, 163, 184, 0.18); margin-bottom: 0.45rem;
        }
        .cr-mpk-picker-panel .cr-cat-picker-col__leaves { display: flex; flex-direction: column; gap: 0.28rem; }
        .cr-mpk-picker-panel .cr-cat-picker-leaf {
            display: block; width: 100%; text-align: left;
            padding: 0.45rem 0.55rem; border-radius: 8px;
            border: 1px solid rgba(148, 163, 184, 0.16);
            background: rgba(255, 255, 255, 0.03); color: var(--text-main);
            font-size: 0.84rem; font-weight: 550; line-height: 1.25; cursor: pointer;
        }
        .cr-mpk-picker-panel .cr-cat-picker-leaf:hover {
            border-color: rgba(96, 165, 250, 0.45); background: rgba(59, 130, 246, 0.1);
        }
        .cr-mpk-picker-panel .cr-cat-picker-leaf--on {
            border-color: rgba(59, 130, 246, 0.55); background: rgba(59, 130, 246, 0.16);
        }
        .cr-mpk-picker-panel .cr-mpk-dept__name { display: block; }
        .cr-mpk-picker-panel .cr-mpk-dept--child {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 0.12rem;
            width: calc(100% - (var(--depth, 1) * 1.15rem));
            margin-left: calc(var(--depth, 1) * 1.15rem);
            padding-top: 0.38rem;
            padding-bottom: 0.4rem;
            color: #e8eef7;
            font-weight: 550;
        }
        .cr-mpk-picker-panel .cr-mpk-dept__under {
            display: block;
            font-size: 0.68rem;
            font-weight: 500;
            line-height: 1.2;
            color: #93c5fd;
            letter-spacing: 0.01em;
        }
        .cr-mpk-picker-panel .cr-mpk-dept--child::before {
            content: "";
            position: absolute;
            left: -0.72rem;
            top: -0.28rem;
            width: 0.62rem;
            height: calc(50% + 0.28rem);
            border-left: 1.5px solid rgba(147, 197, 253, 0.62);
            border-bottom: 1.5px solid rgba(147, 197, 253, 0.62);
            border-bottom-left-radius: 6px;
            pointer-events: none;
        }
        @media (max-width: 767.98px) {
            .cr-cat-picker-backdrop:has(.cr-mpk-picker-panel) { align-items: flex-end; padding: 0; }
            .cr-mpk-picker-panel { width: 100%; max-width: 100%; border-radius: 16px 16px 0 0; }
            .cr-mpk-picker-grid { grid-template-columns: 1fr; }
        }
        </style>
        </div>
    @endteleport
@endif

