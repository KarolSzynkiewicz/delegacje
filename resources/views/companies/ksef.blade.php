@php
    $permissions = app(\App\Services\RoutePermissionService::class);
    $user = auth()->user();
    $can = fn (string $route) => ($permission = $permissions->getPermissionForRoute($route)) === null || $user?->hasPermission($permission);
    $canManage = $can('companies.ksef.update');
    $canDelete = $can('companies.ksef.destroy');
    $canTest = $can('companies.ksef.test');
    $canSync = $can('companies.ksef.sync');
    $format = old('certificate_format', 'pem');
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="KSeF: {{ $company->name }}">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('companies.show', $company) }}" action="back">
                    Spółka
                </x-ui.button>
            </x-slot>
            <x-slot name="right">
                <x-ui.button variant="ghost" href="{{ route('ksef-invoices.index', ['companyFilter' => $company->id]) }}" routeName="ksef-invoices.index">
                    <i class="bi bi-file-earmark-text"></i> Faktury spółki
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

    <div class="row g-3 ksef-page">
        {{-- Połączenie --}}
        <div class="col-lg-7">
            <x-ui.card reveal class="h-100">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <h5 class="mb-0">Połączenie z KSeF</h5>
                        <div class="d-flex flex-wrap gap-1">
                            @if($credential)
                                <x-ui.badge variant="{{ $credential->isProduction() ? 'warning' : 'info' }}">{{ $credential->environmentLabel() }}</x-ui.badge>
                                <x-ui.badge variant="{{ $credential->statusBadgeVariant() }}">{{ $credential->statusLabel() }}</x-ui.badge>
                            @else
                                <x-ui.badge variant="secondary">Nie skonfigurowano</x-ui.badge>
                            @endif
                        </div>
                    </div>

                    @if(! $credential)
                        <p class="text-muted mb-0">
                            Spółka nie ma jeszcze dostępu do KSeF. Wgraj certyfikat poniżej — logujemy się nim w kontekście
                            NIP spółki <span class="font-mono">{{ $company->nip }}</span> i pobieramy faktury kosztowe.
                        </p>
                    @else
                        <dl class="ksef-facts mb-0">
                            <div>
                                <dt>Kontekst (NIP spółki)</dt>
                                <dd class="font-mono">{{ $company->nip }}</dd>
                            </div>
                            <div>
                                <dt>Certyfikat</dt>
                                <dd>
                                    {{ $credential->certificate_common_name ?? '—' }}
                                    @if($credential->certificate_identifier)
                                        <span class="text-muted font-mono small ms-1">{{ $credential->certificate_identifier }}</span>
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt>Ważny do</dt>
                                <dd class="font-mono {{ $credential->certificateExpiresSoon() ? 'text-warning' : '' }}">
                                    {{ $credential->certificate_valid_to?->format('Y-m-d') ?? '—' }}
                                    @if($credential->certificateExpiresSoon())
                                        <i class="bi bi-exclamation-triangle ms-1" title="Certyfikat wygasa w ciągu 30 dni"></i>
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt>Identyfikacja</dt>
                                <dd>{{ \App\Models\KsefCredential::subjectIdentifierOptions()[$credential->subject_identifier_type] ?? $credential->subject_identifier_type }}</dd>
                            </div>
                            <div class="ksef-facts__wide">
                                <dt>Odcisk SHA-256</dt>
                                <dd class="font-mono small text-break">{{ $credential->certificate_fingerprint }}</dd>
                            </div>
                            <div>
                                <dt>Ostatnie logowanie</dt>
                                <dd class="font-mono">{{ $credential->last_verified_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt>Sesja ważna do</dt>
                                <dd class="font-mono">{{ $credential->refresh_token_expires_at?->isFuture() ? $credential->refresh_token_expires_at->format('Y-m-d H:i') : '—' }}</dd>
                            </div>
                        </dl>

                        @if($credential->isThrottled())
                            <x-ui.alert variant="warning" class="mt-3 mb-0">
                                <i class="bi bi-hourglass-split"></i>
                                KSeF wstrzymał zapytania tej spółki do {{ $credential->throttled_until->format('H:i') }} (limit zapytań).
                            </x-ui.alert>
                        @elseif($credential->status === \App\Models\KsefCredential::STATUS_ERROR && $credential->last_error)
                            <x-ui.alert variant="danger" class="mt-3 mb-0">{{ $credential->last_error }}</x-ui.alert>
                        @endif

                        @if($canTest || $canDelete)
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                @if($canTest)
                                    <form method="POST" action="{{ route('companies.ksef.test', $company) }}" x-data="{ busy: false }" @submit="busy = true">
                                        @csrf
                                        <x-ui.button variant="ghost" type="submit" x-bind:disabled="busy">
                                            <span x-show="!busy"><i class="bi bi-plug"></i> Sprawdź połączenie</span>
                                            <span x-show="busy" x-cloak><span class="spinner-border spinner-border-sm me-1"></span> Loguję do KSeF…</span>
                                        </x-ui.button>
                                    </form>
                                @endif
                                @if($canDelete)
                                    <x-ui.delete-form
                                        :url="route('companies.ksef.destroy', $company)"
                                        message="Usunąć certyfikat KSeF tej spółki? Pobrane faktury zostaną w systemie."
                                        button-class=""
                                        button-variant="ghost"
                                        button-text="Usuń certyfikat"
                                    />
                                @endif
                            </div>
                        @endif
                    @endif
                </div>
            </x-ui.card>
        </div>

        {{-- Pobieranie --}}
        <div class="col-lg-5">
            <x-ui.card reveal class="h-100">
                <div class="card-body">
                    <h5 class="mb-3">Pobierz faktury kosztowe</h5>

                    @if($invoiceStats)
                        <div class="ksef-kpis mb-3">
                            <div class="ksef-kpi">
                                <span class="ksef-kpi__label">Faktur w systemie</span>
                                <span class="ksef-kpi__value font-mono">{{ (int) $invoiceStats->total }}</span>
                            </div>
                            <div class="ksef-kpi" title="Oryginalne XML dociągają się w tle, w limicie KSeF (ok. 60 na godzinę)">
                                <span class="ksef-kpi__label">XML w kolejce</span>
                                <span class="ksef-kpi__value font-mono">{{ (int) $invoiceStats->xml_pending }}</span>
                            </div>
                            <div class="ksef-kpi {{ (int) $invoiceStats->xml_failed > 0 ? 'ksef-kpi--warn' : '' }}">
                                <span class="ksef-kpi__label">XML z błędem</span>
                                <span class="ksef-kpi__value font-mono">{{ (int) $invoiceStats->xml_failed }}</span>
                            </div>
                        </div>
                    @endif

                    @if(! $credential)
                        <p class="text-muted mb-0">Najpierw skonfiguruj certyfikat.</p>
                    @elseif(! $canSync)
                        <p class="text-muted mb-0">Nie masz uprawnienia do pobierania faktur.</p>
                    @else
                        <form method="POST" action="{{ route('companies.ksef.sync', $company) }}" x-data="{ busy: false }" @submit="busy = true">
                            @csrf
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label small" for="ksef-date-from">Od</label>
                                    <input type="date" id="ksef-date-from" name="date_from" value="{{ old('date_from', $defaultFrom) }}" class="form-control form-control-sm @error('date_from') is-invalid @enderror" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small" for="ksef-date-to">Do</label>
                                    <input type="date" id="ksef-date-to" name="date_to" value="{{ old('date_to', $defaultTo) }}" class="form-control form-control-sm @error('date_to') is-invalid @enderror" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label small" for="ksef-date-type">Według daty</label>
                                    <select id="ksef-date-type" name="date_type" class="form-select form-select-sm">
                                        @foreach(\App\Models\KsefSyncRun::dateTypeOptions() as $value => $label)
                                            <option value="{{ $value }}" @selected(old('date_type', 'Issue') === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            @error('date_from') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            @error('date_to') <div class="text-danger small mt-1">{{ $message }}</div> @enderror

                            <x-ui.button variant="primary" type="submit" class="w-100 mt-3" x-bind:disabled="busy">
                                <span x-show="!busy"><i class="bi bi-cloud-download"></i> Pobierz z KSeF</span>
                                <span x-show="busy" x-cloak><span class="spinner-border spinner-border-sm me-1"></span> Pobieram…</span>
                            </x-ui.button>

                            <p class="text-muted small mt-2 mb-0">
                                Ponowne pobranie tego samego okresu tylko uzupełnia braki — faktur już zapisanych nie dubluje ani nie zmienia.
                                Maksymalnie rok na raz.
                            </p>
                        </form>
                    @endif
                </div>
            </x-ui.card>
        </div>

        {{-- Certyfikat --}}
        @if($canManage)
            <div class="col-12">
                <x-ui.card reveal>
                    <div class="card-body">
                        <h5 class="mb-1">{{ $credential ? 'Zmień certyfikat lub środowisko' : 'Wgraj certyfikat' }}</h5>
                        <p class="text-muted small mb-3">
                            Najwygodniejszy jest <strong>certyfikat KSeF</strong> (Aplikacja Podatnika KSeF → Certyfikaty, typ „uwierzytelnienie”) —
                            KSeF weryfikuje go od razu. Działa też pieczęć kwalifikowana spółki albo podpis kwalifikowany osoby z uprawnieniem
                            do faktur tej spółki. Plik czytamy w pamięci, a certyfikat i klucz zapisujemy w bazie zaszyfrowane.
                        </p>

                        @error('certificate')
                            <x-ui.alert variant="danger" class="mb-3">{{ $message }}</x-ui.alert>
                        @enderror

                        <form method="POST" action="{{ route('companies.ksef.update', $company) }}" enctype="multipart/form-data" x-data="{ format: @js($format), busy: false }" @submit="busy = true">
                            @csrf
                            @method('PUT')

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label" for="ksef-environment">Środowisko</label>
                                    <select id="ksef-environment" name="environment" class="form-select @error('environment') is-invalid @enderror">
                                        @foreach(\App\Models\KsefCredential::environmentOptions() as $value => $label)
                                            <option value="{{ $value }}" @selected(old('environment', $credential?->environment ?? 'test') === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">Testowe i demo nie mają mocy prawnej — tylko do sprawdzenia integracji.</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="ksef-subject">Identyfikacja podmiotu</label>
                                    <select id="ksef-subject" name="subject_identifier_type" class="form-select">
                                        @foreach(\App\Models\KsefCredential::subjectIdentifierOptions() as $value => $label)
                                            <option value="{{ $value }}" @selected(old('subject_identifier_type', $credential?->subject_identifier_type ?? 'certificateSubject') === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">Odcisk — gdy uprawnienia nadano na sam certyfikat, bez NIP/PESEL w jego danych.</div>
                                </div>
                                <div class="col-md-4">
                                    <span class="form-label d-block">Format pliku</span>
                                    <div class="btn-group w-100" role="group" aria-label="Format certyfikatu">
                                        <input type="radio" class="btn-check" name="certificate_format" id="ksef-format-pem" value="pem" x-model="format">
                                        <label class="btn btn-outline-secondary" for="ksef-format-pem">.crt + .key</label>
                                        <input type="radio" class="btn-check" name="certificate_format" id="ksef-format-p12" value="p12" x-model="format">
                                        <label class="btn btn-outline-secondary" for="ksef-format-p12">.p12 / .pfx</label>
                                    </div>
                                </div>

                                <template x-if="format === 'pem'">
                                    <div class="col-12">
                                        <div class="row g-3">
                                            <div class="col-md-4">
                                                <label class="form-label" for="ksef-cert-file">Certyfikat (.crt, .cer, .pem)</label>
                                                <input type="file" id="ksef-cert-file" name="certificate_file" accept=".crt,.cer,.pem,.der" class="form-control @error('certificate_file') is-invalid @enderror">
                                                @error('certificate_file') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="ksef-key-file">Klucz prywatny (.key, .pem)</label>
                                                <input type="file" id="ksef-key-file" name="private_key_file" accept=".key,.pem" class="form-control @error('private_key_file') is-invalid @enderror">
                                                @error('private_key_file') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="ksef-key-password">Hasło do klucza</label>
                                                <input type="password" id="ksef-key-password" name="private_key_password" class="form-control" autocomplete="new-password" placeholder="Jeśli klucz jest zaszyfrowany">
                                            </div>
                                        </div>
                                    </div>
                                </template>

                                <template x-if="format === 'p12'">
                                    <div class="col-12">
                                        <div class="row g-3">
                                            <div class="col-md-8">
                                                <label class="form-label" for="ksef-p12-file">Plik .p12 / .pfx</label>
                                                <input type="file" id="ksef-p12-file" name="p12_file" accept=".p12,.pfx" class="form-control @error('p12_file') is-invalid @enderror">
                                                @error('p12_file') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="ksef-p12-password">Hasło do pliku</label>
                                                <input type="password" id="ksef-p12-password" name="p12_password" class="form-control" autocomplete="new-password">
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                                <x-ui.button variant="primary" type="submit" x-bind:disabled="busy">
                                    <span x-show="!busy"><i class="bi bi-shield-lock"></i> Zapisz i sprawdź połączenie</span>
                                    <span x-show="busy" x-cloak><span class="spinner-border spinner-border-sm me-1"></span> Zapisuję i loguję…</span>
                                </x-ui.button>
                                @if($credential)
                                    <span class="text-muted small">Bez nowych plików zmienisz tylko środowisko lub identyfikację — certyfikat zostaje.</span>
                                @endif
                            </div>
                        </form>
                    </div>
                </x-ui.card>
            </div>
        @endif

        {{-- Historia --}}
        <div class="col-12">
            <x-ui.card reveal>
                <div class="card-body">
                    <h5 class="mb-3">Historia pobrań</h5>

                    @if($runs->isEmpty())
                        <x-ui.empty-state icon="clock-history" message="Jeszcze nic nie pobierano z KSeF dla tej spółki." />
                    @else
                        <div class="table-responsive" data-cl-reveal-rows>
                            <table class="table align-middle mb-0 ksef-runs">
                                <thead>
                                    <tr>
                                        <th>Kiedy</th>
                                        <th>Okres</th>
                                        <th>Według</th>
                                        <th class="text-end">Znaleziono</th>
                                        <th class="text-end">Nowych</th>
                                        <th class="text-end">Już były</th>
                                        <th>Status</th>
                                        <th>Kto</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($runs as $run)
                                        <tr>
                                            <td class="font-mono small">{{ $run->created_at->format('Y-m-d H:i') }}</td>
                                            <td class="font-mono small text-nowrap">{{ $run->date_from->format('d.m.Y') }} – {{ $run->date_to->format('d.m.Y') }}</td>
                                            <td class="small">{{ \App\Models\KsefSyncRun::dateTypeOptions()[$run->date_type] ?? $run->date_type }}</td>
                                            <td class="text-end font-mono">{{ $run->found_count }}</td>
                                            <td class="text-end font-mono">{{ $run->created_count }}</td>
                                            <td class="text-end font-mono text-muted">{{ $run->existing_count }}</td>
                                            <td>
                                                <x-ui.badge variant="{{ $run->statusBadgeVariant() }}">{{ $run->statusLabel() }}</x-ui.badge>
                                                @if($run->error)
                                                    <div class="small text-danger mt-1">{{ \Illuminate\Support\Str::limit($run->error, 160) }}</div>
                                                @endif
                                            </td>
                                            <td class="small">{{ $run->triggeredBy?->name ?? 'system' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </x-ui.card>
        </div>
    </div>

    {{-- Vite bywa wyłączony — style krytyczne dla czytelności lokalnie. --}}
    <style>
        .ksef-facts {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem 1.25rem;
        }
        .ksef-facts__wide { grid-column: 1 / -1; }
        .ksef-facts dt {
            font-size: 0.66rem;
            font-weight: 650;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 0.15rem;
        }
        .ksef-facts dd { margin: 0; }
        @media (max-width: 575.98px) {
            .ksef-facts { grid-template-columns: 1fr; }
        }
        .ksef-kpis {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.5rem;
        }
        .ksef-kpi {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
            min-width: 0;
            padding: 0.55rem 0.75rem;
            border: 1px solid var(--glass-border);
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.03);
        }
        .ksef-kpi__label {
            font-size: 0.62rem;
            font-weight: 650;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--text-muted);
        }
        .ksef-kpi__value { font-size: 1.15rem; font-weight: 600; }
        .ksef-kpi--warn .ksef-kpi__value { color: #fbbf24; }
    </style>
</x-app-layout>
