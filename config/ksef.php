<?php

return [

    /*
    | Adresy API KSeF 2.0. Środowisko wybiera się osobno dla każdej spółki
    | (ksef_credentials.environment) — test i demo nie mają mocy prawnej.
    |
    | Na APP_ENV=production ChronoLogic pozwala wybrać wyłącznie „prod”
    | (zob. KsefCredential::selectableEnvironmentOptions).
    */
    'environments' => [
        'test' => [
            'label' => 'Testowe (TE)',
            'base_url' => env('KSEF_TEST_URL', 'https://api-test.ksef.mf.gov.pl/v2'),
            'taxpayer_app_url' => env('KSEF_TEST_APP_URL', 'https://ap-test.ksef.mf.gov.pl'),
        ],
        'demo' => [
            'label' => 'Przedprodukcyjne (DEMO)',
            'base_url' => env('KSEF_DEMO_URL', 'https://api-demo.ksef.mf.gov.pl/v2'),
            'taxpayer_app_url' => env('KSEF_DEMO_APP_URL', 'https://ap-demo.ksef.mf.gov.pl'),
        ],
        'prod' => [
            'label' => 'Produkcyjne',
            'base_url' => env('KSEF_PROD_URL', 'https://api.ksef.mf.gov.pl/v2'),
            'taxpayer_app_url' => env('KSEF_PROD_APP_URL', 'https://ap.ksef.mf.gov.pl'),
        ],
    ],

    'http_timeout' => (int) env('KSEF_HTTP_TIMEOUT', 30),

    /*
    | Na DEMO i PROD KSeF sprawdza status certyfikatu kwalifikowanego u wystawcy
    | (OCSP/CRL) — do tego czasu status uwierzytelnienia to 100 „w toku”.
    */
    'auth_poll_timeout_seconds' => (int) env('KSEF_AUTH_POLL_TIMEOUT', 45),
    'auth_poll_interval_ms' => (int) env('KSEF_AUTH_POLL_INTERVAL_MS', 1000),

    /*
    | POST /invoices/query/metadata: maks. 100 dni w zakresie dat i 250 rekordów na stronę.
    */
    'query_window_days' => 90,
    'query_page_size' => 250,

    /*
    | GET /invoices/ksef/{numer}: limit produkcyjny 64 żądania na godzinę na parę
    | kontekst (NIP) + adres IP. Harmonogram dociąga XML porcjami, żeby się w nim zmieścić.
    */
    'xml_fetch_per_run' => (int) env('KSEF_XML_FETCH_PER_RUN', 10),
    'xml_fetch_max_attempts' => 5,

    /*
    | Własny bufor poniżej limitów produkcyjnych KSeF (przesuwające się okno,
    | liczone per spółka). Przekroczenie limitu po stronie KSeF wydłuża blokadę,
    | więc wolimy zatrzymać się sami.
    |   metadane: KSeF 16/min, 20/h · pojedyncza faktura: KSeF 16/min, 64/h
    */
    'rate_budget' => [
        'metadata' => ['per_minute' => 14, 'per_hour' => 18],
        'invoice' => ['per_minute' => 14, 'per_hour' => 56],
    ],

];
