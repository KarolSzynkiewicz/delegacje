<x-ui.card class="dt-card" wire:key="ksef-invoice-card-{{ $invoice->id }}">
    <div class="dt-card__title">
        <a href="{{ route('ksef-invoices.show', $invoice) }}" class="stretched-link">{{ $invoice->invoice_number }}</a>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Sprzedawca</span>
        <span class="dt-card__value">{{ $invoice->seller_name ?? $invoice->seller_nip }}</span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Wystawiona</span>
        <span class="dt-card__value font-mono">{{ $invoice->issue_date->format('Y-m-d') }}</span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Brutto</span>
        <span class="dt-card__value font-mono">{{ number_format((float) $invoice->gross_amount, 2, ',', ' ') }} {{ $invoice->currency }}</span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Spółka</span>
        <span class="dt-card__value">{{ $invoice->company?->name }}</span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Rodzaj</span>
        <span class="dt-card__value">
            <x-ui.badge variant="{{ $invoice->isCorrection() ? 'warning' : 'secondary' }}">{{ $invoice->invoiceTypeLabel() }}</x-ui.badge>
        </span>
    </div>
</x-ui.card>
