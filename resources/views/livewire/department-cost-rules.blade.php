<div
    class="dcr-board"
    x-data="{
        dragging: null,
        over: null,
        start(code, event) {
            this.dragging = code;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', code);
        },
        end() {
            this.dragging = null;
            this.over = null;
        },
        allow(target, event) {
            event.preventDefault();
            this.over = target;
        },
        leave(target) {
            if (this.over === target) this.over = null;
        },
        drop(target, event) {
            event.preventDefault();
            const code = event.dataTransfer.getData('text/plain') || this.dragging;
            this.end();
            if (code) $wire.assign(code, target);
        }
    }"
>
    <style>
        .dcr-board { display: grid; gap: 1rem; }
        .dcr-intro { color: var(--text-muted); margin: 0; }
        .dcr-layout {
            display: grid;
            grid-template-columns: minmax(16rem, 22rem) minmax(0, 1fr);
            gap: 1rem;
            align-items: start;
        }
        .dcr-basket, .dcr-zone {
            min-height: 8rem;
            border: 1px dashed rgba(255,255,255,0.16);
            border-radius: 14px;
            padding: 0.85rem;
            background: rgba(13, 18, 30, 0.35);
        }
        .dcr-basket.is-over, .dcr-zone.is-over {
            border-color: rgba(168, 85, 247, 0.7);
            background: rgba(59, 130, 246, 0.12);
        }
        .dcr-zone__head, .dcr-basket__head {
            display: flex;
            justify-content: space-between;
            gap: 0.75rem;
            align-items: baseline;
            margin-bottom: 0.7rem;
        }
        .dcr-kicker {
            font-size: 0.68rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--text-muted);
        }
        .dcr-title { font-size: 1rem; margin: 0; }
        .dcr-count { font-family: 'JetBrains Mono', monospace; font-size: 0.75rem; color: var(--text-muted); }
        .dcr-tiles { display: flex; flex-wrap: wrap; gap: 0.45rem; }
        .dcr-tile {
            display: inline-flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 0.1rem;
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            padding: 0.4rem 0.6rem;
            background: rgba(255,255,255,0.03);
            color: var(--text-main);
            cursor: grab;
            text-align: left;
        }
        .dcr-tile.is-selected {
            border-color: transparent;
            background: linear-gradient(135deg, rgba(59,130,246,0.28), rgba(168,85,247,0.28));
        }
        .dcr-tile__group { font-size: 0.65rem; color: var(--text-muted); }
        .dcr-tile__label { font-size: 0.86rem; }
        .dcr-groups { display: grid; gap: 0.85rem; }
        .dcr-empty { color: var(--text-muted); font-size: 0.82rem; margin: 0; }
        .dcr-zones { display: grid; gap: 0.75rem; }
        .dcr-zone--company { border-style: solid; }
        .dcr-hint { font-size: 0.78rem; color: var(--text-muted); margin: 0.35rem 0 0; }
        @media (max-width: 767.98px) {
            .dcr-layout { grid-template-columns: 1fr; }
        }
    </style>

    <x-ui.card reveal>
        <p class="dcr-intro">
            Tu są koszty, które system wystawia sam: bilety, paliwo, serwis, najmy, wypłaty i zaliczki.
            Przeciągnij rodzaj na dział albo na Całą firmę. To ustawia domyślne MPK.
            Nieprzypisane rodzaje zostają w koszyku Niesklasyfikowane.
        </p>
        <p class="dcr-hint">
            Przypisane: {{ $assignedCount }} / {{ $assignableCount }}.
            @if ($canUpdate)
                Na telefonie stuknij kafelek, potem dział.
            @endif
        </p>
    </x-ui.card>

    <div class="dcr-layout">
        <x-ui.card label="Niesklasyfikowane" reveal>
            <div
                class="dcr-basket"
                :class="{ 'is-over': over === 'basket' }"
                @if ($canUpdate)
                    @dragover="allow('basket', $event)"
                    @dragleave="leave('basket')"
                    @drop="drop('basket', $event)"
                    @if ($selectedCategory)
                        wire:click="assignSelected('basket')"
                    @endif
                @endif
            >
                <div class="dcr-basket__head">
                    <div>
                        <div class="dcr-kicker">Koszyk</div>
                        <h3 class="dcr-title">Niesklasyfikowane</h3>
                    </div>
                    <span class="dcr-count">{{ count($basket) }}</span>
                </div>

                @if ($basket === [])
                    <p class="dcr-empty">Wszystkie rodzaje mają domyślne MPK.</p>
                @else
                    <div class="dcr-groups">
                        @foreach ($groups as $group)
                            @php
                                $groupBasket = array_values(array_filter($basket, fn ($tile) => $tile['group'] === $group['label']));
                            @endphp
                            @if ($groupBasket !== [])
                                <div>
                                    <div class="dcr-kicker mb-2">{{ $group['label'] }}</div>
                                    <div class="dcr-tiles" data-cl-reveal-items>
                                        @foreach ($groupBasket as $tile)
                                            @include('livewire.partials.department-cost-tile', ['tile' => $tile, 'canUpdate' => $canUpdate, 'selectedCategory' => $selectedCategory])
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        </x-ui.card>

        <div class="dcr-zones">
            <x-ui.card reveal>
                <div
                    class="dcr-zone dcr-zone--company"
                    :class="{ 'is-over': over === 'company' }"
                    @if ($canUpdate)
                        @dragover="allow('company', $event)"
                        @dragleave="leave('company')"
                        @drop="drop('company', $event)"
                        @if ($selectedCategory)
                            wire:click="assignSelected('company')"
                        @endif
                    @endif
                >
                    <div class="dcr-zone__head">
                        <div>
                            <div class="dcr-kicker">MPK</div>
                            <h3 class="dcr-title">Cała firma</h3>
                        </div>
                        <span class="dcr-count">{{ count($company) }}</span>
                    </div>
                    @if ($company === [])
                        <p class="dcr-empty">Upuść tu koszty wspólne dla całej firmy.</p>
                    @else
                        <div class="dcr-tiles">
                            @foreach ($company as $tile)
                                @include('livewire.partials.department-cost-tile', ['tile' => $tile, 'canUpdate' => $canUpdate, 'selectedCategory' => $selectedCategory])
                            @endforeach
                        </div>
                    @endif
                </div>
            </x-ui.card>

            @forelse ($departmentRows as $row)
                @php
                    $department = $row['department'];
                    $tiles = $byDepartment[$department->id] ?? [];
                    $target = 'dept:'.$department->id;
                @endphp
                <x-ui.card reveal wire:key="dept-{{ $department->id }}">
                    <div
                        class="dcr-zone"
                        :class="{ 'is-over': over === '{{ $target }}' }"
                        style="margin-left: {{ $row['depth'] * 0.85 }}rem;"
                        @if ($canUpdate)
                            @dragover="allow('{{ $target }}', $event)"
                            @dragleave="leave('{{ $target }}')"
                            @drop="drop('{{ $target }}', $event)"
                            @if ($selectedCategory)
                                wire:click="assignSelected('{{ $target }}')"
                            @endif
                        @endif
                    >
                        <div class="dcr-zone__head">
                            <div>
                                <div class="dcr-kicker">Dział</div>
                                <h3 class="dcr-title">{{ $department->name }}</h3>
                            </div>
                            <span class="dcr-count">{{ count($tiles) }}</span>
                        </div>
                        @if ($tiles === [])
                            <p class="dcr-empty">Upuść tu rodzaje kosztu tego działu.</p>
                        @else
                            <div class="dcr-tiles">
                                @foreach ($tiles as $tile)
                                    @include('livewire.partials.department-cost-tile', ['tile' => $tile, 'canUpdate' => $canUpdate, 'selectedCategory' => $selectedCategory])
                                @endforeach
                            </div>
                        @endif
                    </div>
                </x-ui.card>
            @empty
                <x-ui.card reveal>
                    <p class="dcr-empty mb-0">
                        Nie ma jeszcze działów.
                        <a href="{{ route('system-config.index') }}">Dodaj je w konfiguracji systemu</a>,
                        potem wróć i przypisz rodzaje kosztu.
                    </p>
                </x-ui.card>
            @endforelse
        </div>
    </div>
</div>
