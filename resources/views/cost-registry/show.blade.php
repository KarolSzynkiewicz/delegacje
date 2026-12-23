@php
    $amount = $entry->amount();
    $currency = $entry->currency();
    $context = $entry->sourceContext();
    $concernableUrl = $entry->concernableUrl();
    $sourceUrl = $entry->sourceUrl();
    $bankLinks = $entry->activeCostLinks
        ->filter(fn ($l) => $l->bank_transaction_id && $l->bankTransaction)
        ->unique('bank_transaction_id');
    $ksefLinks = $entry->activeCostLinks
        ->filter(fn ($l) => $l->ksef_invoice_id && $l->ksefInvoice)
        ->unique('ksef_invoice_id');
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header :title="$entry->name">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('cost-registry.index') }}" action="back">
                    Rejestr kosztów
                </x-ui.button>
            </x-slot>
            <x-slot name="right">
                <x-ui.badge :variant="$entry->sourceBadgeVariant()">{{ $entry->source_type_label }}</x-ui.badge>
                @if($entry->paymentCode())
                    <x-ui.badge variant="secondary" class="font-mono">{{ $entry->paymentCode() }}</x-ui.badge>
                @endif
                @if($sourceUrl)
                    <x-ui.button variant="ghost" href="{{ $sourceUrl }}">
                        <i class="bi bi-box-arrow-up-right"></i> Źródło
                    </x-ui.button>
                @endif
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="row g-3">
        <div class="col-lg-8">
            <x-ui.card label="Koszt" reveal>
                <x-ui.detail-list>
                    <x-ui.detail-item label="Kwota:">
                        <strong class="font-mono">
                            {{ $amount !== null ? number_format((float) $amount, 2, ',', ' ') : '—' }}
                            {{ $currency }}
                        </strong>
                    </x-ui.detail-item>
                    <x-ui.detail-item label="Kategoria:">{{ $entry->category_label }}</x-ui.detail-item>
                    <x-ui.detail-item label="Okres:">{{ $entry->period_label }}</x-ui.detail-item>
                    <x-ui.detail-item label="Data:">{{ $entry->sourceDate()?->format('Y-m-d') ?? '—' }}</x-ui.detail-item>
                    <x-ui.detail-item label="Spółka:">{{ $entry->company?->name ?? '—' }}</x-ui.detail-item>
                    <x-ui.detail-item label="Tagi:">
                        @include('livewire.partials.cost-entry-concerns', ['entry' => $entry, 'context' => $context])
                    </x-ui.detail-item>
                    @if($entry->mpkLabel())
                        <x-ui.detail-item label="MPK:">{{ $entry->mpkLabel() }}</x-ui.detail-item>
                    @endif
                    @if($entry->comment)
                        <x-ui.detail-item label="Komentarz:" :full-width="true">{{ $entry->comment }}</x-ui.detail-item>
                    @endif
                </x-ui.detail-list>
            </x-ui.card>
        </div>
        <div class="col-lg-4">
            <x-ui.card label="Dokument" reveal>
                @if($entry->hasInvoice())
                    <a href="{{ route('cost-registry.invoice', $entry) }}" class="table-link" target="_blank" rel="noopener">
                        <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                        {{ $entry->invoiceLabel() }}
                    </a>
                @else
                    <p class="small text-muted mb-0">Brak załączonego pliku FV.</p>
                @endif
            </x-ui.card>

            <x-ui.card label="Powiązania" reveal class="mt-3">
                <div class="small text-muted mb-2">Bank</div>
                @forelse($bankLinks as $link)
                    <div class="mb-2">
                        <a href="{{ route('bank-transactions.show', $link->bankTransaction) }}" class="table-link">
                            {{ $link->bankTransaction->displayTitle() }}
                        </a>
                        <div class="font-mono text-muted">{{ number_format((float) $link->amount, 2, ',', ' ') }} {{ $link->currency }}</div>
                    </div>
                @empty
                    <p class="small text-muted mb-3">Brak operacji bankowej.</p>
                @endforelse

                <div class="small text-muted mb-2 mt-3">KSeF</div>
                @forelse($ksefLinks as $link)
                    <div class="mb-2">
                        <a href="{{ route('ksef-invoices.show', $link->ksefInvoice) }}" class="table-link">
                            {{ $link->ksefInvoice->invoice_number }}
                        </a>
                        <div class="text-muted">{{ $link->ksefInvoice->seller_name }}</div>
                    </div>
                @empty
                    <p class="small text-muted mb-0">Brak faktury KSeF.</p>
                @endforelse
            </x-ui.card>
        </div>
    </div>
    <style>
        .concern-tags { display: flex; flex-wrap: wrap; gap: .22rem; align-items: center; }
        .concern-tag {
            display: inline-flex; align-items: center; gap: .12rem;
            padding: .12rem .45rem; border-radius: 999px;
            font-size: .78rem; line-height: 1.2; color: #fde68a;
            background: rgba(245, 158, 11, .14); border: 1px solid rgba(245, 158, 11, .28);
        }
        .concern-tag__link { color: inherit; text-decoration: none; }
    </style>
</x-app-layout>
