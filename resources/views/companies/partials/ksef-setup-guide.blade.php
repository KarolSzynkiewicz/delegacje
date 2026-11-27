@php
    $appIsProduction = app()->isProduction();
    $guideEnv = $appIsProduction
        ? 'prod'
        : old('environment', $credential?->environment ?? \App\Models\KsefCredential::defaultEnvironment());
    $guideAppUrl = (string) config("ksef.environments.{$guideEnv}.taxpayer_app_url", 'https://ap.ksef.mf.gov.pl');
    $guideEnvLabel = \App\Models\KsefCredential::environmentLabels()[$guideEnv] ?? $guideEnv;
@endphp

<div class="ksef-guide mb-4">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
        <h6 class="mb-0">Jak podłączyć KSeF — krok po kroku</h6>
        @if($appIsProduction)
            <x-ui.badge variant="warning">Tylko produkcja KSeF</x-ui.badge>
        @endif
    </div>

    @if($appIsProduction)
        <x-ui.alert variant="warning" class="mb-3">
            Na produkcji ChronoLogic łączysz się wyłącznie z <strong>produkcyjnym</strong> KSeF
            (<span class="font-mono">api.ksef.mf.gov.pl</span>). Środowiska testowe i demo są tu niedostępne.
            Certyfikat musi pochodzić z produkcyjnej Aplikacji Podatnika.
        </x-ui.alert>
    @else
        <p class="text-muted small mb-3 mb-md-2">
            Poza produkcją ChronoLogic możesz wybrać test (TE), demo albo produkcję KSeF.
            Certyfikat generujesz w Aplikacji Podatnika <strong>tego samego</strong> środowiska, które wybierzesz poniżej —
            certyfikat z testu nie zadziała na produkcji i odwrotnie.
        </p>
    @endif

    <ol class="ksef-guide__steps mb-0">
        <li>
            <strong>Wejdź do Aplikacji Podatnika KSeF</strong>
            <div class="ksef-guide__detail">
                Otwórz
                <a href="{{ $guideAppUrl }}" target="_blank" rel="noopener noreferrer" class="font-mono">{{ parse_url($guideAppUrl, PHP_URL_HOST) }}</a>
                (środowisko: {{ $guideEnvLabel }}).
                Zaloguj się przez <em>login.gov.pl</em> (Profil Zaufany / mObywatel / bank)
                albo certyfikatem kwalifikowanym / pieczęcią spółki.
            </div>
        </li>
        <li>
            <strong>Wybierz kontekst spółki</strong>
            <div class="ksef-guide__detail">
                Jako identyfikator wskaż <strong>NIP</strong> i wpisz NIP tej spółki:
                <span class="font-mono">{{ $company->nip ?: '— uzupełnij NIP w danych spółki' }}</span>.
                ChronoLogic będzie logował się do KSeF właśnie w tym kontekście.
            </div>
        </li>
        <li>
            <strong>Wniosek o certyfikat uwierzytelniający</strong>
            <div class="ksef-guide__detail">
                W menu wybierz <em>Wnioskuj o certyfikat</em> (albo Lista certyfikatów → Wnioskuj).
                Podaj nazwę (np. <span class="font-mono">ChronoLogic {{ now()->format('Y-m') }}</span>),
                ustaw hasło do klucza (15–32 znaki: wielka i mała litera, cyfra, znak specjalny) i kliknij <em>Generuj</em>.
            </div>
        </li>
        <li>
            <strong>Zapisz plik .key</strong>
            <div class="ksef-guide__detail">
                Aplikacja od razu pobiera klucz prywatny (<span class="font-mono">.key</span>).
                Hasła nie da się odzyskać — zapisz je w menedżerze haseł, zanim przejdziesz dalej.
            </div>
        </li>
        <li>
            <strong>Wybierz przeznaczenie „Uwierzytelnienie”</strong>
            <div class="ksef-guide__detail">
                Na ekranie wniosku w polu przeznaczenia wybierz
                <em>Uwierzytelnienie w systemie KSeF</em> (typ 1 — do programów / API).
                Nie wybieraj certyfikatu offline (typ 2) — ten służy do kodów QR faktur offline.
                Wyślij wniosek i poczekaj na status „wydany”.
            </div>
        </li>
        <li>
            <strong>Pobierz plik .crt</strong>
            <div class="ksef-guide__detail">
                Po wydaniu pobierz certyfikat (<span class="font-mono">.crt</span>).
                Do ChronoLogic wgrywasz parę <span class="font-mono">.crt</span> + <span class="font-mono">.key</span>
                (format poniżej) albo jeden plik <span class="font-mono">.p12</span> / <span class="font-mono">.pfx</span>,
                jeśli wcześniej spakujesz certyfikat z kluczem.
            </div>
        </li>
        <li>
            <strong>Wgraj poniżej i sprawdź połączenie</strong>
            <div class="ksef-guide__detail">
                Uzupełnij formularz, kliknij <em>Zapisz i sprawdź połączenie</em>.
                System zaloguje się do KSeF w kontekście NIP spółki i potwierdzi status.
                Potem w panelu obok możesz pobrać faktury kosztowe za wybrany okres.
            </div>
        </li>
    </ol>

    <p class="text-muted small mt-3 mb-0">
        Alternatywa: zamiast certyfikatu KSeF możesz użyć pieczęci kwalifikowanej spółki
        albo podpisu kwalifikowanego osoby z uprawnieniem do faktur tej spółki w KSeF.
        Pliki czytamy wyłącznie w pamięci — certyfikat i klucz zapisujemy w bazie zaszyfrowane.
    </p>
</div>
