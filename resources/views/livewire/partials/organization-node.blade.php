@php
    /** @var \App\Models\Department $department */
    $department = $node['department'];
    $childCount = count($node['children']);
    $reports = $department->members
        ->reject(fn ($member) => (int) $member->id === (int) $department->head_user_id)
        ->sortBy('name')
        ->values();
    $peopleCount = $reports->count() + ($department->head_user_id ? 1 : 0);
    $isSelected = $selected === 'dept:'.$department->id;
    $needsHead = ! $department->head_user_id && $reports->isNotEmpty();
    $headWarning = 'Dział ma ludzi i nie ma kierownika. Ustaw kierownika. Urlopy z tego działu eskalują do CEO.';
@endphp

<div class="org-branch" wire:key="branch-{{ $department->id }}">
    <div
        class="org-tile {{ $isSelected ? 'is-selected' : '' }} {{ $needsHead ? 'is-warning' : '' }}"
        role="button"
        tabindex="0"
        wire:click="select('dept:{{ $department->id }}')"
        wire:keydown.enter="select('dept:{{ $department->id }}')"
        @if ($needsHead) data-tip="{{ $headWarning }}" @endif
    >
        <span class="org-kicker">{{ $department->name }}</span>
        @if ($needsHead)
            <span class="org-warn {{ $canUpdate ? '' : 'org-warn--edge' }}" aria-label="{{ $headWarning }}">!</span>
        @endif
        <div class="org-tile__person">
            @if ($department->head)
                <x-ui.avatar
                    :image-url="$department->head->image_url"
                    :alt="$department->head->name"
                    :initials="$department->head->initials"
                    size="34px"
                />
                <div class="min-w-0">
                    <div class="org-tile__role">Kierownik</div>
                    <div class="org-tile__name">{{ $department->head->name }}</div>
                </div>
            @else
                <div class="min-w-0">
                    <div class="org-tile__role">Kierownik</div>
                    <div class="org-tile__name org-tile__name--empty">Nie obsadzony</div>
                </div>
            @endif
        </div>

        @if ($reports->isNotEmpty())
            <div class="org-roster">
                <div class="org-roster__label">Podwładni ({{ $reports->count() }})</div>
                @foreach ($reports as $member)
                    <button
                        type="button"
                        class="org-roster__row {{ $selected === 'member:'.$department->id.':'.$member->id ? 'is-selected' : '' }}"
                        wire:key="roster-{{ $department->id }}-{{ $member->id }}"
                        wire:click.stop="select('member:{{ $department->id }}:{{ $member->id }}')"
                    >
                        <x-ui.avatar
                            :image-url="$member->image_url"
                            :alt="$member->name"
                            :initials="$member->initials"
                            size="26px"
                        />
                        <span class="org-roster__name">{{ $member->name }}</span>
                    </button>
                @endforeach
            </div>
        @endif

        <div class="org-tile__meta">
            @if ($childCount > 0)
                {{ $this->countLabel($childCount, 'poddział', 'poddziały', 'poddziałów') }}
                •
            @endif
            {{ $this->countLabel($peopleCount, 'osoba', 'osoby', 'osób') }}
        </div>
        @if ($canUpdate)
            <button
                type="button"
                class="org-plus"
                wire:click.stop="startAdd('{{ $department->id }}')"
                aria-label="Dodaj poddział w {{ $department->name }}"
            >+</button>
        @endif
    </div>

    @if ($node['children'] !== [])
        <div class="org-branches org-branches--nested">
            @foreach ($node['children'] as $child)
                @include('livewire.partials.organization-node', ['node' => $child])
            @endforeach
        </div>
    @endif
</div>
