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

<tr
    wire:key="cost-entry-{{ $id }}"
    class="cr-row"
    :class="{ 'cr-row--saved': savedId === {{ $id }} }"
>
    <td class="cr-dim">
        <input
            type="text"
            class="form-control form-control-sm cr-inline cr-inline--name @error("rows.$id.name") is-invalid @enderror"
            wire:model.blur="rows.{{ $id }}.name"
            value="{{ $rows[$id]['name'] ?? $entry->name }}"
            placeholder="Nazwa kosztu"
            maxlength="255"
            aria-label="Nazwa kosztu"
            @disabled(! $canUpdate)
        >
        @error("rows.$id.name")<span class="cr-inline-error">{{ $message }}</span>@enderror
    </td>

    <td class="cr-dim cr-cat-cell">
        @php
            $groupKey = $rows[$id]['category_group'] ?? \App\Support\CostTaxonomy::groupOf($entry->category) ?? 'other';
            $groupLabel = $categoryGroupOptions[$groupKey] ?? $groupKey;
            $subLabel = \App\Support\CostTaxonomy::shortLabel($entry->category);
        @endphp
        <div class="cr-cat-trigger cr-cat-trigger--readonly" title="Tag z systemu — P&amp;L ustawiasz na wyciągu">
            <span class="cr-cat-trigger__group">{{ $groupLabel }}</span>
            <span class="cr-cat-trigger__sub">{{ $subLabel }}</span>
        </div>
    </td>

    <td class="cr-dim cr-concern-cell">
        @if($context)
            @if($concernableUrl)
                <a href="{{ $concernableUrl }}" class="cr-link" title="{{ $context }}">
                    <span class="cr-link__text">{{ $context }}</span>
                </a>
            @else
                <span class="cr-context" title="{{ $context }}">{{ $context }}</span>
            @endif
        @else
            <span class="text-muted small">—</span>
        @endif
    </td>

    <td class="cr-dim">
        <span class="cr-date font-mono">{{ $sourceDate?->format('Y-m-d') ?? '—' }}</span>
    </td>

    <td class="text-end text-nowrap cr-dim">
        @if($amount !== null)
            <span class="cr-amount fw-semibold font-mono">{{ number_format($amount, 2, ',', ' ') }}</span>
            <span class="cr-amount text-muted small">{{ $currency }}</span>
        @else
            <span class="text-muted">—</span>
        @endif
    </td>

    <td class="cr-dim">
        <input
            type="text"
            class="form-control form-control-sm cr-inline cr-inline--comment @error("rows.$id.comment") is-invalid @enderror"
            wire:model.blur="rows.{{ $id }}.comment"
            value="{{ $rows[$id]['comment'] ?? ($entry->comment ?? '') }}"
            placeholder="Komentarz…"
            aria-label="Komentarz"
            @disabled(! $canUpdate)
        >
        @error("rows.$id.comment")<span class="cr-inline-error">{{ $message }}</span>@enderror
    </td>

    <td class="cr-dim">
        @if($ksefLinks->isNotEmpty())
            <div class="cr-links">
                @foreach($ksefLinks as $link)
                    <a
                        href="{{ route('ksef-invoices.show', $link->ksefInvoice) }}"
                        class="cr-link"
                        title="FV KSeF: {{ $link->ksefInvoice->invoice_number }}"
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
        @if($bankLinks->isNotEmpty())
            <div class="cr-links">
                @foreach($bankLinks as $link)
                    <a
                        href="{{ route('bank-transactions.show', $link->bankTransaction) }}"
                        class="cr-link"
                        title="Wyciąg: {{ $link->bankTransaction->displayTitle() }}"
                    >
                        <i class="bi bi-bank"></i>
                        <span class="cr-link__text">{{ $link->bankTransaction->displayTitle() }}</span>
                    </a>
                @endforeach
            </div>
        @else
            <span class="text-muted small">—</span>
        @endif
    </td>

    <td class="text-end">
        @if($sourceUrl)
            <a href="{{ $sourceUrl }}" class="cr-source-link" title="Otwórz źródło: {{ $entry->source_type_label }}">
                <i class="bi bi-box-arrow-up-right"></i>
            </a>
        @endif
    </td>
</tr>
