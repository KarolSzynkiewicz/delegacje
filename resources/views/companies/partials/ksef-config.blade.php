@php
    $permissions = app(\App\Services\RoutePermissionService::class);
    $user = auth()->user();
    $can = fn (string $route) => ($permission = $permissions->getPermissionForRoute($route)) === null || $user?->hasPermission($permission);
    $canManage = $can('companies.ksef.update');
    $canDelete = $can('companies.ksef.destroy');
    $canTest = $can('companies.ksef.test');
    $format = old('certificate_format', 'pem');
    $appIsProduction = app()->isProduction();
    $selectableEnvironments = \App\Models\KsefCredential::selectableEnvironmentOptions();
    $defaultEnvironment = old(
        'environment',
        $credential && array_key_exists($credential->environment, $selectableEnvironments)
            ? $credential->environment
            : \App\Models\KsefCredential::defaultEnvironment()
    );
    $credentialBlockedOnProd = $credential
        && $appIsProduction
        && ! \App\Models\KsefCredential::isEnvironmentAllowed($credential->environment);
    $connected = $credential?->status === \App\Models\KsefCredential::STATUS_CONNECTED;
    $envApps = [];
    foreach ($selectableEnvironments as $key => $label) {
        $url = (string) config("ksef.environments.{$key}.taxpayer_app_url");
        $envApps[$key] = [
            'label' => $label,
            'url' => $url,
            'host' => parse_url($url, PHP_URL_HOST) ?: $url,
        ];
    }
    $guideHost = $envApps[$defaultEnvironment]['host'] ?? '';
    $guideAppUrl = $envApps[$defaultEnvironment]['url'] ?? '#';
    $initialStep = 0;
    if ($errors->hasAny(['certificate', 'certificate_file', 'private_key_file', 'p12_file', 'p12_password', 'environment', 'subject_identifier_type'])) {
        $initialStep = 3;
    } elseif ($connected) {
        $initialStep = 4;
    } elseif ($credential) {
        $initialStep = 3;
    }
    $steps = [
        ['Świat', 'Wybierz środowisko'],
        ['Wejście', 'Wejdź jako spółka'],
        ['Certyfikat', 'Wygeneruj certyfikat'],
        ['Pliki', 'Wgraj pliki'],
        ['Połączenie', 'Sprawdź, czy działa'],
    ];
    $certName = 'ChronoLogic '.now()->format('Y-m');
@endphp

<div
    class="ksef-quest"
    x-data="{
        step: {{ (int) $initialStep }},
        format: @js($format),
        env: @js($defaultEnvironment),
        apps: @js($envApps),
        busy: false,
        hasCredential: @js((bool) $credential),
        connected: @js((bool) $connected),
        companyId: @js($company->id),
        done: {},
        init() {
            try {
                const raw = localStorage.getItem('ksef-setup-' + this.companyId);
                this.done = raw ? JSON.parse(raw) : {};
            } catch (e) {
                this.done = {};
            }
        },
        persist() {
            try { localStorage.setItem('ksef-setup-' + this.companyId, JSON.stringify(this.done)); } catch (e) {}
        },
        isDone(i) {
            if (this.connected) return true;
            if (i === 3) return this.hasCredential;
            if (i === 4) return false;
            if (this.hasCredential) return true;
            return !!this.done[String(i)];
        },
        cleared() {
            let n = 0;
            for (let i = 0; i < 5; i++) if (this.isDone(i)) n++;
            return n;
        },
        go(i) { this.step = i; },
        next() {
            this.done[String(this.step)] = true;
            this.persist();
            if (this.step < 4) this.step++;
        },
        back() { if (this.step > 0) this.step--; }
    }"
>
    @unless($company->requiresKsef())
        <x-ui.card reveal>
            <div class="card-body">
                <div class="ksef-quest__kicker">KSeF</div>
                <h2 class="ksef-quest__title">Poza KSeF</h2>
                <p class="ksef-quest__lead mb-3">
                    Ta spółka jest oznaczona jako zagraniczna / bez obowiązku KSeF.
                    Impek nie liczy jej w imporcie faktur. Możesz to zmienić w danych spółki.
                </p>
                <x-ui.button variant="ghost" href="{{ route('companies.edit', $company) }}" class="btn-sm">
                    <i class="bi bi-pencil me-1"></i> Edytuj spółkę
                </x-ui.button>
            </div>
        </x-ui.card>
    @else
    <x-ui.card reveal>
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <div class="ksef-quest__kicker">Setup spółki</div>
                    <h2 class="ksef-quest__title">Podłącz KSeF</h2>
                    <p class="ksef-quest__lead mb-0">
                        Pięć krótkich kroków, tak jak w Aplikacji Podatnika.
                        Na końcu ta spółka sama loguje się do KSeF.
                    </p>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    @if($appIsProduction)
                        <x-ui.badge variant="warning">Tylko produkcja KSeF</x-ui.badge>
                    @endif
                    @if($credential)
                        <x-ui.badge variant="{{ $credential->statusBadgeVariant() }}">{{ $credential->statusLabel() }}</x-ui.badge>
                    @else
                        <x-ui.badge variant="secondary">Jeszcze niepodłączona</x-ui.badge>
                    @endif
                    <x-ui.button
                        variant="ghost"
                        href="{{ route('ksef-invoices.index', ['companyFilter' => $company->id]) }}"
                        routeName="ksef-invoices.index"
                        class="btn-sm"
                    >
                        <i class="bi bi-file-earmark-text me-1"></i> Faktury spółki
                    </x-ui.button>
                </div>
            </div>

            <div class="ksef-bar" role="progressbar" :aria-valuenow="cleared()" aria-valuemin="0" aria-valuemax="5" :aria-valuetext="cleared() + ' z 5 kroków gotowych'">
                <span :style="'width: ' + (cleared() / 5 * 100) + '%'"></span>
            </div>
            <div class="ksef-quest__count font-mono" x-text="cleared() + ' / 5 gotowe'"></div>

            <ol class="ksef-path">
                @foreach($steps as $index => [$short, $long])
                    <li>
                        <button
                            type="button"
                            class="ksef-path__btn"
                            @click="go({{ $index }})"
                            :class="{ 'is-on': step === {{ $index }}, 'is-done': isDone({{ $index }}) }"
                            :aria-current="step === {{ $index }} ? 'step' : false"
                        >
                            <span class="ksef-path__n">
                                <span x-show="!isDone({{ $index }})">{{ $index + 1 }}</span>
                                <i class="bi bi-check-lg" x-show="isDone({{ $index }})" x-cloak></i>
                            </span>
                            <span class="ksef-path__label">{{ $short }}</span>
                        </button>
                    </li>
                @endforeach
            </ol>

            <form method="POST" action="{{ route('companies.ksef.update', $company) }}" enctype="multipart/form-data" @submit="busy = true">
                @csrf
                @method('PUT')

                <div class="ksef-stage" x-show="step === 0" x-cloak x-transition.opacity.duration.300ms>
                    <div class="ksef-stage__kicker">Krok 1 z 5</div>
                    <h3 class="ksef-stage__title">{{ $steps[0][1] }}</h3>
                    @if($appIsProduction)
                        <p>Tu łączysz spółkę tylko z produkcyjnym KSeF. Certyfikat musi pochodzić z produkcyjnej Aplikacji Podatnika — testowy tu nie wejdzie.</p>
                    @else
                        <p>KSeF ma osobne środowiska. Certyfikat działa tylko w tym, w którym go wygenerujesz. Testowy nie wejdzie na produkcję i odwrotnie.</p>
                    @endif

                    <div class="ksef-stage__control">
                        <label class="form-label" for="ksef-environment">Środowisko</label>
                        @if(count($selectableEnvironments) === 1)
                            @php($onlyEnv = array_key_first($selectableEnvironments))
                            <input type="hidden" name="environment" value="{{ $onlyEnv }}">
                            <input type="text" id="ksef-environment" class="form-control" value="{{ $selectableEnvironments[$onlyEnv] }}" disabled readonly>
                        @else
                            <select id="ksef-environment" name="environment" class="form-select @error('environment') is-invalid @enderror" x-model="env" @disabled(! $canManage)>
                                @foreach($selectableEnvironments as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('environment') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            <div class="form-text">Test i demo nie mają mocy prawnej. Służą do sprawdzenia, czy połączenie działa.</div>
                        @endif
                    </div>

                    <a class="btn btn-outline-secondary mt-3" href="{{ $guideAppUrl }}" target="_blank" rel="noopener noreferrer" x-bind:href="apps[env] ? apps[env].url : @js($guideAppUrl)">
                        <i class="bi bi-box-arrow-up-right me-1"></i>
                        Otwórz <span class="font-mono" x-text="apps[env] ? apps[env].host : @js($guideHost)">{{ $guideHost }}</span>
                    </a>

                    <div class="ksef-stage__nav">
                        <span></span>
                        <button type="button" class="btn btn-primary" @click="next()">Dalej <i class="bi bi-arrow-right ms-1"></i></button>
                    </div>
                </div>

                <div class="ksef-stage" x-show="step === 1" x-cloak x-transition.opacity.duration.300ms>
                    <div class="ksef-stage__kicker">Krok 2 z 5</div>
                    <h3 class="ksef-stage__title">{{ $steps[1][1] }}</h3>
                    <p>W Aplikacji Podatnika zaloguj się przez <strong>login.gov.pl</strong> — Profil Zaufany, mObywatel albo bank. Możesz też użyć certyfikatu kwalifikowanego albo pieczęci spółki.</p>
                    <p class="mb-2">Jako kontekst wybierz <strong>NIP</strong> i wpisz numer tej spółki. ChronoLogic będzie wchodzić do KSeF właśnie jako ona.</p>
                    @if($company->nip)
                        <div class="ksef-nip font-mono">{{ $company->nip }}</div>
                    @else
                        <x-ui.alert variant="warning" class="mb-0">Uzupełnij NIP w danych spółki. Bez niego KSeF nie wie, w czyim imieniu się logujemy.</x-ui.alert>
                    @endif
                    <div class="mt-3">
                        <a class="btn btn-outline-secondary" href="{{ $guideAppUrl }}" target="_blank" rel="noopener noreferrer" x-bind:href="apps[env] ? apps[env].url : @js($guideAppUrl)">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Otwórz aplikację
                        </a>
                    </div>
                    <div class="ksef-stage__nav">
                        <button type="button" class="btn btn-outline-secondary" @click="back()">Wstecz</button>
                        <button type="button" class="btn btn-primary" @click="next()">Dalej <i class="bi bi-arrow-right ms-1"></i></button>
                    </div>
                </div>

                <div class="ksef-stage" x-show="step === 2" x-cloak x-transition.opacity.duration.300ms>
                    <div class="ksef-stage__kicker">Krok 3 z 5</div>
                    <h3 class="ksef-stage__title">{{ $steps[2][1] }}</h3>
                    <p>To ma być certyfikat do logowania programu, nie do kodów QR na fakturze.</p>
                    <div class="ksef-obj" data-cl-reveal-items>
                        <article>
                            <span class="ksef-obj__n">01</span>
                            <div>
                                <strong>Złóż wniosek</strong>
                                <p>W menu wybierz <em>Wnioskuj o certyfikat</em>. Nazwa, na przykład <span class="font-mono">{{ $certName }}</span>. Hasło do klucza: 15–32 znaki, wielka i mała litera, cyfra i znak specjalny. Kliknij <em>Generuj</em>.</p>
                            </div>
                        </article>
                        <article>
                            <span class="ksef-obj__n">02</span>
                            <div>
                                <strong>Schowaj plik .key</strong>
                                <p>Klucz prywatny pobierze się od razu. Hasła nie da się odzyskać. Zapisz je w menedżerze haseł, zanim pójdziesz dalej.</p>
                            </div>
                        </article>
                        <article>
                            <span class="ksef-obj__n">03</span>
                            <div>
                                <strong>Wybierz logowanie, nie offline</strong>
                                <p>Przeznaczenie: <em>Uwierzytelnienie w systemie KSeF</em>. Certyfikatu offline nie bierz — służy tylko do kodów QR. Wyślij wniosek. Gdy status to „wydany”, pobierz plik <span class="font-mono">.crt</span>.</p>
                            </div>
                        </article>
                    </div>
                    <p class="text-muted small mt-3 mb-0">Zamiast tego certyfikatu możesz później wgrać pieczęć kwalifikowaną spółki albo podpis osoby, która w KSeF ma uprawnienie do faktur tej spółki.</p>
                    <div class="ksef-stage__nav">
                        <button type="button" class="btn btn-outline-secondary" @click="back()">Wstecz</button>
                        <button type="button" class="btn btn-primary" @click="next()">Mam pliki, dalej <i class="bi bi-arrow-right ms-1"></i></button>
                    </div>
                </div>

                <div class="ksef-stage" x-show="step === 3" x-cloak x-transition.opacity.duration.300ms>
                    <div class="ksef-stage__kicker">Krok 4 z 5</div>
                    <h3 class="ksef-stage__title">{{ $steps[3][1] }}</h3>
                    @if($canManage)
                        <p>Wgraj parę <span class="font-mono">.crt</span> i <span class="font-mono">.key</span>. Albo jeden plik <span class="font-mono">.p12</span>, jeśli sam je spakujesz. Czytamy je tylko w pamięci, a w bazie leżą zaszyfrowane.</p>

                        @error('certificate')
                            <x-ui.alert variant="danger" class="mb-3">{{ $message }}</x-ui.alert>
                        @enderror

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="ksef-subject">Jak KSeF rozpozna ten certyfikat</label>
                                <select id="ksef-subject" name="subject_identifier_type" class="form-select">
                                    @foreach(\App\Models\KsefCredential::subjectIdentifierOptions() as $value => $label)
                                        <option value="{{ $value }}" @selected(old('subject_identifier_type', $credential?->subject_identifier_type ?? 'certificateSubject') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Odcisk wybierz tylko wtedy, gdy uprawnienie nadano na sam certyfikat, bez NIP w jego danych.</div>
                            </div>
                            <div class="col-md-6">
                                <span class="form-label d-block">Co masz na dysku</span>
                                <div class="btn-group w-100" role="group" aria-label="Format certyfikatu">
                                    <input type="radio" class="btn-check" name="certificate_format" id="ksef-format-pem" value="pem" x-model="format">
                                    <label class="btn btn-outline-secondary" for="ksef-format-pem">.crt + .key</label>
                                    <input type="radio" class="btn-check" name="certificate_format" id="ksef-format-p12" value="p12" x-model="format">
                                    <label class="btn btn-outline-secondary" for="ksef-format-p12">.p12 / .pfx</label>
                                </div>
                                <div class="form-text">Z Aplikacji Podatnika zwykle masz osobno .crt i .key.</div>
                            </div>

                            <template x-if="format === 'pem'">
                                <div class="col-12">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label" for="ksef-cert-file">Certyfikat (.crt)</label>
                                        <input type="file" id="ksef-cert-file" name="certificate_file" accept=".crt,.cer,.pem,.der" class="form-control @error('certificate_file') is-invalid @enderror">
                                        @error('certificate_file') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label" for="ksef-key-file">Klucz prywatny (.key)</label>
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

                        <div class="ksef-stage__nav">
                            <button type="button" class="btn btn-outline-secondary" @click="back()">Wstecz</button>
                            <x-ui.button variant="primary" type="submit" x-bind:disabled="busy">
                                <span x-show="!busy"><i class="bi bi-shield-lock"></i> Zapisz i sprawdź połączenie</span>
                                <span x-show="busy" x-cloak><span class="spinner-border spinner-border-sm me-1"></span> Zapisuję i loguję…</span>
                            </x-ui.button>
                        </div>
                        @if($credential)
                            <p class="text-muted small mb-0">
                                @if($credentialBlockedOnProd)
                                    Możesz zapisać samo środowisko produkcyjne. Bez nowych plików zostaje dotychczasowy certyfikat — musi być z produkcji KSeF.
                                @else
                                    Bez nowych plików zmienisz tylko środowisko albo sposób rozpoznania. Certyfikat zostaje.
                                @endif
                            </p>
                        @endif
                    @else
                        <p class="mb-0">Nie masz uprawnienia, żeby wgrać certyfikat. Możesz przejść kroki i zobaczyć, co jest już podłączone.</p>
                        <div class="ksef-stage__nav">
                            <button type="button" class="btn btn-outline-secondary" @click="back()">Wstecz</button>
                            <button type="button" class="btn btn-primary" @click="next()">Dalej</button>
                        </div>
                    @endif
                </div>
            </form>

            <div class="ksef-stage" x-show="step === 4" x-cloak x-transition.opacity.duration.300ms>
                <div class="ksef-stage__kicker">Krok 5 z 5</div>
                <h3 class="ksef-stage__title">{{ $steps[4][1] }}</h3>

                @if(! $credential)
                    <p>Połączenia jeszcze nie ma. Wróć do plików i wgraj certyfikat — wtedy sprawdzimy logowanie za Ciebie.</p>
                    <button type="button" class="btn btn-primary" @click="go(3)">Wróć do plików</button>
                @else
                    @if($connected)
                        <p>Działa. Spółka loguje się do KSeF{{ $credential->isProduction() ? '' : ' ('.$credential->environmentLabel().')' }} w kontekście NIP <span class="font-mono">{{ $company->nip }}</span>.</p>
                    @else
                        <p>Certyfikat jest zapisany, ale logowanie jeszcze nie przeszło. Sprawdź połączenie albo wgraj inną parę plików.</p>
                    @endif

                    @if($credentialBlockedOnProd)
                        <x-ui.alert variant="danger">
                            Zapisane środowisko to <strong>{{ $credential->environmentLabel() }}</strong>. Na produkcji ChronoLogic wolno użyć tylko produkcyjnego KSeF.
                            Wróć do pierwszego kroku, ustaw produkcję i wgraj certyfikat z <span class="font-mono">ap.ksef.mf.gov.pl</span>.
                        </x-ui.alert>
                    @elseif($credential->isThrottled())
                        <x-ui.alert variant="warning">
                            <i class="bi bi-hourglass-split"></i>
                            KSeF wstrzymał zapytania tej spółki do {{ $credential->throttled_until->format('H:i') }}. To limit zapytań, nie błąd certyfikatu.
                        </x-ui.alert>
                    @elseif($credential->status === \App\Models\KsefCredential::STATUS_ERROR && $credential->last_error)
                        <x-ui.alert variant="danger">{{ $credential->last_error }}</x-ui.alert>
                    @endif

                    <dl class="ksef-facts">
                        <div>
                            <dt>Kontekst</dt>
                            <dd class="font-mono">{{ $company->nip ?: '—' }}</dd>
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
                            <dt>Ostatnie logowanie</dt>
                            <dd class="font-mono">{{ $credential->last_verified_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                        </div>
                        <div class="ksef-facts__wide">
                            <dt>Odcisk</dt>
                            <dd class="font-mono small text-break">{{ $credential->certificate_fingerprint }}</dd>
                        </div>
                    </dl>

                    @if(($canTest && ! $credentialBlockedOnProd) || $canDelete)
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            @if($canTest && ! $credentialBlockedOnProd)
                                <form method="POST" action="{{ route('companies.ksef.test', $company) }}" x-data="{ busy: false }" @submit="busy = true">
                                    @csrf
                                    <x-ui.button variant="ghost" type="submit" x-bind:disabled="busy">
                                        <span x-show="!busy"><i class="bi bi-plug"></i> Sprawdź jeszcze raz</span>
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

                <div class="ksef-stage__nav">
                    <button type="button" class="btn btn-outline-secondary" @click="back()">Wstecz</button>
                    <span></span>
                </div>
            </div>
        </div>
    </x-ui.card>

    <x-ui.card reveal class="mt-3">
        <div class="card-body">
            <h3 class="ksef-quest__sub">Historia pobrań</h3>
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
    @endunless
</div>

<style>
    .ksef-quest__kicker {
        font-size: 0.66rem;
        font-weight: 650;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: var(--text-muted);
    }
    .ksef-quest__title {
        margin: 0.15rem 0 0.35rem;
        font-size: 1.65rem;
        font-weight: 650;
        letter-spacing: -0.03em;
    }
    .ksef-quest__lead {
        max-width: 36rem;
        color: var(--text-muted);
    }
    .ksef-quest__sub {
        margin: 0 0 0.85rem;
        font-size: 1rem;
        font-weight: 650;
    }
    .ksef-quest__count {
        margin: -0.35rem 0 0.85rem;
        font-size: 0.75rem;
        color: var(--text-muted);
    }
    .ksef-bar {
        height: 4px;
        border-radius: 99px;
        background: rgba(255, 255, 255, 0.08);
        overflow: hidden;
    }
    .ksef-bar > span {
        display: block;
        height: 100%;
        width: 0;
        border-radius: inherit;
        background: linear-gradient(90deg, var(--primary), var(--accent));
        transition: width 0.45s ease;
    }
    .ksef-path {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 0.35rem;
        list-style: none;
        padding: 0;
        margin: 0 0 1rem;
        position: relative;
    }
    .ksef-path::before {
        content: "";
        position: absolute;
        left: 8%;
        right: 8%;
        top: 1.05rem;
        height: 2px;
        background: rgba(255, 255, 255, 0.08);
    }
    .ksef-path__btn {
        position: relative;
        z-index: 1;
        width: 100%;
        border: 0;
        background: transparent;
        color: var(--text-muted);
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.35rem;
        padding: 0;
        font-size: 0.72rem;
        font-weight: 650;
    }
    .ksef-path__n {
        width: 2.15rem;
        height: 2.15rem;
        border-radius: 999px;
        display: grid;
        place-items: center;
        border: 1px solid var(--glass-border);
        background: #0d121e;
        font-family: 'JetBrains Mono', ui-monospace, monospace;
        font-size: 0.8rem;
        color: var(--text-main);
    }
    .ksef-path__btn.is-on .ksef-path__n {
        background: linear-gradient(135deg, var(--primary), var(--accent));
        border-color: transparent;
        color: #fff;
    }
    .ksef-path__btn.is-done .ksef-path__n {
        color: #86efac;
        border-color: rgba(134, 239, 172, 0.45);
    }
    .ksef-path__btn.is-on.is-done .ksef-path__n { color: #fff; }
    .ksef-stage {
        border: 1px solid var(--glass-border);
        border-radius: 18px;
        padding: 1.15rem 1.2rem 1rem;
        background: rgba(255, 255, 255, 0.03);
    }
    .ksef-stage__kicker {
        font-size: 0.66rem;
        font-weight: 650;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: var(--text-muted);
    }
    .ksef-stage__title {
        margin: 0.15rem 0 0.55rem;
        font-size: 1.28rem;
        font-weight: 650;
        letter-spacing: -0.02em;
    }
    .ksef-stage p { color: var(--text-muted); }
    .ksef-stage strong,
    .ksef-stage em { color: var(--text-main); font-style: normal; }
    .ksef-stage__control { max-width: 28rem; }
    .ksef-stage__nav {
        display: flex;
        justify-content: space-between;
        gap: 0.75rem;
        margin-top: 1.1rem;
    }
    .ksef-nip {
        display: inline-block;
        padding: 0.45rem 0.75rem;
        border-radius: 12px;
        border: 1px dashed rgba(59, 130, 246, 0.5);
        font-size: 1.15rem;
        letter-spacing: 0.04em;
        color: var(--text-main);
    }
    .ksef-obj { display: grid; gap: 0.6rem; }
    .ksef-obj article {
        display: grid;
        grid-template-columns: auto 1fr;
        gap: 0.75rem;
        align-items: start;
        padding: 0.75rem 0.85rem;
        border-radius: 14px;
        border: 1px solid var(--glass-border);
        background: rgba(255, 255, 255, 0.025);
    }
    .ksef-obj__n {
        font-family: 'JetBrains Mono', ui-monospace, monospace;
        font-size: 0.75rem;
        color: var(--primary);
        padding-top: 0.15rem;
    }
    .ksef-obj p { margin: 0.2rem 0 0; }
    .ksef-facts {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.75rem 1.25rem;
        margin: 0;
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
    .ksef-facts dd { margin: 0; color: var(--text-main); }
    @media (max-width: 575.98px) {
        .ksef-path { grid-template-columns: repeat(5, minmax(0, 1fr)); }
        .ksef-path__label { display: none; }
        .ksef-facts { grid-template-columns: 1fr; }
        .ksef-quest__title { font-size: 1.35rem; }
    }
    @media (prefers-reduced-motion: reduce) {
        .ksef-bar > span { transition: none; }
    }
</style>
