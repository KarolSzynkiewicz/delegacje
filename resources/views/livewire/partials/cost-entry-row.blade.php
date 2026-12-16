@props(['entry', 'canUpdate' => false, 'lp' => null, 'nested' => false, 'batchId' => null])

@php
    $id = $entry->id;
    $amount = $entry->amount();
    $currency = $entry->currency();
    $sourceDate = $entry->sourceDate();
    $context = $entry->sourceContext();
    $concernableUrl = $entry->concernableUrl();
    $sourceUrl = $entry->sourceUrl();
    $ksefLinks = $entry->activeCostLinks
        ->filter(fn ($l) => $l->ksef_invoice_id && $l->ksefInvoice)
        ->unique('ksef_invoice_id');
    $bankLinks = $entry->activeCostLinks
        ->filter(fn ($l) => $l->bank_transaction_id && $l->bankTransaction)
        ->unique('bank_transaction_id');
@endphp

<tr
    wire:key="cost-entry-{{ $id }}"
    class="cr-row{{ $nested ? ' cr-row--batch-child' : '' }}"
    :class="{ 'cr-row--saved': savedId === {{ $id }} }"
    @if($nested && $batchId) x-cloak x-show="openBatches[{{ (int) $batchId }}]" @endif
>
    <td class="cr-select-cell">
        @include('livewire.partials.cost-entry-select', ['layout' => 'row'])
    </td>
    <td class="text-end cr-lp font-mono">
        @if($nested)
            <i class="bi bi-arrow-return-right" aria-hidden="true"></i>
        @else
            {{ $lp }}
        @endif
    </td>
    <td class="cr-dim cr-zz-cell">
        @include('livewire.partials.cost-payment-code', ['code' => $entry->paymentCode(), 'childCode' => $nested])
    </td>
    <td class="cr-dim">
        @include('livewire.partials.cost-entry-fields', ['layout' => 'row'])
    </td>

    <td class="cr-dim cr-cat-cell">
        @php
            $groupKey = $rows[$id]['category_group'] ?? \App\Support\CostTaxonomy::groupOf($entry->category) ?? 'other';
            $groupLabel = $categoryGroupOptions[$groupKey] ?? $groupKey;
            $subLabel = \App\Support\CostTaxonomy::shortLabel($entry->category);
        @endphp
        <div class="cr-category">
            <span class="cr-cat-trigger__group">{{ $groupLabel }}</span>
            <span class="cr-cat-trigger__sub">{{ $subLabel }}</span>
        </div>
    </td>

    <td class="cr-dim cr-concern-cell">
        @if($context)
            @if($concernableUrl)
                <a href="{{ $concernableUrl }}" class="table-link cr-link" data-tip="{{ $context }}">
                    <span class="cr-link__text">{{ $context }}</span>
                    <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                </a>
            @else
                <span class="cr-context">{{ $context }}</span>
            @endif
        @else
            <span class="text-muted small">—</span>
        @endif
    </td>

    <td class="text-end cr-dim">
        @if($amount !== null)
            <span class="cr-amount fw-semibold font-mono">{{ number_format($amount, 2, ',', ' ') }}</span>
            <span class="cr-amount text-muted small">{{ $currency }}</span>
        @else
            <span class="text-muted">—</span>
        @endif
        <span class="cr-date font-mono d-block">{{ $sourceDate?->format('Y-m-d') ?? '—' }}</span>
    </td>

    <td class="cr-dim">
        @if($ksefLinks->isNotEmpty())
            <div class="cr-links">
                @foreach($ksefLinks as $link)
                    <a
                        href="{{ route('ksef-invoices.show', $link->ksefInvoice) }}"
                        class="table-link cr-link"
                        data-tip="FV KSeF: {{ $link->ksefInvoice->invoice_number }}"
                    >
                        <i class="bi bi-file-earmark-text"></i>
                        <span class="cr-link__text">{{ $link->ksefInvoice->invoice_number }}</span>
                    </a>
                @endforeach
            </div>
        @else
            <span class="text-muted small">—</span>
        @endif
    </td>

    <td class="cr-dim">
        @include('livewire.partials.cost-entry-bank-links', ['entry' => $entry, 'bankLinks' => $bankLinks])
    </td>
</tr>
