<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Akcje Systemowe" />
    </x-slot>

    <div class="container-xxl">
        @if (session('success'))
            <x-ui.alert variant="success" dismissible class="mb-3">
                {{ session('success') }}
            </x-ui.alert>
        @endif

        @if (session('error'))
            <x-ui.alert variant="danger" dismissible class="mb-3">
                {{ session('error') }}
            </x-ui.alert>
        @endif

        <x-ui.card class="mb-4">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
                <div>
                    <h5 class="mb-2">
                        <i class="bi bi-files text-warning"></i>
                        Połącz dokumenty
                    </h5>
                    <p class="text-muted mb-0 small">
                        Kopiuje wpisy ze starych typów na nowy typ i przypisuje spółkę.
                        Oryginały zostają. Plik dostaje drugą nazwę, więc późniejsze usunięcie źródła go nie zabiera.
                    </p>
                </div>
                <x-ui.button
                    variant="warning"
                    href="{{ route('system-actions.documents.merge') }}"
                    routeName="system-actions.documents.merge"
                    class="flex-shrink-0"
                >
                    Połącz dokumenty
                </x-ui.button>
            </div>
        </x-ui.card>

        <x-ui.card class="mb-4">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
                <div>
                    <h5 class="mb-2">
                        <i class="bi bi-trash text-danger"></i>
                        Usuń dokument i dzieci
                    </h5>
                    <p class="text-muted mb-0 small">
                        Kasuje typ ze słownika razem z wpisami pracowników i ich plikami.
                        Kopie na innym typie zostają.
                    </p>
                </div>
                <x-ui.button
                    variant="danger"
                    href="{{ route('system-actions.documents.destroy') }}"
                    routeName="system-actions.documents.destroy"
                    class="flex-shrink-0"
                >
                    Usuń dokument i dzieci
                </x-ui.button>
            </div>
        </x-ui.card>

        <div class="row">
            <div class="col-lg-8">
                <x-ui.card label="Cache i Optymalizacja">
                    <p class="text-muted mb-4">
                        Zarządzaj cache aplikacji i uprawnieniami. Czyszczenie cache może pomóc rozwiązać problemy z uprawnieniami, widokami i route.
                    </p>

                    <!-- Synchronizacja uprawnień -->
                    <div class="border rounded p-3 mb-3 bg-light">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="flex-grow-1">
                                <h5 class="mb-2">
                                    <i class="bi bi-shield-check text-success"></i>
                                    Synchronizuj uprawnienia
                                </h5>
                                <p class="text-muted mb-0 small">
                                    <strong>⚡ Produkcja:</strong> Synchronizuje uprawnienia z routes do bazy danych. 
                                    <strong>Użyj po każdym deploy!</strong>
                                </p>
                            </div>
                            <form method="POST" action="{{ route('system-actions.sync-permissions') }}" class="ms-3">
                                @csrf
                                <x-ui.button 
                                    variant="success" 
                                    type="submit"
                                >
                                    <i class="bi bi-shield-check"></i> Synchronizuj
                                </x-ui.button>
                            </form>
                        </div>
                    </div>

                    <!-- Lekkie czyszczenie - tylko uprawnienia i route -->
                    <div class="border rounded p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="flex-grow-1">
                                <h5 class="mb-2">
                                    <i class="bi bi-arrow-clockwise text-primary"></i>
                                    Odśwież uprawnienia i route
                                </h5>
                                <p class="text-muted mb-0 small">
                                    <strong>Zalecane:</strong> Usuwa cache uprawnień i route. Szybkie i bezpieczne.
                                </p>
                            </div>
                            <form method="POST" action="{{ route('system-actions.clear-permissions') }}" class="ms-3">
                                @csrf
                                <x-ui.button 
                                    variant="primary" 
                                    type="submit"
                                >
                                    <i class="bi bi-arrow-clockwise"></i> Odśwież
                                </x-ui.button>
                            </form>
                        </div>
                    </div>

                    <!-- Pełne czyszczenie - wszystko -->
                    <div class="border rounded p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="flex-grow-1">
                                <h5 class="mb-2">
                                    <i class="bi bi-trash text-danger"></i>
                                    Wyczyść wszystkie cache
                                </h5>
                                <p class="text-muted mb-0 small">
                                    Usuwa wszystkie cache: optimize, permissions, views, routes, cache aplikacji. Może chwilowo spowolnić aplikację.
                                </p>
                            </div>
                            <form method="POST" action="{{ route('system-actions.clear-cache') }}" class="ms-3">
                                @csrf
                                <x-ui.button 
                                    variant="danger" 
                                    type="submit"
                                    onclick="return confirm('Czy na pewno chcesz wyczyścić wszystkie cache? Aplikacja może być chwilowo wolniejsza.')"
                                >
                                    <i class="bi bi-trash"></i> Wyczyść
                                </x-ui.button>
                            </form>
                        </div>
                    </div>

                    @if(!app()->environment('production'))
                        <!-- Seedowanie bazy danych - tylko nie-prod -->
                        <div class="border rounded p-3 bg-info bg-opacity-10">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="flex-grow-1">
                                    <h5 class="mb-2">
                                        <i class="bi bi-database-add text-info"></i>
                                        Seeduj bazę danych
                                    </h5>
                                    <p class="text-muted mb-0 small">
                                        <strong>🌱 Tylko nie-prod:</strong> Uruchamia seedery bazy danych. 
                                        <strong class="text-danger">UWAGA: Może nadpisać istniejące dane!</strong>
                                    </p>
                                </div>
                                <form method="POST" action="{{ route('system-actions.seed-database') }}" class="ms-3">
                                    @csrf
                                    <x-ui.button 
                                        variant="info" 
                                        type="submit"
                                        onclick="return confirm('⚠️ UWAGA: To nadpisze dane w bazie! Czy na pewno chcesz uruchomić seedery?')"
                                    >
                                        <i class="bi bi-database-add"></i> Seeduj
                                    </x-ui.button>
                                </form>
                            </div>
                        </div>
                    @endif
                </x-ui.card>
            </div>

            <div class="col-lg-8 mt-4">
                <x-ui.card label="Rekrutacja">
                    <p class="text-muted mb-4">
                        Narzędzia do utrzymania spójności bazy kandydatów z bazą pracowników.
                    </p>

                    <div class="border rounded p-3 mb-0 bg-success bg-opacity-10">
                        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                            <div class="flex-grow-1">
                                <h5 class="mb-2">
                                    <i class="bi bi-people text-success"></i>
                                    Synchronizuj zatrudnionych (pracownicy → kandydaci)
                                </h5>
                                <p class="text-muted mb-0 small">
                                    Porównuje numery telefonów pracowników z kandydatami (z normalizacją jak w rekrutacji).
                                    Pokazuje podgląd: <em>brak w bazie</em>, <em>niezatrudniony</em>, <em>już zatrudniony</em>,
                                    a następnie tworzy / oznacza procesy w statusie <strong>Zatrudniony</strong>.
                                    Idempotentna.
                                </p>
                            </div>
                            <div class="flex-shrink-0">
                                <livewire:employee-candidate-hire-sync wire:key="employee-candidate-hire-sync" />
                            </div>
                        </div>
                    </div>

                    <div class="border rounded p-3 mt-3 mb-0 bg-primary bg-opacity-10">
                        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                            <div class="flex-grow-1">
                                <h5 class="mb-2">
                                    <i class="bi bi-person-lines-fill text-primary"></i>
                                    Import pełnego profilu kandydata
                                </h5>
                                <p class="text-muted mb-0 small">
                                    Import z gotowego CSV o ustalonym schemacie (kandydat + lead + proces + notatki + rola) —
                                    do jednorazowych migracji historycznych baz kandydatów. Wzbogaca istniejących kandydatów
                                    bez nadpisywania danych i ponownie wykorzystuje procesy już wpisane przez codzienny import MBS,
                                    dzięki czemu jest bezpieczny do ponownego uruchomienia na tym samym pliku.
                                </p>
                            </div>
                            <div class="flex-shrink-0">
                                <livewire:candidate-base-import wire:key="candidate-base-import" />
                            </div>
                        </div>
                    </div>
                </x-ui.card>
            </div>

            <div class="col-lg-8 mt-4">
                <x-ui.card label="Backup danych">
                    <p class="text-muted mb-4">
                        Pobierz pełny backup wszystkich danych z bazy danych jako plik JSON. Backup zawiera wszystkie rekordy ze wszystkich tabel — bez plików graficznych przechowywanych na dysku.
                    </p>

                    <div class="border rounded p-3 bg-success bg-opacity-10">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="flex-grow-1">
                                <h5 class="mb-2">
                                    <i class="bi bi-download text-success"></i>
                                    Pobierz backup bazy danych
                                </h5>
                                <p class="text-muted mb-0 small">
                                    Eksportuje wszystkie tabele do pliku <code>.json</code>.
                                    Może chwilę potrwać przy dużej bazie.
                                    <strong>Przechowuj w bezpiecznym miejscu!</strong>
                                </p>
                            </div>
                            <a href="{{ route('system-actions.backup-database') }}"
                               class="btn btn-success ms-3"
                               onclick="return confirm('Wygenerować backup bazy danych? Może to chwilę potrwać.')">
                                <i class="bi bi-download"></i> Pobierz backup
                            </a>
                        </div>
                    </div>
                </x-ui.card>
            </div>

            <div class="col-lg-4">
                <x-ui.card label="Informacje">
                    <dl class="mb-0">
                        <dt class="fw-semibold mb-1">Środowisko:</dt>
                        <dd class="mb-3">
                            <x-ui.badge variant="{{ config('app.env') === 'production' ? 'danger' : 'warning' }}">
                                {{ strtoupper(config('app.env')) }}
                            </x-ui.badge>
                        </dd>

                        <dt class="fw-semibold mb-1">Laravel:</dt>
                        <dd class="mb-0">{{ app()->version() }}</dd>
                    </dl>
                </x-ui.card>
            </div>
        </div>
    </div>
</x-app-layout>
