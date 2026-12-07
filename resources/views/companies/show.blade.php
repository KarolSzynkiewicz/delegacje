@php
    $rawTab = ($forcedTab ?? null) ?? request('tab');
    // Stare URL ?tab=config&section=… → nowe zakładki.
    if ($rawTab === 'config') {
        $rawTab = in_array(request('section'), ['bank', 'ksef'], true) ? request('section') : 'bank';
    }
    $tab = in_array($rawTab, ['overview', 'bank', 'ksef'], true) ? $rawTab : 'overview';
    $canEditCompany = auth()->user()?->hasPermission('companies.update') ?? false;
    $editingCompany = request()->boolean('edit')
        || $errors->hasAny([
            'name', 'nip', 'regon', 'krs', 'address', 'city', 'postal_code', 'country',
            'founded_at', 'president_name', 'email', 'phone', 'notes',
        ]);
    $overviewUrl = route('companies.show', ['company' => $company, 'filter' => $filter !== 'all' ? $filter : null]);
    $bankUrl = route('companies.show', ['company' => $company, 'tab' => 'bank']);
    $ksefUrl = route('companies.show', ['company' => $company, 'tab' => 'ksef']);
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Spółka: {{ $company->name }}">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('companies.index') }}" action="back">
                    Powrót
                </x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    @if (session('success'))
        <x-ui.alert variant="success" dismissible class="mb-3">{{ session('success') }}</x-ui.alert>
    @endif
    @if (session('error'))
        <x-ui.alert variant="danger" dismissible class="mb-3">{{ session('error') }}</x-ui.alert>
    @endif

    <x-ui.tabs
        id="company-main-tabs"
        :active-tab="$tab"
        compact-mobile
        mobile-label="Widok"
        :tabs="[
            'overview' => [
                'label' => 'Przegląd',
                'icon' => 'bi bi-building',
                'href' => $overviewUrl,
            ],
            'bank' => [
                'label' => 'Rachunki bankowe',
                'icon' => 'bi bi-bank',
                'href' => $bankUrl,
                'count' => $bankAccounts->count() ?: null,
            ],
            'ksef' => [
                'label' => 'KSeF',
                'icon' => 'bi bi-file-earmark-text',
                'href' => $ksefUrl,
                'warning' => empty($credential),
            ],
        ]"
    />

    @if($tab === 'overview')
        <x-ui.card
            label="Dane spółki"
            reveal
            x-data="{ editing: {{ $editingCompany ? 'true' : 'false' }} }"
        >
            <div class="d-flex justify-content-end mb-2" x-show="!editing">
                @if($canEditCompany)
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="editing = true">
                        <i class="bi bi-pencil me-1"></i> Edytuj
                    </button>
                @endif
            </div>

            <div x-show="!editing">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <div class="company-fact__label">Nazwa</div>
                        <div class="fw-semibold">{{ $company->name }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="company-fact__label">NIP</div>
                        <div class="font-mono">{{ $company->nip }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="company-fact__label">REGON</div>
                        <div class="font-mono">{{ $company->regon ?? '—' }}</div>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-3">
                        <div class="company-fact__label">KRS</div>
                        <div class="font-mono">{{ $company->krs ?? '—' }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="company-fact__label">Data założenia</div>
                        <div>{{ $company->founded_at ? $company->founded_at->format('d.m.Y') : '—' }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="company-fact__label">Aktywna</div>
                        <div>
                            {{ $company->active_from?->format('d.m.Y') ?? '—' }}
                            @if($company->active_until)
                                – {{ $company->active_until->format('d.m.Y') }}
                            @else
                                · nadal
                            @endif
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="company-fact__label">Prezes</div>
                        <div>{{ $company->president_name ?? '—' }}</div>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-3">
                        <div class="company-fact__label">KSeF</div>
                        <div>
                            @if($company->requiresKsef())
                                <x-ui.badge variant="info">Wymagany</x-ui.badge>
                            @else
                                <x-ui.badge variant="secondary">Poza KSeF</x-ui.badge>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-8">
                        <div class="company-fact__label">Adres</div>
                        <div>
                            @if($company->address || $company->city)
                                {{ $company->address }}{{ $company->address && $company->city ? ', ' : '' }}{{ $company->postal_code }} {{ $company->city }}
                                @if($company->country) · {{ $company->country->labelWithFlag() }}@endif
                            @else
                                —
                            @endif
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="company-fact__label">Kontakt</div>
                        <div>
                            @if($company->email){{ $company->email }}<br>@endif
                            @if($company->phone){{ $company->phone }}@endif
                            @if(! $company->email && ! $company->phone)—@endif
                        </div>
                    </div>
                </div>

                @if($company->notes)
                    <div>
                        <div class="company-fact__label">Notatki</div>
                        <div>{{ $company->notes }}</div>
                    </div>
                @endif
            </div>

            @if($canEditCompany)
                <div x-show="editing" x-cloak>
                    <x-ui.errors />
                    <form action="{{ route('companies.update', $company) }}" method="POST">
                        @csrf
                        @method('PUT')
                        @include('companies._form', ['company' => $company])
                        <div class="d-flex justify-content-between align-items-center mt-3">
                            <x-ui.button variant="primary" type="submit" action="save">Zapisz</x-ui.button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="editing = false">Anuluj</button>
                        </div>
                    </form>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card class="mt-4" reveal>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">Przypisania pracowników</h5>
                <div class="d-flex gap-2">
                    <a href="{{ route('companies.show', ['company' => $company->id, 'filter' => $filter === 'active' ? 'all' : 'active']) }}"
                       class="btn btn-sm {{ $filter === 'active' ? 'btn-primary' : 'btn-outline-primary' }}">
                        {{ $filter === 'active' ? 'Aktywne' : 'Wszystkie' }}
                    </a>
                    <x-ui.button variant="primary" href="{{ route('company-assignments.create', ['company_id' => $company->id]) }}" class="btn-sm">
                        Dodaj przypisanie
                    </x-ui.button>
                </div>
            </div>

            @if($assignments->count() > 0)
                <div class="table-responsive" data-cl-reveal-rows>
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Pracownik</th>
                                <th>Okres</th>
                                <th>Status</th>
                                <th class="text-end">Akcje</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($assignments as $assignment)
                                <tr>
                                    <td><x-employee-cell :employee="$assignment->employee" /></td>
                                    <td>
                                        <small class="text-muted">
                                            {{ $assignment->start_date->format('Y-m-d') }}
                                            @if($assignment->end_date)
                                                - {{ $assignment->end_date->format('Y-m-d') }}
                                            @else
                                                - ...
                                            @endif
                                        </small>
                                    </td>
                                    <td>
                                        @php
                                            if ($assignment->isCurrentlyActive()) {
                                                $statusLabel = 'Aktywne';
                                                $badgeVariant = 'success';
                                            } elseif ($assignment->isPast()) {
                                                $statusLabel = 'Zakończone';
                                                $badgeVariant = 'accent';
                                            } elseif ($assignment->isScheduled()) {
                                                $statusLabel = 'Zaplanowane';
                                                $badgeVariant = 'info';
                                            } else {
                                                $statusLabel = 'Nieznany';
                                                $badgeVariant = 'accent';
                                            }
                                        @endphp
                                        <x-ui.badge variant="{{ $badgeVariant }}">{{ $statusLabel }}</x-ui.badge>
                                    </td>
                                    <td class="text-end">
                                        <x-ui.button variant="ghost" href="{{ route('company-assignments.show', $assignment) }}" class="btn-sm">Szczegóły</x-ui.button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($assignments->hasPages())
                    <div class="mt-3 pt-3 border-top">
                        {{ $assignments->links('pagination::bootstrap-5') }}
                    </div>
                @endif
            @else
                <x-ui.empty-state icon="inbox" message="Brak przypisań pracowników do tej spółki." />
            @endif
        </x-ui.card>

        <x-ui.card class="mt-4" reveal>
            <x-comments :commentable="$company" />
        </x-ui.card>
    @elseif($tab === 'bank')
        <x-ui.card label="Rachunki bankowe" reveal>
            @include('companies.partials.bank-accounts', [
                'company' => $company,
                'bankAccounts' => $bankAccounts,
            ])
        </x-ui.card>
    @else
        @include('companies.partials.ksef-config', [
            'company' => $company,
            'credential' => $credential,
            'invoiceStats' => $invoiceStats,
            'runs' => $runs,
            'defaultFrom' => $defaultFrom,
            'defaultTo' => $defaultTo,
        ])
    @endif

    <style>
        .company-fact__label {
            font-size: 0.66rem;
            font-weight: 650;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 0.2rem;
        }
    </style>
</x-app-layout>
