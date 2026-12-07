<div>
    @if(session('success'))
        <x-ui.alert variant="success" dismissible class="mb-3">{{ session('success') }}</x-ui.alert>
    @endif

    <x-data-table
        class="companies-table"
        :paginator="$companies"
        :has-filters="(bool) $search"
    >
        <x-slot:filters>
            <x-data-table-filters :count="$companies->total()">
                <x-data-table-search
                    wire:model.live.debounce.300ms="search"
                    placeholder="Nazwa, NIP, miasto, prezes…"
                    wide
                />
            </x-data-table-filters>
        </x-slot:filters>

        <x-slot:activeFilters>
            @if($search)
                <x-data-table-filter-chip label="Szukaj: {{ $search }}" wire:click="$set('search', '')" />
            @endif
        </x-slot:activeFilters>

        <x-slot:head>
            <tr>
                <th class="companies-table__mark" aria-label="Skrót"></th>
                <x-livewire.sortable-header field="name" :sortField="$sortField" :sortDirection="$sortDirection">Spółka</x-livewire.sortable-header>
                <x-livewire.sortable-header field="nip" :sortField="$sortField" :sortDirection="$sortDirection">NIP</x-livewire.sortable-header>
                <th class="text-start d-none d-md-table-cell">Miasto</th>
                <x-livewire.sortable-header field="active_from" :sortField="$sortField" :sortDirection="$sortDirection">Aktywność</x-livewire.sortable-header>
                <th class="text-start">KSeF</th>
                <th class="text-end">Rachunki</th>
                <th class="text-end">Akcje</th>
            </tr>
        </x-slot:head>

        <x-slot:body>
            @foreach ($companies as $company)
                @include('livewire.partials.companies-row', ['company' => $company])
            @endforeach
        </x-slot:body>

        <x-slot:cards>
            @foreach ($companies as $company)
                @include('livewire.partials.companies-row-card', ['company' => $company])
            @endforeach
        </x-slot:cards>

        <x-slot:empty>
            <x-ui.empty-state
                icon="building"
                :message="$search ? 'Nie znaleziono spółek spełniających kryteria.' : 'Brak spółek w systemie.'"
                :has-filters="(bool) $search"
                clear-filters-action="wire:clearFilters"
            >
                @if(! $search)
                    <x-ui.button variant="primary" href="{{ route('companies.create') }}">
                        <i class="bi bi-plus-circle"></i> Dodaj pierwszą spółkę
                    </x-ui.button>
                @endif
            </x-ui.empty-state>
        </x-slot:empty>
    </x-data-table>
</div>
