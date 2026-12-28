@php
    /** @var \App\Models\BankTransactionSplit $split */
    /** @var \App\Models\BankTransaction $transaction */
    $sid = $split->id;
    $pickerKey = 's:'.$sid;
    $groupKey = \App\Support\CostTaxonomy::groupOf($split->category) ?? 'other';
    $groupLabel = $categoryGroupOptions[$groupKey] ?? $groupKey;
    $leafLabel = $split->category
        ? \App\Support\CostTaxonomy::shortLabel($split->category)
        : null;
    $catSource = $split->categorySourceLabel();
    $catTitle = $split->category
        ? trim($groupLabel.($leafLabel ? ' · '.$leafLabel : '').($catSource ? ' · '.$catSource : ''))
        : null;
    $context = $split->concernableLabel();
    $mpkLabel = $split->resolvedMpkLabel();
    $irrelevant = (bool) $transaction->financially_irrelevant;
    $isLastChild = $isLastChild ?? false;
@endphp
<tr
    wire:key="bank-split-{{ $sid }}"
    @class([
        'bank-ops-row',
        'bank-ops-row--child',
        'bank-ops-row--child-last' => $isLastChild,
        'bank-ops-row--irrelevant' => $irrelevant,
        'cr-row',
    ])
    :class="{
        'cr-row--saved': savedId === {{ $transaction->id }},
        'is-split-revealing': isSplitRevealing({{ $transaction->id }}),
    }"
    x-show="!isSplitCollapsed({{ $transaction->id }})"
    x-cloak
>
    @if($canUpdate)
        <td class="bank-select-cell" aria-hidden="true"></td>
    @endif
    <td class="bank-zone bank-zone--bank" data-zone="Bank">
        <div class="bank-zone__fade" aria-hidden="true"></div>
        <div class="bank-zone__body">
            @include('livewire.partials.bank-split-fields')
        </div>
    </td>

    <td class="bank-zone bank-zone--sys" data-zone="Kontekst">
        <div class="bank-zone__fade" aria-hidden="true"></div>
        <div class="bank-zone__body">
            @include('livewire.partials.bank-transaction-system', [
                'transaction' => $transaction,
                'split' => $split,
                'canUpdate' => $canUpdate,
            ])
        </div>
    </td>

    <td class="bank-zone bank-zone--pnl" data-zone="Klasyfikacja">
        <div class="bank-zone__fade" aria-hidden="true"></div>
        <div class="bank-zone__body">
            <div class="bank-pnl-stack">
                <div class="bank-pnl-cat">
                    @if($canUpdate)
                        <button
                            type="button"
                            @class(['bank-cat-chip', 'bank-cat-chip--empty' => ! $split->category])
                            data-edi-category
                            data-bank-open="category" data-picker-for="{{ $pickerKey }}" data-selected-category="{{ $split->category }}"
                            data-tip="{{ $catTitle ?: 'Ustaw kategorię P&L' }}"
                        >
                            @if($split->category)
                                <span class="bank-cat-chip__group">{{ $groupLabel }}</span>
                                <span class="bank-cat-chip__leaf">{{ $leafLabel }}</span>
                            @else
                                + Ustaw kategorię
                            @endif
                        </button>
                        @include('livewire.partials.bank-concern-tags', [
                            'owner' => $split,
                            'pickerKey' => $pickerKey,
                            'canUpdate' => $canUpdate,
                        ])
                    @else
                        @if($split->category)
                            <span class="bank-cat-chip bank-cat-chip--readonly" data-tip="{{ $catTitle }}">
                                <span class="bank-cat-chip__group">{{ $groupLabel }}</span>
                                <span class="bank-cat-chip__leaf">{{ $leafLabel }}</span>
                            </span>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                        @include('livewire.partials.bank-concern-tags', [
                            'owner' => $split,
                            'pickerKey' => $pickerKey,
                            'canUpdate' => false,
                        ])
                    @endif
                </div>

                @include('livewire.partials.bank-mpk-cell', [
                    'pickerKey' => $pickerKey,
                    'mpkOwner' => $split,
                    'label' => $mpkLabel,
                    'canUpdate' => $canUpdate,
                ])

                <div class="bank-pnl-period">
                    @include('livewire.partials.bank-period-card', [
                        'model' => "splitRows.{$sid}.period",
                        'value' => $splitRows[$sid]['period'] ?? $split->periodKey(),
                        'canUpdate' => $canUpdate,
                    ])
                    @error("splitRows.$sid.period")<span class="cr-inline-error">{{ $message }}</span>@enderror
                </div>
                <div class="bank-pnl-flag"></div>
            </div>
        </div>
    </td>

    <td class="bank-zone bank-zone--docs" data-zone="Faktury">
        <div class="bank-zone__fade" aria-hidden="true"></div>
        <div class="bank-zone__body">
            @include('livewire.partials.bank-doc-icons', [
                'transaction' => $transaction,
                'split' => $split,
                'canUpdate' => $canUpdate,
            ])
        </div>
    </td>
</tr>
