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
    $catTitle = $split->category
        ? trim($groupLabel.($leafLabel ? ' · '.$leafLabel : ''))
        : null;
    $context = $split->concernableLabel();
    $irrelevant = (bool) $transaction->financially_irrelevant;
    $isLastChild = $isLastChild ?? false;
    $amountRaw = $splitRows[$sid]['amount'] ?? null;
    if ($amountRaw === null) {
        $amountDisplay = (float) $split->amount == 0.0
            ? ''
            : number_format((float) $split->amount, 2, ',', ' ');
    } else {
        $normalized = str_replace([' ', ','], ['', '.'], (string) $amountRaw);
        $amountDisplay = $normalized === '' || ! is_numeric($normalized) || (float) $normalized == 0.0
            ? (string) $amountRaw
            : number_format((float) $normalized, 2, ',', ' ');
        if ($amountRaw === '') {
            $amountDisplay = '';
        }
    }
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
    :class="{ 'cr-row--saved': savedId === {{ $transaction->id }} }"
    x-show="!isSplitCollapsed({{ $transaction->id }})"
    x-cloak
>
    <td class="bank-zone bank-zone--bank" data-zone="Bank">
        <div class="bank-zone__fade" aria-hidden="true"></div>
        <div class="bank-zone__body">
            <div class="bank-bank-grid bank-child-bank">
                <div class="bank-bank-date">
                    <span class="bank-child-tree" aria-hidden="true">{{ $isLastChild ? '└' : '├' }}─</span>
                </div>
                <div class="bank-child-amount {{ $transaction->isDebit() ? 'bank-amount--debit' : 'bank-amount--credit' }}">
                    <span class="bank-child-amount__sign" aria-hidden="true">{{ $transaction->isDebit() ? '−' : '+' }}</span>
                    <input
                        type="text"
                        inputmode="decimal"
                        class="form-control form-control-sm font-mono bank-child-amount__input @error("splitRows.$sid.amount") is-invalid @enderror"
                        wire:model.blur="splitRows.{{ $sid }}.amount"
                        value="{{ $amountDisplay }}"
                        placeholder="0,00"
                        aria-label="Kwota podpozycji {{ $split->position + 1 }}"
                        @disabled(! $canUpdate)
                    >
                    <span class="bank-child-amount__ccy font-mono">{{ $transaction->currency }}</span>
                </div>
                <div class="bank-bank-co"></div>
                <div class="bank-bank-acct"></div>
                <div class="bank-bank-source"></div>
                <div class="bank-bank-type"></div>
                <div class="bank-bank-party"></div>
                <div class="bank-bank-title bank-child-title">
                    @if($canUpdate)
                        <input
                            type="text"
                            class="form-control form-control-sm bank-child-name @error("splitRows.$sid.name") is-invalid @enderror"
                            wire:model.blur="splitRows.{{ $sid }}.name"
                            value="{{ $splitRows[$sid]['name'] ?? ($split->name ?? '') }}"
                            placeholder="Podpozycja {{ $split->position + 1 }}"
                            maxlength="120"
                            aria-label="Nazwa podpozycji {{ $split->position + 1 }}"
                        >
                        <button
                            type="button"
                            class="bank-child-remove"
                            wire:click="removeChildSplit({{ $sid }})"
                            wire:confirm="Usunąć tę podpozycję?{{ $transaction->splits->count() <= 2 ? ' Zostanie scalona z powrotem do jednej pozycji.' : '' }}"
                            wire:loading.attr="disabled"
                            title="Usuń podpozycję"
                            aria-label="Usuń podpozycję {{ $split->position + 1 }}"
                        >
                            <i class="bi bi-x-lg"></i>
                        </button>
                    @else
                        <div class="bank-child-label">{{ $split->label() }}</div>
                    @endif
                </div>
            </div>
            @error("splitRows.$sid.amount")<span class="cr-inline-error">{{ $message }}</span>@enderror
            @error("splitRows.$sid.name")<span class="cr-inline-error">{{ $message }}</span>@enderror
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
                            wire:click="openCategoryPicker(@js($pickerKey))"
                            title="{{ $catTitle ?: 'Ustaw kategorię P&L' }}"
                        >
                            @if($split->category)
                                <span class="bank-cat-chip__group">{{ $groupLabel }}</span>
                                <span class="bank-cat-chip__leaf">{{ $leafLabel }}</span>
                            @else
                                + Ustaw kategorię
                            @endif
                        </button>
                        <button
                            type="button"
                            class="bank-concern-line"
                            wire:click="openConcernablePicker(@js($pickerKey))"
                            title="{{ $context ? 'Dotyczy: '.$context : 'Ustaw, czego dotyczy' }}"
                        >
                            Dotyczy: <span class="{{ $context ? '' : 'text-muted' }}">{{ $context ?: '…' }}</span>
                        </button>
                    @else
                        @if($split->category)
                            <span class="bank-cat-chip bank-cat-chip--readonly" title="{{ $catTitle }}">
                                <span class="bank-cat-chip__group">{{ $groupLabel }}</span>
                                <span class="bank-cat-chip__leaf">{{ $leafLabel }}</span>
                            </span>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                        @if($context)
                            <div class="bank-concern-line bank-concern-line--readonly" title="Dotyczy: {{ $context }}">Dotyczy: {{ $context }}</div>
                        @endif
                    @endif
                </div>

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
