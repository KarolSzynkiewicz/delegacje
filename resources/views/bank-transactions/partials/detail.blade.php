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
    $statement = $transaction->statementInformation();
    $customTitle = filled($transaction->title) && trim((string) $transaction->title) !== $statement
        ? $transaction->title
        : null;
    $linked = $matching->linkedAmount($transaction);
    $remaining = $matching->remainingAmount($transaction);
    $coverage = $matching->coverage($transaction);
    $coverageLabel = match ($coverage) {
        'matched' => 'Pełne',
        'partial' => 'Częściowe',
        default => 'Brak',
    };
@endphp

<div class="bank-tx-show">
    <section class="bank-tx-panel bank-tx-hero">
        <div class="bank-tx-hero__main">
            <div class="bank-field-label">Kwota</div>
            <div class="font-mono fw-semibold bank-tx-hero__amount {{ $transaction->isDebit() ? 'bank-amount--debit' : 'bank-amount--credit' }}">
                {{ $transaction->isDebit() ? '−' : '+' }}{{ number_format((float) $transaction->amount, 2, ',', ' ') }}
                <span class="bank-tx-hero__currency">{{ $transaction->currency }}</span>
            </div>
            <div class="bank-tx-hero__chips">
                <span class="bank-tx-chip">{{ $transaction->displayTypeLabel() }}</span>
                <span class="bank-tx-chip font-mono" title="Data operacji z wyciągu">{{ $transaction->value_date->format('Y-m-d') }}</span>
                @if($transaction->bank_reference)
                    <span class="bank-tx-chip font-mono" title="Ref. banku">{{ $transaction->bank_reference }}</span>
                @endif
            </div>
        </div>
        <div class="bank-tx-hero__side">
            <div class="bank-field-label">Konto</div>
            <div class="bank-tx-hero__account">{{ $accountLabel }}</div>
            @if($transaction->company?->name)
                <div class="bank-tx-muted">{{ $transaction->company->name }}</div>
            @endif
            @if($account?->iban)
                <div class="font-mono bank-tx-muted bank-tx-iban">{{ $account->iban }}</div>
            @endif
        </div>
    </section>

    <section class="bank-tx-panel">
        @if($customTitle)
            <div class="bank-field-label">Tytuł</div>
            <div class="bank-tx-copy">{{ $customTitle }}</div>
        @endif
        <div class="bank-field-label {{ $customTitle ? 'mt-3' : '' }}">Opis z wyciągu</div>
        @if($sparse && ! $customTitle)
            <div class="bank-sparse">
                <div class="bank-sparse__title">{{ $transaction->displayTypeLabel() }}</div>
                <p class="bank-sparse__hint mb-0">
                    Wyciąg MT940 nie zawiera nazwy sklepu ani tytułu płatności — tylko typ operacji.
                    Uzupełnij kategorię / uzasadnienie albo dopnij FV.
                </p>
            </div>
        @else
            <div class="bank-tx-copy">{{ $statement }}</div>
            @if($counterpartyName && $statement !== $counterpartyName)
                <div class="bank-tx-muted mt-1">{{ $counterpartyName }}</div>
            @endif
        @endif
    </section>

    @livewire('bank-transaction-classification', ['transaction' => $transaction], key('bank-class-'.$transaction->id))

    @if($hasCounterparty)
        <section class="bank-tx-panel">
            <div class="bank-tx-panel__label">Kontrahent</div>
            <div class="bank-tx-grid">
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
        </section>
    @endif

    <section class="bank-tx-panel">
        <div class="bank-tx-panel__label">Powiązania</div>
        <div class="bank-tx-coverage">
            <div>
                <div class="bank-field-label">Pokrycie</div>
                <div class="fw-semibold bank-tx-coverage__{{ $coverage }}">{{ $coverageLabel }}</div>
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
            <div class="bank-tx-link {{ $loop->first ? '' : 'bank-tx-link--border' }}">
                <div class="bank-tx-link__body">
                    <x-ui.badge variant="{{ $link->statusBadgeVariant() }}">{{ $link->statusLabel() }}</x-ui.badge>
                    @if($link->ksefInvoice)
                        <x-bank-preview-link :link="$link" axis="ksef" class="bank-tx-link__item">
                            <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                            <span>{{ $link->ksefInvoice->invoice_number }}</span>
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </x-bank-preview-link>
                    @endif
                    @if($link->costEntry)
                        <x-bank-preview-link :link="$link" axis="cost" class="bank-tx-link__item">
                            <i class="bi bi-journal-text" aria-hidden="true"></i>
                            <span>{{ $link->costEntry->name }}</span>
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </x-bank-preview-link>
                    @endif
                </div>
                <div class="font-mono small">{{ number_format((float) $link->amount, 2, ',', ' ') }}</div>
            </div>
        @empty
            <p class="bank-tx-muted mb-0 mt-2">Brak powiązań.</p>
        @endforelse
    </section>

    <section class="bank-tx-panel bank-tx-panel--meta">
        <div class="bank-tx-panel__label">Szczegóły</div>
        <dl class="bank-tx-dl">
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
                        <span class="bank-tx-muted"> · {{ $transaction->import->imported_at->format('Y-m-d H:i') }}</span>
                    @endif
                </dd>
            </div>
        </dl>

        @if($transaction->company)
            <div class="bank-tx-actions">
                <a href="{{ route('companies.show', $transaction->company) }}#bank-accounts" class="bank-tx-action">Rachunki spółki</a>
                <a href="{{ route('bank-transactions.index', ['company' => $transaction->company_id, 'period' => $transaction->value_date->format('Y-m')]) }}" class="bank-tx-action">Operacje miesiąca</a>
            </div>
        @endif

        @if($transaction->raw_61 || $transaction->raw_86)
            <details class="bank-raw">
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
    </section>
</div>

<style>
    .bank-tx-show {
        --bank-tx-line: rgba(255, 255, 255, 0.08);
        display: grid;
        gap: .75rem;
    }
    .bank-tx-panel {
        padding: .95rem 1.05rem;
        border: 1px solid var(--bank-tx-line);
        border-radius: 14px;
        background: rgba(255, 255, 255, 0.025);
    }
    .bank-tx-panel__label {
        margin-bottom: .7rem;
        font-size: .68rem;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: var(--text-muted);
    }
    .bank-tx-show .bank-field-label {
        font-size: 0.66rem;
        font-weight: 650;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-muted);
        margin-bottom: 0.2rem;
    }
    .bank-tx-hero {
        display: grid;
        grid-template-columns: minmax(0, 1.4fr) minmax(11rem, .85fr);
        gap: 1rem 1.25rem;
        background:
            linear-gradient(125deg, color-mix(in srgb, var(--primary) 14%, transparent), transparent 55%),
            rgba(255, 255, 255, 0.03);
        border-color: color-mix(in srgb, var(--primary) 28%, var(--bank-tx-line));
    }
    .bank-tx-hero__amount { font-size: clamp(1.45rem, 2.4vw, 1.85rem); line-height: 1.15; }
    .bank-tx-hero__currency {
        font-size: .92rem;
        font-weight: 500;
        color: var(--text-muted);
        margin-left: .12rem;
    }
    .bank-tx-hero__chips {
        display: flex; flex-wrap: wrap; gap: .35rem;
        margin-top: .75rem;
    }
    .bank-tx-chip {
        display: inline-flex; align-items: center;
        padding: .22rem .48rem;
        border-radius: 999px;
        border: 1px solid var(--bank-tx-line);
        background: rgba(0, 0, 0, 0.18);
        color: var(--text-main);
        font-size: .72rem;
        font-weight: 650;
        line-height: 1.2;
        max-width: 100%;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .bank-tx-hero__account { font-size: .95rem; font-weight: 650; }
    .bank-tx-iban { margin-top: .35rem; font-size: .72rem; overflow-wrap: anywhere; }
    .bank-tx-copy {
        font-size: .95rem;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }
    .bank-tx-muted { color: var(--text-muted); font-size: .82rem; }
    .bank-sparse {
        padding: 0.7rem 0.8rem;
        border-radius: 12px;
        border: 1px dashed rgba(245, 158, 11, 0.35);
        background: rgba(245, 158, 11, 0.07);
    }
    .bank-sparse__title { font-weight: 650; margin-bottom: 0.25rem; }
    .bank-sparse__hint { font-size: 0.82rem; color: var(--text-muted); line-height: 1.4; }
    .bank-tx-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .85rem 1rem;
    }
    .bank-tx-coverage {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: .75rem;
        padding: .7rem .8rem;
        border-radius: 12px;
        background: rgba(0, 0, 0, 0.16);
        border: 1px solid var(--bank-tx-line);
    }
    .bank-tx-coverage__matched { color: #4ade80; }
    .bank-tx-coverage__partial { color: #fbbf24; }
    .bank-tx-coverage__unmatched { color: #f87171; }
    .bank-tx-link {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 0.75rem;
        padding: 0.7rem 0 0;
    }
    .bank-tx-link--border {
        margin-top: .55rem;
        padding-top: .7rem;
        border-top: 1px solid var(--bank-tx-line);
    }
    .bank-tx-link__body { display: grid; gap: .35rem; min-width: 0; }
    .bank-tx-link__item {
        display: inline-flex; align-items: center; gap: .35rem;
        max-width: 100%;
        color: var(--text-main);
        text-decoration: none;
        font-weight: 600;
        font-size: .86rem;
    }
    .bank-tx-link__item span {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .bank-tx-link__item i:last-child { color: #a8caff; font-size: .78rem; }
    .bank-tx-link__item:hover { color: #c7d2fe; }
    .bank-tx-dl {
        display: grid;
        gap: .7rem;
        margin: 0;
    }
    .bank-tx-dl dt {
        font-size: 0.66rem;
        font-weight: 650;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-muted);
        margin-bottom: 0.12rem;
    }
    .bank-tx-dl dd { margin: 0; overflow-wrap: anywhere; }
    .bank-tx-actions {
        display: flex; flex-wrap: wrap; gap: .45rem;
        margin-top: .9rem;
    }
    .bank-tx-action {
        display: inline-flex; align-items: center;
        padding: .35rem .65rem;
        border-radius: 8px;
        border: 1px solid var(--glass-border);
        color: var(--text-main);
        text-decoration: none;
        font-size: .76rem;
        font-weight: 650;
        background: rgba(255, 255, 255, 0.03);
    }
    .bank-tx-action:hover {
        border-color: color-mix(in srgb, var(--primary) 45%, transparent);
        color: #bfdbfe;
    }
    .bank-tx-action--primary {
        border: 0;
        color: #fff;
        background: linear-gradient(135deg, var(--primary), var(--accent));
    }
    .bank-tx-action--primary:hover { color: #fff; filter: brightness(1.08); }
    .bank-tx-action--file { cursor: pointer; }
    .bank-tx-class__row,
    .bank-tx-class__value,
    .bank-tx-class__upload {
        display: flex; flex-wrap: wrap; align-items: center; gap: .4rem;
    }
    .bank-tx-class__row { margin-bottom: .85rem; }
    .bank-tx-class__grid { margin-bottom: .85rem; }
    .bank-tx-class__value > span,
    .bank-tx-class__value > a {
        font-weight: 650;
        color: var(--text-main);
        text-decoration: none;
        overflow-wrap: anywhere;
    }
    .bank-tx-class__value > a:hover { color: #bfdbfe; }
    .concern-tags { display: flex; flex-wrap: wrap; gap: .22rem; align-items: center; }
    .concern-tag {
        display: inline-flex; align-items: center; gap: .12rem;
        padding: .12rem .45rem; border-radius: 999px;
        font-size: .78rem; line-height: 1.2; color: #fde68a;
        background: rgba(245, 158, 11, .14); border: 1px solid rgba(245, 158, 11, .28);
    }
    .concern-tag__link { color: inherit; text-decoration: none; }
    .concern-tag__x { border: 0; background: transparent; color: #fcd34d; padding: 0; cursor: pointer; }
    .concern-tag--add { cursor: pointer; color: #fbbf24; background: transparent; border-style: dashed; }
    .bank-raw { margin-top: .9rem; }
    .bank-raw summary {
        cursor: pointer;
        color: var(--text-muted);
        font-size: 0.85rem;
        user-select: none;
    }
    .bank-raw summary:hover { color: var(--text-main); }
    .bank-pre {
        white-space: pre-wrap;
        overflow-wrap: anywhere;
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
    .bank-detail-modal .bank-tx-show { gap: .65rem; }
    .bank-detail-modal .bank-tx-panel { padding: .8rem .9rem; }
    @media (max-width: 719.98px) {
        .bank-tx-hero,
        .bank-tx-grid,
        .bank-tx-coverage { grid-template-columns: 1fr; }
    }
</style>
