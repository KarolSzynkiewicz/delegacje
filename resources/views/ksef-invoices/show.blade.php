@php
    $money = fn ($value) => number_format((float) $value, 2, ',', ' ');
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Faktura {{ $invoice->invoice_number }}">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('ksef-invoices.index') }}" action="back">
                    Faktury KSeF
                </x-ui.button>
            </x-slot>
            <x-slot name="right">
                <x-ui.badge variant="{{ $invoice->isCorrection() ? 'warning' : 'secondary' }}">{{ $invoice->invoiceTypeLabel() }}</x-ui.badge>
                @if($invoice->environment !== 'prod')
                    <x-ui.badge variant="info">{{ strtoupper($invoice->environment) }}</x-ui.badge>
                @endif
                @if($invoice->has_attachment)
                    <x-ui.badge variant="accent">Załącznik</x-ui.badge>
                @endif
                @if($invoice->xml)
                    <x-ui.button variant="ghost" href="{{ route('ksef-invoices.xml', $invoice) }}" routeName="ksef-invoices.xml">
                        <i class="bi bi-filetype-xml"></i> Pobierz XML
                    </x-ui.button>
                @endif
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="row g-3 ksef-show">
        <div class="col-lg-8">
            <x-ui.card label="Kwoty" reveal>
                <div class="ksef-amounts">
                    <div>
                        <div class="ksef-field-label">Netto</div>
                        <div class="ksef-amounts__value font-mono">
                            {{ $money($invoice->net_amount) }}
                            <span class="ksef-amounts__cur">{{ $invoice->currency }}</span>
                        </div>
                    </div>
                    <div>
                        <div class="ksef-field-label">VAT</div>
                        <div class="ksef-amounts__value font-mono">
                            {{ $money($invoice->vat_amount_pln) }}
                            <span class="ksef-amounts__cur">PLN</span>
                        </div>
                    </div>
                    <div class="ksef-amounts__main">
                        <div class="ksef-field-label">Brutto</div>
                        <div class="ksef-amounts__value font-mono">
                            {{ $money($invoice->gross_amount) }}
                            <span class="ksef-amounts__cur">{{ $invoice->currency }}</span>
                        </div>
                    </div>
                </div>
            </x-ui.card>

            <div class="row g-3 mt-0">
                <div class="col-md-6">
                    <x-ui.card label="Sprzedawca" reveal class="h-100">
                        <div class="fw-semibold">{{ $invoice->seller_name ?? '—' }}</div>
                        <div class="font-mono text-muted mt-1">NIP {{ $invoice->seller_nip ?: '—' }}</div>
                    </x-ui.card>
                </div>
                <div class="col-md-6">
                    <x-ui.card label="Nabywca" reveal class="h-100">
                        <div class="fw-semibold">{{ $invoice->buyer_name ?? '—' }}</div>
                        @if($invoice->buyer_identifier)
                            <div class="font-mono text-muted mt-1">{{ $invoice->buyer_identifier_type }} {{ $invoice->buyer_identifier }}</div>
                        @endif
                    </x-ui.card>
                </div>
            </div>

            <x-ui.card label="Daty" reveal class="mt-3">
                <div class="ksef-meta-grid">
                    <div>
                        <div class="ksef-field-label">Wystawienia</div>
                        <div class="font-mono">{{ $invoice->issue_date->format('Y-m-d') }}</div>
                    </div>
                    <div>
                        <div class="ksef-field-label">Nadanie numeru KSeF</div>
                        <div class="font-mono">{{ $invoice->acquisition_date?->format('Y-m-d H:i') ?? '—' }}</div>
                    </div>
                    <div>
                        <div class="ksef-field-label">Zapis w KSeF</div>
                        <div class="font-mono">{{ $invoice->permanent_storage_date?->format('Y-m-d H:i') ?? '—' }}</div>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card label="Spółka" reveal class="mt-3">
                <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                    <div>
                        <a href="{{ route('companies.ksef.show', $invoice->company) }}" class="fw-semibold">{{ $invoice->company->name }}</a>
                        <div class="small text-muted mt-1">
                            {{ $invoice->subject_role === \App\Models\KsefInvoice::ROLE_BUYER ? 'Jako nabywca' : 'Jako sprzedawca' }}
                        </div>
                    </div>
                </div>
            </x-ui.card>

            @if($invoice->corrected_invoice_hash)
                <x-ui.card label="Korekta" reveal class="mt-3">
                    @if($correctedInvoice)
                        <a href="{{ route('ksef-invoices.show', $correctedInvoice) }}">{{ $correctedInvoice->invoice_number }}</a>
                        <div class="font-mono small text-muted mt-1">{{ $correctedInvoice->ksef_number }}</div>
                    @else
                        <p class="small text-muted mb-0">Faktury korygowanej nie ma jeszcze w systemie.</p>
                    @endif
                </x-ui.card>
            @endif
        </div>

        <div class="col-lg-4">
            <x-ui.card label="Szczegóły" reveal>
                <dl class="ksef-dl mb-0">
                    <div>
                        <dt>Numer KSeF</dt>
                        <dd class="font-mono">{{ $invoice->ksef_number }}</dd>
                    </div>
                    <div>
                        <dt>XML</dt>
                        <dd>
                            <x-ui.badge variant="{{ $invoice->xmlStatusBadgeVariant() }}">{{ $invoice->xmlStatusLabel() }}</x-ui.badge>
                            @if($invoice->xml_fetched_at)
                                <div class="font-mono small text-muted mt-1">{{ $invoice->xml_fetched_at->format('Y-m-d H:i') }}</div>
                            @endif
                            @if($invoice->xml_error)
                                <div class="small text-danger mt-1">{{ $invoice->xml_error }}</div>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt>Skrót SHA-256</dt>
                        <dd class="font-mono small text-break">{{ $invoice->invoice_hash }}</dd>
                    </div>
                    <div>
                        <dt>Pobrano</dt>
                        <dd>
                            <span class="font-mono">{{ $invoice->created_at->format('Y-m-d H:i') }}</span>
                            @if($invoice->syncRun)
                                <div class="small text-muted mt-1">
                                    {{ $invoice->syncRun->date_from->format('d.m.Y') }}–{{ $invoice->syncRun->date_to->format('d.m.Y') }}
                                    · {{ $invoice->syncRun->triggeredBy?->name ?? 'system' }}
                                </div>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt>Schemat</dt>
                        <dd class="font-mono">{{ $invoice->form_code ?? '—' }}</dd>
                    </div>
                </dl>
            </x-ui.card>

            @if($xmlPreview)
                <x-ui.card label="XML" reveal class="mt-3">
                    <div x-data="{ open: false }">
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="open = !open">
                            <i class="bi" :class="open ? 'bi-chevron-down' : 'bi-chevron-right'"></i>
                            <span x-text="open ? 'Ukryj treść' : 'Pokaż treść'"></span>
                        </button>
                        <pre x-show="open" x-cloak class="ksef-xml mt-3 mb-0"><code>{{ $xmlPreview }}</code></pre>
                    </div>
                </x-ui.card>
            @endif
        </div>
    </div>

    <style>
        .ksef-show .ksef-field-label {
            font-size: 0.66rem;
            font-weight: 650;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 0.2rem;
        }
        .ksef-amounts {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.75rem;
        }
        .ksef-amounts > div {
            padding: 0.85rem 0.95rem;
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.02);
        }
        .ksef-amounts__main {
            border-color: rgba(59, 130, 246, 0.4);
            background: rgba(59, 130, 246, 0.06);
        }
        .ksef-amounts__value { font-size: 1.25rem; font-weight: 600; line-height: 1.2; }
        .ksef-amounts__cur {
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--text-muted);
            margin-left: 0.15rem;
        }
        .ksef-meta-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.9rem 1rem;
        }
        .ksef-dl { display: grid; gap: 0.95rem; }
        .ksef-dl dt {
            font-size: 0.66rem;
            font-weight: 650;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 0.15rem;
        }
        .ksef-dl dd { margin: 0; word-break: break-word; }
        .ksef-xml {
            max-height: 28rem;
            overflow: auto;
            padding: 0.85rem 0.95rem;
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            background: rgba(0, 0, 0, 0.22);
            color: var(--text-muted);
            font-size: 0.75rem;
            white-space: pre;
            margin: 0;
        }
        @media (max-width: 767.98px) {
            .ksef-amounts,
            .ksef-meta-grid { grid-template-columns: 1fr; }
        }
    </style>
</x-app-layout>
