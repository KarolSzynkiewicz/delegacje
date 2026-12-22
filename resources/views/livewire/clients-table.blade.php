<div class="clients-list">
    @if(session('success'))
        <x-ui.alert variant="success" dismissible class="mb-3">{{ session('success') }}</x-ui.alert>
    @endif

    @php
        $showingEveryone = $search === '' && $statusFilter === 'all' && $typeFilter === 'all' && $attentionFilter === 'all';
        $atSmartDefault = $search === '' && $statusFilter === 'active' && $typeFilter === 'all' && $attentionFilter === 'all';
        $emptyIsNatural = $atSmartDefault || $showingEveryone;
        $extraFilterCount = ($typeFilter !== 'all' ? 1 : 0)
            + ($statusFilter !== 'active' ? 1 : 0)
            + ($attentionFilter !== 'all' ? 1 : 0);
        $statusLabels = [
            'active' => 'Aktywni',
            'inactive' => 'Nieaktywni',
        ];
        $sortOptions = [
            'name' => 'Nazwa',
            'overdue_followups_count' => 'Follow-upy',
            'projects_count' => 'Projekty',
            'invoices_count' => 'Faktury',
        ];
        $hasNarrowing = $search !== '' || $typeFilter !== 'all' || $attentionFilter !== 'all' || $statusFilter !== 'all';
    @endphp

    <x-data-table
        :paginator="$clients"
        :has-filters="$hasNarrowing"
        data-cl-reveal-rows=""
    >
        <x-slot:filters>
            <div class="clients-toolbar" x-data="{ filtersOpen: false }">
                <div class="clients-field clients-field--search">
                    <span class="clients-field__label d-none d-md-block">Szukaj</span>
                    <label class="clients-search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input
                            id="client-search"
                            type="search"
                            wire:model.live.debounce.300ms="search"
                            class="form-control"
                            placeholder="Nazwa, NIP, miasto, kontakt..."
                            aria-label="Szukaj kontrahentów"
                            autocomplete="off"
                        >
                    </label>
                </div>

                <div class="clients-sort d-md-none">
                    <label class="visually-hidden" for="client-sort">Sortuj</label>
                    <select id="client-sort" wire:model.live="sortField" class="form-select" aria-label="Sortuj">
                        @foreach($sortOptions as $value => $label)
                            <option value="{{ $value }}">Sortuj: {{ $label }}</option>
                        @endforeach
                    </select>
                    <button
                        type="button"
                        class="clients-sort__dir"
                        wire:click="sortBy('{{ $sortField }}')"
                        aria-label="Zmień kierunek sortowania"
                    >
                        <i class="bi bi-arrow-{{ $sortDirection === 'asc' ? 'up' : 'down' }}"></i>
                    </button>
                </div>

                <div
                    id="clients-extra-filters"
                    class="clients-toolbar__filters"
                    :class="{ 'is-open': filtersOpen }"
                >
                    <div class="clients-field">
                        <label class="clients-field__label" for="typeFilter">Typ</label>
                        <select id="typeFilter" wire:model.live="typeFilter" class="form-select">
                            <option value="all">Wszystkie</option>
                            @foreach($typeOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="clients-field">
                        <label class="clients-field__label" for="statusFilter">Status</label>
                        <select id="statusFilter" wire:model.live="statusFilter" class="form-select">
                            <option value="active">Aktywni</option>
                            <option value="inactive">Nieaktywni</option>
                            <option value="all">Wszyscy</option>
                        </select>
                    </div>
                    <div class="clients-field">
                        <label class="clients-field__label" for="attentionFilter">Uwaga</label>
                        <select id="attentionFilter" wire:model.live="attentionFilter" class="form-select">
                            <option value="all">Wszyscy</option>
                            <option value="followups">Do oddzwonienia</option>
                        </select>
                    </div>
                </div>

                <div class="clients-toolbar__bar">
                    <button
                        type="button"
                        class="clients-toolbar__toggle d-md-none {{ $extraFilterCount > 0 ? 'is-on' : '' }}"
                        @click="filtersOpen = !filtersOpen"
                        :aria-expanded="filtersOpen"
                        aria-controls="clients-extra-filters"
                    >
                        <i class="bi bi-sliders"></i>
                        Filtry
                        @if($extraFilterCount > 0)
                            <span class="clients-toolbar__badge">{{ $extraFilterCount }}</span>
                        @endif
                    </button>
                    <span class="clients-toolbar__count">
                        Rekordów: <strong>{{ $clients->total() }}</strong>
                    </span>
                </div>
            </div>
        </x-slot:filters>

        <x-slot:activeFilters>
            @if($search !== '')
                <x-data-table-filter-chip label="Szukaj: {{ $search }}" wire:click="$set('search', '')" />
            @endif
            @if($typeFilter !== 'all')
                <x-data-table-filter-chip label="Typ: {{ $typeOptions[$typeFilter] ?? $typeFilter }}" wire:click="$set('typeFilter', 'all')" />
            @endif
            @if($statusFilter !== 'all')
                <x-data-table-filter-chip label="Status: {{ $statusLabels[$statusFilter] ?? $statusFilter }}" wire:click="$set('statusFilter', 'all')" />
            @endif
            @if($attentionFilter !== 'all')
                <x-data-table-filter-chip label="Uwaga: Do oddzwonienia" wire:click="$set('attentionFilter', 'all')" />
            @endif
        </x-slot:activeFilters>

        <x-slot:head>
            <tr>
                <x-livewire.sortable-header field="name" :sortField="$sortField" :sortDirection="$sortDirection">Nazwa</x-livewire.sortable-header>
                <th class="text-start">Typ</th>
                <th class="text-start">Kontakt główny</th>
                <th class="text-start">Ostatni kontakt</th>
                <x-livewire.sortable-header field="overdue_followups_count" :sortField="$sortField" :sortDirection="$sortDirection" title="Zaległe i nadchodzące terminy oddzwonienia">Follow-upy</x-livewire.sortable-header>
                <x-livewire.sortable-header field="projects_count" :sortField="$sortField" :sortDirection="$sortDirection" title="Liczba projektów przypisanych do kontrahenta">Projekty</x-livewire.sortable-header>
                <x-livewire.sortable-header field="invoices_count" :sortField="$sortField" :sortDirection="$sortDirection" title="Liczba faktur KSeF powiązanych po NIP">Faktury</x-livewire.sortable-header>
                <th class="text-start">Akcje</th>
            </tr>
        </x-slot:head>

        <x-slot:body>
            @foreach($clients as $client)
                <tr wire:key="client-{{ $client->id }}">
                    <td>
                        <a href="{{ route('clients.show', $client) }}" class="text-primary fw-semibold text-decoration-none">
                            {{ $client->name }}
                        </a>
                        @if($client->short_name)
                            <div class="small text-muted">{{ $client->short_name }}</div>
                        @endif
                    </td>
                    <td>
                        <x-ui.badge variant="{{ $client->type === \App\Enums\ClientType::ServiceProvider ? 'accent' : 'info' }}">
                            {{ $client->type?->shortLabel() ?? 'Klient' }}
                        </x-ui.badge>
                    </td>
                    <td>
                        @if($client->primaryContact)
                            {{ $client->primaryContact->name }}
                            @if($client->primaryContact->phone)
                                <div class="small text-muted font-mono">{{ $client->primaryContact->phone }}</div>
                            @elseif($client->primaryContact->email)
                                <div class="small text-muted">{{ $client->primaryContact->email }}</div>
                            @endif
                        @else
                            {{ $client->contact_person ?? '—' }}
                        @endif
                    </td>
                    <td class="font-mono small">
                        @if($client->last_contact_at)
                            {{ \Carbon\Carbon::parse($client->last_contact_at)->format('d.m.Y') }}
                        @else
                            <span class="text-muted">brak</span>
                        @endif
                    </td>
                    <td>
                        @if(($client->overdue_followups_count ?? 0) > 0)
                            <span class="text-danger fw-semibold">
                                {{ $client->overdue_followups_count }} zaległe
                            </span>
                            @if(($client->due_followups_count ?? 0) > ($client->overdue_followups_count ?? 0))
                                <div class="small text-warning">
                                    {{ $client->due_followups_count }} w 3 dniach
                                </div>
                            @endif
                        @elseif(($client->due_followups_count ?? 0) > 0)
                            <span class="text-warning fw-semibold">
                                {{ $client->due_followups_count }} w 3 dniach
                            </span>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td class="font-mono text-muted">
                        @if($client->canOwnProjects())
                            {{ $client->projects_count }}
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td class="font-mono">
                        <a href="{{ route('clients.show', $client) }}?tab=invoices" class="text-decoration-none">
                            {{ (int) ($client->invoices_count ?? 0) }}
                        </a>
                    </td>
                    <td>
                        <x-action-buttons
                            viewRoute="{{ route('clients.show', $client) }}"
                            editRoute="{{ route('clients.edit', $client) }}"
                            deleteRoute="{{ route('clients.destroy', $client) }}"
                            deleteMessage="Czy na pewno chcesz usunąć tego kontrahenta?"
                        />
                    </td>
                </tr>
            @endforeach
        </x-slot:body>

        <x-slot:cards>
            <div class="clients-cards" data-cl-reveal-items>
                @foreach($clients as $client)
                    @include('livewire.partials.clients-row-card', ['client' => $client])
                @endforeach
            </div>
        </x-slot:cards>

        <x-slot:empty>
            <x-ui.empty-state
                icon="building"
                :message="$emptyIsNatural ? 'Brak kontrahentów w CRM.' : 'Nie znaleziono kontrahentów spełniających kryteria.'"
                :has-filters="! $emptyIsNatural"
                clear-filters-action="wire:clearFilters"
            >
                @if($emptyIsNatural)
                    <x-ui.button variant="primary" href="{{ route('clients.create') }}">
                        <i class="bi bi-plus-circle"></i> Dodaj pierwszego kontrahenta
                    </x-ui.button>
                @endif
            </x-ui.empty-state>
        </x-slot:empty>
    </x-data-table>
</div>
