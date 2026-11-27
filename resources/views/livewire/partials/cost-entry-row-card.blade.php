@props(['entry', 'canUpdate' => false])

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

<x-ui.card class="dt-card cr-card" wire:key="cost-entry-card-{{ $id }}">
    <div class="dt-card__title mb-2 d-flex justify-content-between align-items-start gap-2">
        <div class="flex-grow-1 min-w-0">
            <input
                type="text"
                class="form-control form-control-sm cr-inline cr-inline--name w-100 @error("rows.$id.name") is-invalid @enderror"
                wire:model.blur="rows.{{ $id }}.name"
                value="{{ $rows[$id]['name'] ?? $entry->name }}"
                placeholder="Nazwa kosztu"
                maxlength="255"
                aria-label="Nazwa kosztu"
                @disabled(! $canUpdate)
            >
            @error("rows.$id.name")<span class="cr-inline-error">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Kategoria</span>
        <span class="dt-card__value">
            @php
                $groupKey = $rows[$id]['category_group'] ?? \App\Support\CostTaxonomy::groupOf($entry->category) ?? 'other';
                $groupLabel = $categoryGroupOptions[$groupKey] ?? $groupKey;
                $subLabel = \App\Support\CostTaxonomy::shortLabel($entry->category);
            @endphp
            <div class="cr-cat-trigger cr-cat-trigger--readonly" title="Tag z systemu — P&amp;L ustawiasz na wyciągu">
                <span class="cr-cat-trigger__group">{{ $groupLabel }}</span>
                <span class="cr-cat-trigger__sub">{{ $subLabel }}</span>
            </div>
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Dotyczy</span>
        <span class="dt-card__value">
            @if($context)
                @if($concernableUrl)
                    <a href="{{ $concernableUrl }}" class="cr-link"><span class="cr-link__text">{{ $context }}</span></a>
                @else
                    {{ $context }}
                @endif
            @else
                —
            @endif
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Kwota</span>
        <span class="dt-card__value">
            @if($amount !== null)
                <span class="cr-amount fw-semibold font-mono">{{ number_format($amount, 2, ',', ' ') }} {{ $currency }}</span>
            @else
                —
            @endif
            <span class="cr-date font-mono ms-auto">{{ $sourceDate?->format('Y-m-d') ?? '' }}</span>
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Komentarz</span>
        <span class="dt-card__value">
            <input
                type="text"
                class="form-control form-control-sm cr-inline cr-inline--comment w-100 @error("rows.$id.comment") is-invalid @enderror"
                wire:model.blur="rows.{{ $id }}.comment"
                value="{{ $rows[$id]['comment'] ?? ($entry->comment ?? '') }}"
                placeholder="Komentarz…"
                aria-label="Komentarz"
                @disabled(! $canUpdate)
            >
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">KSeF</span>
        <span class="dt-card__value">
            @forelse($ksefLinks as $link)
                <a href="{{ route('ksef-invoices.show', $link->ksefInvoice) }}" class="cr-link d-block">
                    <i class="bi bi-file-earmark-text"></i>
                    <span class="cr-link__text">{{ $link->ksefInvoice->invoice_number }}</span>
                </a>
            @empty
                —
            @endforelse
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Bank</span>
        <span class="dt-card__value">
            @forelse($bankLinks as $link)
                <a href="{{ route('bank-transactions.show', $link->bankTransaction) }}" class="cr-link d-block">
                    <i class="bi bi-bank"></i>
                    <span class="cr-link__text">{{ $link->bankTransaction->displayTitle() }}</span>
                </a>
            @empty
                —
            @endforelse
        </span>
    </div>

    @if($sourceUrl)
        <div class="dt-card__actions">
            <a href="{{ $sourceUrl }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-box-arrow-up-right me-1"></i>Źródło
            </a>
        </div>
    @endif
</x-ui.card>
