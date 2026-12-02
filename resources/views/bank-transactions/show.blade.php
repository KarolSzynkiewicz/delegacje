@php
    $title = $transaction->displayInformation();
    $details = $transaction->interpretedDetails();
    $iban = $details['counterparty_iban'] ?: $transaction->counterparty_iban;
    $counterpartyName = $transaction->displayCounterpartyName();
    $hasCounterparty = $counterpartyName || $iban
        || filled($transaction->counterparty_account)
        || filled($transaction->counterparty_bic);
    $sparse = $transaction->hasSparseStatementDetails();
    $account = $transaction->bankAccount;
    $accountLabel = $account?->name
        ?: ($account?->iban ? ('…'.substr(preg_replace('/\s+/', '', $account->iban), -4)) : '—');
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="{{ $transaction->displayTitle() }}">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('bank-transactions.index', ['period' => $transaction->value_date->format('Y-m')]) }}" action="back">
                    Wyciągi
                </x-ui.button>
            </x-slot>
            <x-slot name="right">
                <x-ui.badge variant="{{ $transaction->sideBadgeVariant() }}">{{ $transaction->sideLabel() }}</x-ui.badge>
                @if($transaction->isDebit())
                    <x-ui.button variant="primary" href="{{ route('cost-matching.index', ['tx' => $transaction->id, 'company' => $transaction->company_id]) }}" routeName="cost-matching.index">
                        <i class="bi bi-link-45deg me-1"></i> Dopasuj
                    </x-ui.button>
                @endif
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="row g-3 bank-tx-show">
        <div class="col-lg-7">
            <x-ui.card label="Operacja" reveal>
                <div class="bank-hero">
                    <div>
                        <div class="bank-field-label">Kwota</div>
                        <div class="font-mono fw-semibold bank-hero__amount {{ $transaction->isDebit() ? 'bank-amount--debit' : 'bank-amount--credit' }}">
                            {{ $transaction->isDebit() ? '−' : '+' }}{{ number_format((float) $transaction->amount, 2, ',', ' ') }}
                            <span class="bank-hero__currency">{{ $transaction->currency }}</span>
                        </div>
                    </div>
                    <div class="bank-hero__type">
                        <div class="bank-field-label">Typ</div>
                        <div class="fw-semibold">{{ $transaction->displayTypeLabel() }}</div>
                    </div>
                </div>

                <div class="bank-meta-grid bank-meta-grid--2">
                    <div>
                        <div class="bank-field-label">Data operacji</div>
                        <div class="font-mono" title="Kiedy operacja przeszła na koncie (data z wyciągu)">
                            {{ $transaction->value_date->format('Y-m-d') }}
                        </div>
                    </div>
                    @if($transaction->bank_reference)
                        <div>
                            <div class="bank-field-label">Ref. banku</div>
                            <div class="font-mono small">{{ $transaction->bank_reference }}</div>
                        </div>
                    @endif
                </div>

                <div class="bank-title-block">
                    @if(filled($transaction->title) && trim((string) $transaction->title) !== $transaction->statementInformation())
                        <div class="bank-field-label">Tytuł</div>
                        <div class="bank-title-block__value mb-2">{{ $transaction->title }}</div>
                    @endif
                    <div class="bank-field-label">Opis z wyciągu</div>
                    @php $title = $transaction->statementInformation(); @endphp
                    @if($sparse && ! filled($transaction->title))
                        <div class="bank-sparse">
                            <div class="bank-sparse__title">{{ $transaction->displayTypeLabel() }}</div>
                            <p class="bank-sparse__hint mb-0">
                                Wyciąg MT940 nie zawiera nazwy sklepu ani tytułu płatności — tylko typ operacji.
                                Uzupełnij kategorię / uzasadnienie albo dopnij FV.
                            </p>
                        </div>
                    @else
                        <div class="bank-title-block__value">{{ $title }}</div>
                        @if($counterpartyName && $title !== $counterpartyName)
                            <div class="text-muted mt-1">{{ $counterpartyName }}</div>
                        @endif
                    @endif
                </div>
            </x-ui.card>

            @livewire('bank-transaction-classification', ['transaction' => $transaction], key('bank-class-'.$transaction->id))

            @if($hasCounterparty)
                <x-ui.card label="Kontrahent" reveal class="mt-3">
                    <div class="bank-meta-grid bank-meta-grid--2">
                        <div>
                            <div class="bank-field-label">Nazwa</div>
                            <div>{{ $counterpartyName ?: '—' }}</div>
                        </div>
                        @if($iban)
                            <div>
                                <div class="bank-field-label">IBAN</div>
                                <div class="font-mono small">{{ $iban }}</div>
                            </div>
                        @endif
                        @if(filled($transaction->counterparty_account))
                            <div>
                                <div class="bank-field-label">Rachunek</div>
                                <div class="font-mono small">{{ $transaction->counterparty_account }}</div>
                            </div>
                        @endif
                        @if(filled($transaction->counterparty_bic))
                            <div>
                                <div class="bank-field-label">BIC</div>
                                <div class="font-mono small">{{ $transaction->counterparty_bic }}</div>
                            </div>
                        @endif
                    </div>
                </x-ui.card>
            @endif

            <x-ui.card label="Powiązania" reveal class="mt-3">
                @php
                    $linked = $matching->linkedAmount($transaction);
                    $remaining = $matching->remainingAmount($transaction);
                    $coverage = $matching->coverage($transaction);
                @endphp
                <div class="bank-coverage">
                    <div>
                        <div class="bank-field-label">Pokrycie</div>
                        <div class="fw-semibold">
                            @if($coverage === 'matched') Pełne
                            @elseif($coverage === 'partial') Częściowe
                            @else Brak
                            @endif
                        </div>
                    </div>
                    <div>
                        <div class="bank-field-label">Powiązano</div>
                        <div class="font-mono">{{ number_format($linked, 2, ',', ' ') }}</div>
                    </div>
                    <div>
                        <div class="bank-field-label">Pozostało</div>
                        <div class="font-mono">{{ number_format($remaining, 2, ',', ' ') }}</div>
                    </div>
                </div>

                @forelse($transaction->costLinks as $link)
                    <div class="bank-link-row {{ $loop->first ? '' : 'bank-link-row--border' }}">
                        <div class="small">
                            <x-ui.badge variant="{{ $link->statusBadgeVariant() }}">{{ $link->statusLabel() }}</x-ui.badge>
                            @if($link->ksefInvoice)
                                <div class="mt-1">KSeF: <a href="{{ route('ksef-invoices.show', $link->ksefInvoice) }}">{{ $link->ksefInvoice->invoice_number }}</a></div>
                            @endif
                            @if($link->costEntry)
                                <div class="mt-1">Koszt: {{ $link->costEntry->name }}</div>
                            @endif
                        </div>
                        <div class="font-mono small">{{ number_format((float) $link->amount, 2, ',', ' ') }}</div>
                    </div>
                @empty
                    <p class="small text-muted mb-0 mt-3">Brak powiązań.</p>
                @endforelse
            </x-ui.card>
        </div>

        <div class="col-lg-5">
            <x-ui.card label="Konto" reveal>
                <div class="fw-semibold">{{ $accountLabel }}</div>
                @if($transaction->company?->name)
                    <div class="small text-muted mt-1">{{ $transaction->company->name }}</div>
                @endif
                @if($account?->iban)
                    <div class="font-mono small text-muted mt-2" title="IBAN rachunku">{{ $account->iban }}</div>
                @endif
                @if($transaction->company)
                    <div class="mt-3 d-flex flex-wrap gap-2">
                        <a href="{{ route('companies.show', $transaction->company) }}#bank-accounts" class="btn btn-sm btn-outline-secondary">Rachunki spółki</a>
                        <a href="{{ route('bank-transactions.index', ['company' => $transaction->company_id, 'period' => $transaction->value_date->format('Y-m')]) }}" class="btn btn-sm btn-outline-secondary">Operacje miesiąca</a>
                    </div>
                @endif
            </x-ui.card>

            <x-ui.card label="Szczegóły" reveal class="mt-3">
                <dl class="bank-dl mb-0">
                    @if($transaction->customer_reference && $transaction->customer_reference !== 'NONREF')
                        <div>
                            <dt>Ref. klienta</dt>
                            <dd class="font-mono">{{ $transaction->customer_reference }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt>Kod typu</dt>
                        <dd class="font-mono">{{ $transaction->transaction_type ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt>Import</dt>
                        <dd>
                            {{ $transaction->import?->original_filename ?: '—' }}
                            @if($transaction->import?->imported_at)
                                <div class="text-muted small">{{ $transaction->import->imported_at->format('Y-m-d H:i') }}</div>
                            @endif
                        </dd>
                    </div>
                </dl>

                @if($transaction->raw_61 || $transaction->raw_86)
                    <details class="bank-raw mt-3">
                        <summary>Dane źródłowe wyciągu</summary>
                        @if($transaction->raw_61)
                            <div class="bank-field-label mt-2">:61:</div>
                            <pre class="bank-pre">{{ $transaction->raw_61 }}</pre>
                        @endif
                        @if($transaction->raw_86)
                            <div class="bank-field-label mt-2">:86:</div>
                            <pre class="bank-pre">{{ $transaction->raw_86 }}</pre>
                        @endif
                    </details>
                @endif
            </x-ui.card>
        </div>
    </div>

    <style>
        .bank-tx-show .bank-field-label {
            font-size: 0.66rem;
            font-weight: 650;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 0.2rem;
        }
        .bank-hero {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }
        .bank-hero__amount { font-size: 1.75rem; line-height: 1.15; }
        .bank-hero__currency {
            font-size: 0.95rem;
            font-weight: 500;
            color: var(--text-muted);
            margin-left: 0.15rem;
        }
        .bank-hero__type { text-align: right; min-width: 8rem; }
        .bank-meta-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.9rem 1rem;
            padding: 1rem 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }
        .bank-meta-grid--2 { border-bottom: 0; padding: 0; }
        .bank-title-block { padding-top: 1rem; }
        .bank-title-block__value {
            font-size: 1.02rem;
            line-height: 1.45;
            word-break: break-word;
        }
        .bank-sparse {
            padding: 0.75rem 0.85rem;
            border-radius: 12px;
            border: 1px dashed rgba(245, 158, 11, 0.35);
            background: rgba(245, 158, 11, 0.07);
        }
        .bank-sparse__title { font-weight: 650; margin-bottom: 0.25rem; }
        .bank-sparse__hint { font-size: 0.82rem; color: var(--text-muted); line-height: 1.4; }
        .bank-coverage {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.75rem;
            padding-bottom: 0.25rem;
        }
        .bank-link-row {
            display: flex;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.75rem 0;
        }
        .bank-link-row--border { border-top: 1px solid rgba(255, 255, 255, 0.08); }
        .bank-dl { display: grid; gap: 0.9rem; }
        .bank-dl dt {
            font-size: 0.66rem;
            font-weight: 650;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 0.15rem;
        }
        .bank-dl dd { margin: 0; word-break: break-word; }
        .bank-raw summary {
            cursor: pointer;
            color: var(--text-muted);
            font-size: 0.85rem;
            user-select: none;
        }
        .bank-raw summary:hover { color: var(--text-main); }
        .bank-pre {
            white-space: pre-wrap;
            word-break: break-word;
            font-family: 'JetBrains Mono', ui-monospace, monospace;
            font-size: 0.75rem;
            padding: 0.65rem 0.75rem;
            border-radius: 10px;
            border: 1px solid var(--glass-border);
            background: rgba(0, 0, 0, 0.22);
            color: var(--text-muted);
            margin: 0;
        }
        .bank-amount--debit { color: #f87171; }
        .bank-amount--credit { color: #4ade80; }
        @media (max-width: 575.98px) {
            .bank-hero { flex-direction: column; }
            .bank-hero__type { text-align: left; }
            .bank-meta-grid,
            .bank-coverage { grid-template-columns: 1fr; }
        }
    </style>
</x-app-layout>
