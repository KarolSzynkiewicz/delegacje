<div class="org-board">
    <div class="org-canvas">
        @if ($errors->any())
            <x-ui.alert variant="danger">
                {{ $errors->first() }}
            </x-ui.alert>
        @endif

        <div class="org-flow">
            <div class="org-apex">
                <div
                    class="org-tile org-tile--ceo {{ $selected === 'ceo' ? 'is-selected' : '' }}"
                    role="button"
                    tabindex="0"
                    wire:click="select('ceo')"
                    wire:keydown.enter="select('ceo')"
                >
                    <span class="org-kicker">Zarząd</span>
                    <div class="org-tile__person">
                        @if ($ceo)
                            <x-ui.avatar
                                :image-url="$ceo->image_url"
                                :alt="$ceo->name"
                                :initials="$ceo->initials"
                                size="36px"
                            />
                            <div class="min-w-0">
                                <div class="org-tile__role">CEO</div>
                                <div class="org-tile__name">{{ $ceo->name }}</div>
                            </div>
                        @else
                            <div class="min-w-0">
                                <div class="org-tile__role">CEO</div>
                                <div class="org-tile__name org-tile__name--empty">Nie wybrano</div>
                            </div>
                        @endif
                    </div>
                    <div class="org-tile__meta">
                        {{ $this->countLabel(count($nodes), 'poddział', 'poddziały', 'poddziałów') }}
                        •
                        {{ $this->countLabel($ceo ? 1 : 0, 'osoba', 'osoby', 'osób') }}
                    </div>
                    @if ($canUpdate)
                        <button type="button" class="org-plus" wire:click.stop="startAdd('')" aria-label="Dodaj dział pod CEO">+</button>
                    @endif
                </div>
            </div>

            @if ($nodes !== [] || $suggestions !== [])
                <div class="org-stem"></div>
                <div class="org-branches">
                    @foreach ($nodes as $node)
                        @include('livewire.partials.organization-node', ['node' => $node])
                    @endforeach

                    @foreach ($suggestions as $suggestion)
                        <div class="org-branch" wire:key="suggest-{{ $suggestion['slug'] }}">
                            <div
                                class="org-tile org-tile--suggestion {{ $selected === 'suggest:'.$suggestion['slug'] ? 'is-selected' : '' }}"
                                role="button"
                                tabindex="0"
                                wire:click="select('suggest:{{ $suggestion['slug'] }}')"
                                wire:keydown.enter="select('suggest:{{ $suggestion['slug'] }}')"
                            >
                                <span class="org-kicker">Propozycja</span>
                                <div class="org-tile__name">{{ $suggestion['name'] }}</div>
                                <div class="org-tile__meta">Do zatwierdzenia</div>
                                @if ($canUpdate)
                                    <button
                                        type="button"
                                        class="org-approve"
                                        wire:click.stop="approve('{{ $suggestion['slug'] }}')"
                                    >Zatwierdź</button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @elseif (! $hasDepartments)
                <p class="org-empty text-muted small mb-0">Nie ma jeszcze działów. Dodaj pierwszy plusem przy CEO.</p>
            @endif
        </div>
    </div>

    <aside class="org-side">
        <x-ui.card label="Szczegóły">
            @if ($selection['kind'] === 'add')
                <h3 class="org-side__title">Nowy dział</h3>
                <p class="text-muted small">Wskakuje pod wybrany poziom. Później obsadzasz kierownika i ludzi.</p>
                <label class="form-label" for="new-department">Nazwa</label>
                <input id="new-department" type="text" class="form-control" placeholder="np. Księgowość" wire:model="newName">
                <label class="form-label mt-3" for="new-department-parent">Poziom w strukturze</label>
                <select id="new-department-parent" class="form-select" wire:model="newParentId">
                    <option value="">Pod CEO</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}">Pod: {{ $department->name }}</option>
                    @endforeach
                </select>
                <div class="mt-3">
                    <x-ui.button variant="primary" action="add" class="btn-sm" wire:click="addDepartment" wire:loading.attr="disabled" wire:target="addDepartment">
                        Dodaj dział
                    </x-ui.button>
                </div>
            @elseif ($selection['kind'] === 'suggest' && $selection['suggestion'])
                <span class="org-kicker">Propozycja</span>
                <h3 class="org-side__title">{{ $selection['suggestion']['name'] }}</h3>
                <p class="text-muted small">Zatwierdź, potem wskaż kierownika i pracowników.</p>
                @if ($canUpdate)
                    <x-ui.button
                        variant="primary"
                        action="confirm"
                        class="btn-sm"
                        permission="organization.update"
                        wire:click="approve('{{ $selection['suggestion']['slug'] }}')"
                    >
                        Zatwierdź
                    </x-ui.button>
                @endif
            @elseif ($selection['kind'] === 'member' && $selection['member'] && $selection['department'])
                @php $person = $selection['member']; $department = $selection['department']; @endphp
                <div class="org-side__who">
                    <x-ui.avatar :image-url="$person->image_url" :alt="$person->name" :initials="$person->initials" size="42px" />
                    <div>
                        <div class="org-side__role">Pracownik</div>
                        <h3 class="org-side__title mb-0">{{ $person->name }}</h3>
                    </div>
                </div>
                <dl class="org-facts">
                    <div>
                        <dt>Dział</dt>
                        <dd>{{ $department->name }}</dd>
                    </div>
                    <div>
                        <dt>Przełożony</dt>
                        <dd>{{ $selection['supervisor']?->name ?? '—' }}</dd>
                    </div>
                </dl>
                @if ($canUpdate)
                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="toggleMember({{ $department->id }}, {{ $person->id }})">
                        Usuń z działu
                    </button>
                @endif
            @elseif ($selection['kind'] === 'dept' && $selection['department'])
                @php
                    $department = $selection['department'];
                    $reports = $department->members
                        ->reject(fn ($member) => (int) $member->id === (int) $department->head_user_id)
                        ->sortBy('name')
                        ->values();
                    $peopleCount = $reports->count() + ($department->head_user_id ? 1 : 0);
                    $needsHead = ! $department->head_user_id && $reports->isNotEmpty();
                @endphp
                <span class="org-kicker">Dział</span>
                @if ($needsHead)
                    <x-ui.alert variant="warning" class="mb-3">Dział ma ludzi i nie ma kierownika. Ustaw kierownika. Urlopy z tego działu eskalują do CEO.</x-ui.alert>
                @endif
                <label class="visually-hidden" for="dept-name-{{ $department->id }}">Nazwa</label>
                <input
                    id="dept-name-{{ $department->id }}"
                    type="text"
                    class="form-control org-side__name"
                    value="{{ $department->name }}"
                    wire:change="rename({{ $department->id }}, $event.target.value)"
                    @disabled(! $canUpdate)
                >
                <dl class="org-facts">
                    <div>
                        <dt>Przełożony</dt>
                        <dd>{{ $selection['supervisor']?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt>W dziale</dt>
                        <dd>{{ $this->countLabel($peopleCount, 'osoba', 'osoby', 'osób') }}</dd>
                    </div>
                </dl>
                <label class="form-label" for="dept-parent-{{ $department->id }}">Poziom w strukturze</label>
                <select
                    id="dept-parent-{{ $department->id }}"
                    class="form-select"
                    wire:change="setParent({{ $department->id }}, $event.target.value)"
                    @disabled(! $canUpdate)
                >
                    <option value="" @selected($department->parent_id === null)>Pod CEO</option>
                    @foreach ($selection['parents'] as $parentOption)
                        <option value="{{ $parentOption->id }}" @selected($department->parent_id === $parentOption->id)>Pod: {{ $parentOption->name }}</option>
                    @endforeach
                </select>
                <label class="form-label mt-3" for="dept-head-{{ $department->id }}">Kierownik</label>
                <select
                    id="dept-head-{{ $department->id }}"
                    class="form-select"
                    wire:change="setHead({{ $department->id }}, $event.target.value)"
                    @disabled(! $canUpdate)
                >
                    <option value="">Nie wybrano</option>
                    @foreach ($users as $person)
                        <option value="{{ $person->id }}" @selected($department->head_user_id === $person->id)>{{ $person->name }}</option>
                    @endforeach
                </select>

                <div class="org-side__block" x-data="{ q: '' }">
                    <div class="org-side__block-label">Podwładni</div>
                    @if ($reports->isEmpty())
                        <p class="text-muted small mb-2">Nikt poza kierownikiem.</p>
                    @else
                        <div class="org-side__reports">
                            @foreach ($reports as $member)
                                <button type="button" class="org-report" wire:click="select('member:{{ $department->id }}:{{ $member->id }}')">
                                    <x-ui.avatar :image-url="$member->image_url" :alt="$member->name" :initials="$member->initials" size="28px" />
                                    <span>{{ $member->name }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                    @if ($canUpdate)
                        <input
                            type="search"
                            class="form-control form-control-sm mb-2"
                            placeholder="Dodaj osobę"
                            aria-label="Szukaj pracownika w {{ $department->name }}"
                            x-model="q"
                            autocomplete="off"
                        >
                        <div class="org-people">
                            @forelse ($available as $person)
                                <label
                                    class="org-people__row"
                                    data-name="{{ mb_strtolower($person->name) }}"
                                    x-show="q === '' || $el.dataset.name.includes(q.toLowerCase())"
                                >
                                    <input
                                        type="checkbox"
                                        class="form-check-input mt-0"
                                        wire:change="toggleMember({{ $department->id }}, {{ $person->id }})"
                                    >
                                    <span>{{ $person->name }}</span>
                                </label>
                            @empty
                                <p class="text-muted small mb-0 px-1">Nie ma osób bez działu do dodania.</p>
                            @endforelse
                        </div>
                        @error('member')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    @endif
                </div>
                @if ($canUpdate)
                    <button
                        type="button"
                        class="btn btn-sm btn-danger"
                        wire:click="delete({{ $department->id }})"
                        wire:confirm="Usunąć ten dział? Poddziały wskoczą poziom wyżej."
                    >Usuń dział</button>
                @endif
            @else
                <span class="org-kicker">Zarząd</span>
                <h3 class="org-side__title">CEO</h3>
                <label class="form-label" for="organization-ceo">Osoba</label>
                <select
                    id="organization-ceo"
                    class="form-select"
                    wire:change="setCeo($event.target.value)"
                    @disabled(! $canUpdate)
                >
                    <option value="">Nie wybrano</option>
                    @foreach ($users as $person)
                        <option value="{{ $person->id }}" @selected($ceo && $ceo->id === $person->id)>{{ $person->name }}</option>
                    @endforeach
                </select>
                @if ($ceo)
                    <div class="mt-3">
                        <x-ui.person :user="$ceo" :show-email="false" avatar-size="36px" link />
                    </div>
                @endif
                <p class="text-muted small mt-3 mb-0">Działy pod CEO raportują do tej osoby, jeśli nie mają kierownika wyżej.</p>
                @if ($canUpdate)
                    <div class="mt-3">
                        <x-ui.button variant="primary" action="add" class="btn-sm" wire:click="startAdd('')">
                            Dodaj dział
                        </x-ui.button>
                    </div>
                @endif
            @endif
        </x-ui.card>

        @if ($unassigned->isNotEmpty())
            <x-ui.card label="Bez działu" class="mt-3">
                <x-ui.alert variant="warning" class="mb-3">Pracownik biurowy nie ma przypisanego działu. Urlop eskaluje do CEO.</x-ui.alert>
                <div class="org-side__reports">
                    @foreach ($unassigned as $person)
                        <div class="org-report" wire:key="unassigned-{{ $person->id }}">
                            <x-ui.avatar :image-url="$person->image_url" :alt="$person->name" :initials="$person->initials" size="28px" />
                            <span>{{ $person->name }}</span>
                        </div>
                    @endforeach
                </div>
                <p class="text-muted small mb-0">Kliknij dział na wykresie i dopisz te osoby.</p>
            </x-ui.card>
        @endif
    </aside>
</div>
