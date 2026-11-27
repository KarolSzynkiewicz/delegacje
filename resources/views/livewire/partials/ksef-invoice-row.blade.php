<tr wire:key="ksef-invoice-{{ $invoice->id }}">
    <td class="font-mono small text-nowrap">{{ $invoice->issue_date->format('Y-m-d') }}</td>
    <td>
        <a href="{{ route('ksef-invoices.show', $invoice) }}" class="ksef-row-link fw-medium">{{ $invoice->invoice_number }}</a>
        <div class="font-mono text-muted" style="font-size: 0.7rem;">{{ $invoice->ksef_number }}</div>
    </td>
    <td>
        {{ $invoice->seller_name ?? '—' }}
        <div class="font-mono text-muted small">{{ $invoice->seller_nip }}</div>
    </td>
    <td class="small">
        {{ $invoice->company?->name }}
        @if($invoice->environment !== 'prod')
            <x-ui.badge variant="info">{{ strtoupper($invoice->environment) }}</x-ui.badge>
        @endif
    </td>
    <td>
        <x-ui.badge variant="{{ $invoice->isCorrection() ? 'warning' : 'secondary' }}">{{ $invoice->invoiceTypeLabel() }}</x-ui.badge>
    </td>
    <td class="text-end font-mono text-nowrap">{{ number_format((float) $invoice->net_amount, 2, ',', ' ') }}</td>
    <td class="text-end font-mono text-nowrap fw-semibold">
        {{ number_format((float) $invoice->gross_amount, 2, ',', ' ') }} <small class="text-muted">{{ $invoice->currency }}</small>
    </td>
    <td>
        <x-ui.badge variant="{{ $invoice->xmlStatusBadgeVariant() }}">{{ $invoice->xmlStatusLabel() }}</x-ui.badge>
    </td>
</tr>
