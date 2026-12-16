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

<div
    wire:key="cost-entry-card-{{ $id }}"
    @if($nested && $batchId) x-cloak x-show="openBatches[{{ (int) $batchId }}]" @endif
>
<x-ui.card class="dt-card cr-card{{ $nested ? ' cr-card--batch-child' : '' }}">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        @include('livewire.partials.cost-entry-select', ['layout' => 'card'])
        @include('livewire.partials.cost-payment-code', ['code' => $entry->paymentCode(), 'childCode' => $nested])
        <div class="text-end ms-auto">
            <span class="cr-amount font-mono fw-semibold">{{ $amount !== null ? number_format($amount, 2, ',', ' ').' '.$currency : '—' }}</span>
            <span class="cr-date font-mono d-block">{{ $sourceDate?->format('Y-m-d') }}</span>
        </div>
    </div>
    @include('livewire.partials.cost-entry-fields', ['layout' => 'card'])

    <div class="dt-card__row">
        <span class="dt-card__label">Kategoria</span>
        <div class="dt-card__value">
            @php
                $groupKey = $rows[$id]['category_group'] ?? \App\Support\CostTaxonomy::groupOf($entry->category) ?? 'other';
                $groupLabel = $categoryGroupOptions[$groupKey] ?? $groupKey;
                $subLabel = \App\Support\CostTaxonomy::shortLabel($entry->category);
            @endphp
            <div class="cr-category">
                <span class="cr-cat-trigger__group">{{ $groupLabel }}</span>
                <span class="cr-cat-trigger__sub">{{ $subLabel }}</span>
            </div>
        </div>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Dotyczy</span>
        <span class="dt-card__value">
            @if($context)
                @if($concernableUrl)
                    <a href="{{ $concernableUrl }}" class="table-link cr-link">
                        <span>{{ $context }}</span>
                        <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                    </a>
                @else
                    {{ $context }}
                @endif
            @else
                —
            @endif
        </span>
    </div>

    @if($ksefLinks->isNotEmpty())
    <div class="dt-card__row">
        <span class="dt-card__label">KSeF</span>
        <span class="dt-card__value">
            @foreach($ksefLinks as $link)
                <a href="{{ route('ksef-invoices.show', $link->ksefInvoice) }}" class="table-link cr-link">
                    <i class="bi bi-file-earmark-text"></i>
                    <span class="cr-link__text">{{ $link->ksefInvoice->invoice_number }}</span>
                </a>
            @endforeach
        </span>
    </div>
    @endif

    <div class="dt-card__row">
        <span class="dt-card__label">Bank</span>
        <div class="dt-card__value">
            @include('livewire.partials.cost-entry-bank-links', ['layout' => 'card'])
        </div>
    </div>
</x-ui.card>
</div>
