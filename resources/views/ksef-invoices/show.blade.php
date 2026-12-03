@php
    $money = fn ($value) => number_format((float) $value, 2, ',', ' ');
@endphp

@php
    $permissions = app(\App\Services\RoutePermissionService::class);
    $user = auth()->user();
    $canFetchXml = ($permission = $permissions->getPermissionForRoute('ksef-invoices.fetch-xml')) === null
        || $user?->hasPermission($permission);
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
                @elseif($canFetchXml)
                    <form method="POST" action="{{ route('ksef-invoices.fetch-xml', $invoice) }}" x-data="{ busy: false }" @submit="busy = true">
                        @csrf
                        <x-ui.button variant="primary" type="submit" x-bind:disabled="busy">
                            <span x-show="!busy"><i class="bi bi-cloud-download"></i> Pobierz plik z KSeF</span>
                            <span x-show="busy" x-cloak><span class="spinner-border spinner-border-sm me-1"></span> Pobieram ten plik…</span>
                        </x-ui.button>
                    </form>
                @endif
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    @if (session('success'))
        <x-ui.alert variant="success" dismissible class="mb-3">{{ session('success') }}</x-ui.alert>
    @endif
    @if (session('error'))
        <x-ui.alert variant="danger" dismissible class="mb-3">{{ session('error') }}</x-ui.alert>
    @endif

    <div class="row g-3 ksef-show">
        <div class="col-lg-8">
            <x-ui.card label="Kwoty" reveal>
                <p class="ksef-origin">Skrót</p>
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
                        <p class="ksef-origin">Skrót</p>
                        @if($invoice->seller_name)
                            <div class="fw-semibold">{{ $invoice->seller_name }}</div>
                        @endif
                        @if($invoice->seller_nip)
                            <div class="font-mono text-muted mt-1">NIP {{ $invoice->seller_nip }}</div>
                        @endif
                        @if($document?->sellerAddress)
                            <div class="mt-2 ksef-address"><span class="ksef-origin is-file">Plik</span> {{ $document->sellerAddress }}</div>
                        @endif
                        @if($document?->sellerContact)
                            <div class="mt-1 ksef-address">{{ $document->sellerContact }}</div>
                        @endif
                    </x-ui.card>
                </div>
                <div class="col-md-6">
                    <x-ui.card label="Nabywca" reveal class="h-100">
                        <p class="ksef-origin">Skrót</p>
                        @if($invoice->buyer_name)
                            <div class="fw-semibold">{{ $invoice->buyer_name }}</div>
                        @endif
                        @if($invoice->buyer_identifier)
                            <div class="font-mono text-muted mt-1">{{ $invoice->buyer_identifier_type }} {{ $invoice->buyer_identifier }}</div>
                        @endif
                        @if($document?->buyerAddress)
                            <div class="mt-2 ksef-address"><span class="ksef-origin is-file">Plik</span> {{ $document->buyerAddress }}</div>
                        @endif
                        @if($document?->buyerContact)
                            <div class="mt-1 ksef-address">{{ $document->buyerContact }}</div>
                        @endif
                    </x-ui.card>
                </div>
            </div>

            @if($document && $document->lines !== [])
                <x-ui.card label="Pozycje" reveal class="mt-3">
                    <p class="ksef-origin is-file">Plik</p>
                    <div class="table-responsive">
                        <table class="ksef-lines">
                            <thead>
                                <tr>
                                    <th>Nazwa</th>
                                    @if($document->lineHas('quantity') || $document->lineHas('unit'))
                                        <th class="text-end">Ilość</th>
                                    @endif
                                    @if($document->lineHas('unitPrice'))
                                        <th class="text-end">Cena netto</th>
                                    @endif
                                    @if($document->lineHas('vatRate'))
                                        <th class="text-end">VAT</th>
                                    @endif
                                    @if($document->lineHas('discount'))
                                        <th class="text-end">Rabat</th>
                                    @endif
                                    @if($document->lineHas('net'))
                                        <th class="text-end">Netto</th>
                                    @endif
                                    @if($document->lineHas('gross'))
                                        <th class="text-end">Brutto</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($document->lines as $line)
                                    <tr>
                                        <td>
                                            {{ $line['name'] }}
                                            @if($line['index'] || $line['pkwiu'] || $line['gtu'] || $line['gtin'])
                                                <div class="ksef-line-meta">
                                                    {{ collect([$line['index'] ? 'indeks '.$line['index'] : null, $line['pkwiu'] ? 'PKWiU '.$line['pkwiu'] : null, $line['gtu'], $line['gtin'] ? 'GTIN '.$line['gtin'] : null])->filter()->implode(' · ') }}
                                                </div>
                                            @endif
                                        </td>
                                        @if($document->lineHas('quantity') || $document->lineHas('unit'))
                                            <td class="text-end font-mono">{{ trim(($line['quantity'] ?? '').' '.($line['unit'] ?? '')) }}</td>
                                        @endif
                                        @if($document->lineHas('unitPrice'))
                                            <td class="text-end font-mono">{{ $line['unitPrice'] }}</td>
                                        @endif
                                        @if($document->lineHas('vatRate'))
                                            <td class="text-end">{{ $line['vatRate'] }}</td>
                                        @endif
                                        @if($document->lineHas('discount'))
                                            <td class="text-end font-mono">{{ $line['discount'] }}</td>
                                        @endif
                                        @if($document->lineHas('net'))
                                            <td class="text-end font-mono">{{ $line['net'] }}</td>
                                        @endif
                                        @if($document->lineHas('gross'))
                                            <td class="text-end font-mono">{{ $line['gross'] }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ui.card>
            @endif

            <x-ui.card label="Daty" reveal class="mt-3">
                <p class="ksef-origin">Skrót</p>
                <div class="ksef-meta-grid">
                    <div>
                        <div class="ksef-field-label">Wystawienia</div>
                        <div class="font-mono">{{ $invoice->issue_date->format('Y-m-d') }}</div>
                    </div>
                    @if($invoice->invoicing_date)
                        <div>
                            <div class="ksef-field-label">Przyjęcie w KSeF</div>
                            <div class="font-mono">{{ $invoice->invoicing_date->format('Y-m-d H:i') }}</div>
                        </div>
                    @endif
                    @if($invoice->acquisition_date)
                        <div>
                            <div class="ksef-field-label">Nadanie numeru KSeF</div>
                            <div class="font-mono">{{ $invoice->acquisition_date->format('Y-m-d H:i') }}</div>
                        </div>
                    @endif
                    @if($invoice->permanent_storage_date)
                        <div>
                            <div class="ksef-field-label">Zapis w KSeF</div>
                            <div class="font-mono">{{ $invoice->permanent_storage_date->format('Y-m-d H:i') }}</div>
                        </div>
                    @endif
                    @if($document?->hasSalePeriod())
                        <div>
                            <div class="ksef-field-label">Sprzedaży <span class="ksef-origin is-file">Plik</span></div>
                            <div class="font-mono">
                                @if($document->saleDate)
                                    {{ $document->saleDate }}
                                @else
                                    {{ $document->saleFrom ?? '…' }} – {{ $document->saleTo ?? '…' }}
                                @endif
                            </div>
                            @if($document->issuePlace)
                                <div class="small mt-1">{{ $document->issuePlace }}</div>
                            @endif
                        </div>
                    @elseif($document?->issuePlace)
                        <div>
                            <div class="ksef-field-label">Miejsce <span class="ksef-origin is-file">Plik</span></div>
                            <div>{{ $document->issuePlace }}</div>
                        </div>
                    @endif
                </div>
            </x-ui.card>

            @if($document?->hasPayment())
                <x-ui.card label="Płatność" reveal class="mt-3">
                    <p class="ksef-origin is-file">Plik</p>
                    <div class="ksef-meta-grid">
                        @if($document->paymentMethod)
                            <div>
                                <div class="ksef-field-label">Forma</div>
                                <div>{{ $document->paymentMethod }}</div>
                            </div>
                        @endif
                        @if($document->paymentDue)
                            <div>
                                <div class="ksef-field-label">Termin</div>
                                <div class="font-mono">{{ $document->paymentDue }}</div>
                            </div>
                        @endif
                        @if($document->paidOn)
                            <div>
                                <div class="ksef-field-label">Zapłacono</div>
                                <div class="font-mono">{{ $document->paidOn }}</div>
                            </div>
                        @endif
                        @if($document->bankAccount)
                            <div>
                                <div class="ksef-field-label">Rachunek</div>
                                <div class="font-mono">{{ $document->bankAccount }}</div>
                                @if($document->bankName)
                                    <div class="small mt-1">{{ $document->bankName }}</div>
                                @endif
                            </div>
                        @endif
                    </div>
                </x-ui.card>
            @endif

            @if($document && $document->rates !== [])
                <x-ui.card label="Stawki VAT" reveal class="mt-3">
                    <p class="ksef-origin is-file">Plik</p>
                    <div class="ksef-meta-grid">
                        @foreach($document->rates as $rate)
                            <div>
                                <div class="ksef-field-label">{{ $rate['label'] }}</div>
                                <div class="font-mono">
                                    {{ $rate['net'] }} netto
                                    @if($rate['vat'])
                                        · {{ $rate['vat'] }} VAT
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif

            @if($document && $document->parties !== [])
                <x-ui.card label="Pozostałe podmioty" reveal class="mt-3">
                    <p class="ksef-origin is-file">Plik</p>
                    @foreach($document->parties as $party)
                        <div class="{{ $loop->first ? '' : 'mt-3' }}">
                            <div class="ksef-field-label">{{ $party['role'] }}</div>
                            <div class="fw-semibold">{{ $party['name'] }}</div>
                            @if($party['address'])
                                <div class="ksef-address mt-1">{{ $party['address'] }}</div>
                            @endif
                        </div>
                    @endforeach
                </x-ui.card>
            @endif

            @if($document && $document->facts !== [])
                <x-ui.card label="Z pliku" reveal class="mt-3">
                    <p class="ksef-origin is-file">Plik</p>
                    <div class="ksef-meta-grid">
                        @foreach($document->facts as $fact)
                            <div>
                                <div class="ksef-field-label">{{ $fact['label'] }}</div>
                                <div>{{ $fact['value'] }}</div>
                            </div>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif

            @if($document && $document->notes !== [])
                <x-ui.card label="Adnotacje" reveal class="mt-3">
                    <p class="ksef-origin is-file">Plik</p>
                    <ul class="ksef-notes mb-0">
                        @foreach($document->notes as $note)
                            <li>{{ $note }}</li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endif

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
                <p class="ksef-origin">Skrót</p>
                <dl class="ksef-dl mb-0">
                    <div>
                        <dt>Numer KSeF</dt>
                        <dd class="font-mono">{{ $invoice->ksef_number }}</dd>
                    </div>
                    <div>
                        <dt>XML</dt>
                        <dd>
                            <x-ui.badge variant="{{ $invoice->xmlStatusBadgeVariant() }}">{{ $invoice->xmlStatusLabel() }}</x-ui.badge>
                            @unless($invoice->xml)
                                <div class="small mt-1">Nazwy stron i kwoty są już ze skrótu. Pozycje, adres i płatność dojdą z pliku.</div>
                            @endunless
                            @if($invoice->xml_fetched_at)
                                <div class="font-mono small text-muted mt-1">{{ $invoice->xml_fetched_at->format('Y-m-d H:i') }}</div>
                            @endif
                            @if($invoice->xml_error)
                                <div class="small text-danger mt-1">{{ $invoice->xml_error }}</div>
                            @endif
                        </dd>
                    </div>
                    @if($invoice->invoice_hash)
                        <div>
                            <dt>Skrót SHA-256</dt>
                            <dd class="font-mono small text-break">{{ $invoice->invoice_hash }}</dd>
                        </div>
                    @endif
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
                    @if($invoice->form_code)
                        <div>
                            <dt>Schemat</dt>
                            <dd class="font-mono">{{ $invoice->form_code }}</dd>
                        </div>
                    @endif
                    @if($invoice->invoicing_mode)
                        <div>
                            <dt>Tryb</dt>
                            <dd>{{ $invoice->invoicing_mode }}</dd>
                        </div>
                    @endif
                    @if($invoice->is_self_invoicing)
                        <div>
                            <dt>Samofakturowanie</dt>
                            <dd>Tak</dd>
                        </div>
                    @endif
                </dl>
            </x-ui.card>

            @if($xmlPreview)
                <x-ui.card label="Plik źródłowy" reveal class="mt-3">
                    <div x-data="{ open: false }">
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="open = !open">
                            <i class="bi" :class="open ? 'bi-chevron-down' : 'bi-chevron-right'"></i>
                            <span x-text="open ? 'Ukryj XML' : 'Pokaż XML'"></span>
                        </button>
                        <pre x-show="open" x-cloak class="ksef-xml mt-3 mb-0"><code>{{ $xmlPreview }}</code></pre>
                    </div>
                </x-ui.card>
            @endif
        </div>
    </div>

    <style>
        .ksef-show .ksef-field-label {
            font-size: 0.72rem;
            font-weight: 650;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #cbd5e1;
            margin-bottom: 0.25rem;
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
            grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr));
            gap: 0.9rem 1rem;
        }
        .ksef-origin {
            display: inline-block;
            margin: 0 0 0.55rem;
            padding: 0.05rem 0.4rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.08);
            color: #e2e8f0;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        .ksef-origin.is-file {
            margin: 0 0.35rem 0.55rem 0;
            background: rgba(74, 222, 128, 0.16);
            color: #bbf7d0;
        }
        .ksef-line-meta { margin-top: 0.2rem; color: #cbd5e1; font-size: 0.78rem; font-weight: 500; }
        .ksef-address { color: #e2e8f0; line-height: 1.4; }
        .ksef-lines {
            width: 100%;
            border-collapse: collapse;
            color: #e2e8f0;
        }
        .ksef-lines th {
            padding: 0 0.55rem 0.55rem 0;
            font-size: 0.72rem;
            font-weight: 650;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #cbd5e1;
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
        }
        .ksef-lines td {
            padding: 0.7rem 0.55rem 0.7rem 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            vertical-align: top;
        }
        .ksef-lines tr:last-child td { border-bottom: 0; }
        .ksef-lines td:first-child { color: #fff; font-weight: 600; }
        .ksef-notes {
            margin: 0;
            padding-left: 1.1rem;
            color: #e2e8f0;
            display: grid;
            gap: 0.35rem;
        }
        .ksef-dl { display: grid; gap: 0.95rem; }
        .ksef-dl dt {
            font-size: 0.72rem;
            font-weight: 650;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #cbd5e1;
            margin-bottom: 0.2rem;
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
