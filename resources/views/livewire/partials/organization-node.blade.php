@php
    /** @var \App\Models\Department $department */
    $department = $node['department'];
    $peopleCount = $department->members->count() + ($department->head_user_id ? 1 : 0);
    $isSelected = $selected === 'dept:'.$department->id;
@endphp

<div class="org-branch" wire:key="branch-{{ $department->id }}">
    <div
        class="org-tile {{ $isSelected ? 'is-selected' : '' }}"
        role="button"
        tabindex="0"
        wire:click="select('dept:{{ $department->id }}')"
        wire:keydown.enter="select('dept:{{ $department->id }}')"
    >
        <span class="org-kicker">{{ $department->name }}</span>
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
        <div class="org-tile__meta">{{ $this->countLabel($peopleCount, 'osoba', 'osoby', 'osób') }}</div>
        @if ($canUpdate)
            <button
                type="button"
                class="org-plus"
                wire:click.stop="startAdd('{{ $department->id }}')"
                aria-label="Dodaj poddział w {{ $department->name }}"
            >+</button>
        @endif
    </div>

    @if ($department->members->isNotEmpty() || $node['children'] !== [])
        <div class="org-branch__below">
            @foreach ($department->members->sortBy('name') as $member)
                <div
                    class="org-leaf {{ $selected === 'member:'.$department->id.':'.$member->id ? 'is-selected' : '' }}"
                    role="button"
                    tabindex="0"
                    wire:key="leaf-{{ $department->id }}-{{ $member->id }}"
                    wire:click="select('member:{{ $department->id }}:{{ $member->id }}')"
                    wire:keydown.enter="select('member:{{ $department->id }}:{{ $member->id }}')"
                >
                    <x-ui.avatar
                        :image-url="$member->image_url"
                        :alt="$member->name"
                        :initials="$member->initials"
                        size="26px"
                    />
                    <span class="org-leaf__name">{{ $member->name }}</span>
                </div>
            @endforeach

            @if ($node['children'] !== [])
                <div class="org-branches org-branches--nested">
                    @foreach ($node['children'] as $child)
                        @include('livewire.partials.organization-node', ['node' => $child])
                    @endforeach
                </div>
            @endif
        </div>
    @endif
</div>
