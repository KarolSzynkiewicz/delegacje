@php
    $fieldLabels = $fieldLabels ?? [
        'title' => 'Tytuł',
        'information' => 'Opis z wyciągu',
        'counterparty_name' => 'Kontrahent',
        'counterparty_iban' => 'IBAN kontrahenta',
        'counterparty_account' => 'Rachunek kontrahenta',
        'counterparty_bic' => 'BIC kontrahenta',
        'transaction_type' => 'Typ',
        'customer_reference' => 'Ref. klienta',
        'bank_reference' => 'Ref. banku',
    ];
    $ruleHints = [
        'clear_title_mirrors_info' => 'Tytuł był kopią opisu — czyścimy tytuł, opis zostaje.',
        'split_ca_counterparty' => 'Z bloba CA/CA24: Odbiorca/Wpłacający → kontrahent (bez adresu).',
        'split_ca_iban' => 'Rachunek odbiorcy / NRB → IBAN.',
        'split_ca_account' => 'NRB zapisujemy też jako rachunek kontrahenta.',
        'split_ca_bic' => 'Bank odbiorcy → BIC.',
        'split_ca_bank_ref' => 'Identyfikator operacji → ref. banku (pomija NOTPROVIDED).',
        'split_ca_payment_title' => 'Tytuł operacji → ref. klienta.',
        'split_ca_title' => 'Z bloba zostaje krótki tytuł płatności.',
        'split_ca_type' => 'Nagłówek / usługa CA → typ.',
        'split_ca_information' => 'Opis bez kanału CA24, kursu i metadanych.',
        'shorten_carte_type' => 'Typ SG miał merchant+kwotę — skracamy do CARTE.',
        'counterparty_from_carte' => 'Merchant z linii CARTE → kontrahent.',
        'strip_amount_from_carte_info' => 'Z opisu CARTE wycinamy powtórzoną kwotę.',
        'title_from_carte_merchant' => 'Tytuł-linia CARTE → sama nazwa merchanta.',
        'clear_carte_title' => 'Usuwamy linię CARTE z tytułu.',
        'strip_amount_from_type' => 'Z typu obcinamy końcową kwotę.',
        'move_iban_from_counterparty' => 'W polu kontrahenta był IBAN — przenosimy do IBAN.',
        'iban_from_information' => 'IBAN/NRB znaleziony w opisie → pole IBAN.',
        'counterparty_from_de_pour' => 'Nazwę bierzemy z linii DE:/POUR: w opisie.',
        'clear_fee_as_counterparty' => 'Opłata/prowizja nie jest kontrahentem — czyścimy nazwę.',
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Normalizacja wyciągów — podgląd">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('system-actions.index') }}" action="back">
                    Wróć
                </x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="container-xxl">
        <x-ui.card class="mb-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-start gap-3">
                <div>
                    <h5 class="mb-2">Zakres: {{ $periodLabel }}</h5>
                    <p class="text-muted mb-2 small">
                        Przeskanowano <strong>{{ number_format($stats['scanned']) }}</strong>,
                        do zmiany <strong>{{ number_format($stats['updated']) }}</strong>.
                        Nic jeszcze nie zapisano. Czerwone linie = usuwane / stare,
                        zielone = nowe wartości; szare = kontekst, który <em>zostaje</em> (np. opis).
                    </p>
                    @if($stats['by_rule'] !== [])
                        <ul class="mb-0 ps-3 small text-muted">
                            @foreach($stats['by_rule'] as $rule => $count)
                                <li>
                                    <strong style="color:#fbbf24;">{{ $ruleLabels[$rule] ?? $rule }}</strong>
                                    ({{ $count }})
                                    — {{ $ruleHints[$rule] ?? '' }}
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                    <x-ui.button variant="ghost" href="{{ route('system-actions.index') }}">
                        Anuluj
                    </x-ui.button>
                    @if($stats['updated'] > 0)
                        <form method="POST" action="{{ route('system-actions.normalize-bank-transaction-fields.apply') }}">
                            @csrf
                            @if($dateFrom)
                                <input type="hidden" name="date_from" value="{{ $dateFrom }}">
                            @endif
                            @if($dateTo)
                                <input type="hidden" name="date_to" value="{{ $dateTo }}">
                            @endif
                            <x-ui.button
                                variant="warning"
                                type="submit"
                                onclick="return confirm('Zastosować normalizację na {{ number_format($stats['updated']) }} transakcjach ({{ $periodLabel }})?')"
                            >
                                <i class="bi bi-check2"></i> Zatwierdź i zapisz
                            </x-ui.button>
                        </form>
                    @endif
                </div>
            </div>
        </x-ui.card>

        @if($stats['updated'] === 0)
            <x-ui.alert variant="success" class="mb-0">
                Brak zmian w wybranym zakresie — pola wyglądają już czysto.
            </x-ui.alert>
        @else
            <div class="d-flex flex-column gap-3 mb-4">
                @foreach($stats['samples'] as $sample)
                    <x-ui.card class="mb-0">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <a
                                    href="{{ route('bank-transactions.show', $sample['id']) }}"
                                    target="_blank"
                                    rel="noopener"
                                    class="fw-semibold text-decoration-none"
                                    style="color:var(--primary);"
                                >
                                    #{{ $sample['id'] }}
                                    <i class="bi bi-box-arrow-up-right" style="font-size:.7rem;"></i>
                                </a>
                                <span class="text-muted small font-mono">
                                    {{ $sample['value_date'] ?: '—' }}
                                    ·
                                    {{ $sample['debit_credit'] === 'D' ? '−' : '+' }}{{ $sample['amount'] }}
                                    {{ $sample['currency'] }}
                                </span>
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                @foreach($sample['rules'] as $rule)
                                    <span class="badge" style="background:rgba(251,191,36,.12);color:#fbbf24;font-size:.68rem;">
                                        {{ $ruleLabels[$rule] ?? $rule }}
                                    </span>
                                @endforeach
                            </div>
                        </div>

                        <div
                            class="font-mono rounded overflow-hidden"
                            style="border:1px solid rgba(255,255,255,.08);font-size:.78rem;line-height:1.45;"
                        >
                            @foreach($sample['fields'] as $field)
                                @php
                                    $label = $fieldLabels[$field['key']] ?? $field['key'];
                                    $oldShow = $field['old'] ?? '∅';
                                    $newShow = $field['new'] ?? '∅';
                                @endphp

                                <div
                                    class="px-2 py-1 text-muted"
                                    style="background:rgba(255,255,255,.03);border-bottom:1px solid rgba(255,255,255,.04);font-size:.68rem;letter-spacing:.02em;"
                                >
                                    {{ $label }}
                                    @unless($field['changed'])
                                        <span class="ms-1" style="opacity:.7;">(bez zmian — kontekst)</span>
                                    @endunless
                                </div>

                                @if($field['changed'])
                                    <div
                                        class="d-flex gap-2 px-2 py-1"
                                        style="background:rgba(248,113,113,.12);border-left:3px solid #f87171;word-break:break-word;"
                                    >
                                        <span class="flex-shrink-0" style="color:#f87171;width:1rem;">−</span>
                                        <span style="color:#fecaca;">{{ \Illuminate\Support\Str::limit($oldShow, 220) }}</span>
                                    </div>
                                    <div
                                        class="d-flex gap-2 px-2 py-1"
                                        style="background:rgba(52,211,153,.10);border-left:3px solid #34d399;word-break:break-word;border-bottom:1px solid rgba(255,255,255,.04);"
                                    >
                                        <span class="flex-shrink-0" style="color:#34d399;width:1rem;">+</span>
                                        <span style="color:#a7f3d0;">{{ \Illuminate\Support\Str::limit($newShow, 220) }}</span>
                                    </div>
                                @else
                                    <div
                                        class="d-flex gap-2 px-2 py-1"
                                        style="background:rgba(255,255,255,.02);border-left:3px solid rgba(148,163,184,.35);word-break:break-word;border-bottom:1px solid rgba(255,255,255,.04);"
                                    >
                                        <span class="flex-shrink-0 text-muted" style="width:1rem;">·</span>
                                        <span class="text-muted">{{ \Illuminate\Support\Str::limit($oldShow, 220) }}</span>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </x-ui.card>
                @endforeach
            </div>

            @if($stats['updated'] > count($stats['samples']))
                <p class="text-muted small mb-4">
                    Pokazano pierwsze {{ count($stats['samples']) }} z {{ number_format($stats['updated']) }} zmian.
                    Zapis obejmie wszystkie w zakresie.
                </p>
            @endif

            <div class="d-flex justify-content-end gap-2">
                <x-ui.button variant="ghost" href="{{ route('system-actions.index') }}">
                    Anuluj
                </x-ui.button>
                <form method="POST" action="{{ route('system-actions.normalize-bank-transaction-fields.apply') }}">
                    @csrf
                    @if($dateFrom)
                        <input type="hidden" name="date_from" value="{{ $dateFrom }}">
                    @endif
                    @if($dateTo)
                        <input type="hidden" name="date_to" value="{{ $dateTo }}">
                    @endif
                    <x-ui.button
                        variant="warning"
                        type="submit"
                        onclick="return confirm('Zastosować normalizację na {{ number_format($stats['updated']) }} transakcjach ({{ $periodLabel }})?')"
                    >
                        <i class="bi bi-check2"></i> Zatwierdź i zapisz
                    </x-ui.button>
                </form>
            </div>
        @endif
    </div>
</x-app-layout>
