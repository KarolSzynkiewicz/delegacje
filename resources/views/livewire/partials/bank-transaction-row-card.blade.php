@php
    $primaryFull = $transaction->displayPrimaryLabel();
    $primary = $transaction->displayListPrimary(56);
    $name = $transaction->displayCounterpartyName();
    $subtitle = ($name && $name !== $primaryFull && $name !== $primary) ? $name : null;
    $id = $transaction->id;
    $irrelevant = (bool) $transaction->financially_irrelevant;
    $groupKey = \App\Support\CostTaxonomy::groupOf($transaction->category) ?? 'other';
    $groupLabel = $categoryGroupOptions[$groupKey] ?? $groupKey;
    $subLabel = $transaction->category
        ? \App\Support\CostTaxonomy::shortLabel($transaction->category)
        : ($transaction->isDebit() ? 'Ustaw…' : '—');
    $context = $transaction->concernableLabel();
    $account = $transaction->bankAccount;
    $companyLabel = $transaction->company?->name ?: '—';
    $accountLabel = $account?->shortLabel();
    $isSplit = $transaction->splits->count() >= 2;
@endphp
<div
    class="data-table-card cr-card {{ $irrelevant ? 'cr-card--irrelevant' : '' }}"
    wire:key="bank-tx-card-{{ $id }}"
>
    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
        <div class="min-w-0">
            @if($canUpdate)
                @php $statementInfo = $transaction->statementInformation(); @endphp
                <input
                    type="text"
                    class="form-control form-control-sm cr-inline bank-title-input @error("rows.$id.title") is-invalid @enderror"
                    wire:model.blur="rows.{{ $id }}.title"
                    value="{{ $rows[$id]['title'] ?? ($transaction->customTitle() ?? ($statementInfo !== '—' ? $statementInfo : '')) }}"
                    maxlength="255"
                    aria-label="Tytuł operacji"
                    placeholder="Tytuł z wyciągu"
                >
                @if($transaction->customTitle() && $statementInfo !== '—' && $transaction->customTitle() !== $statementInfo)
                    <div class="bank-op-type mt-1" title="{{ $statementInfo }}">Z wyciągu: {{ \Illuminate\Support\Str::limit($statementInfo, 72) }}</div>
                @endif
            @else
                <a
                    href="{{ route('bank-transactions.show', $transaction) }}"
                    class="bank-row-link bank-op-title fw-semibold"
                    title="{{ $primaryFull }}"
                >{{ $primary }}</a>
            @endif
            @if($subtitle)
                <div class="bank-op-type mt-1" title="Odbiorca / nadawca">{{ $subtitle }}</div>
            @endif
            <div class="font-mono small text-muted mt-1" title="Kiedy operacja przeszła na koncie (data z wyciągu)">
                {{ $transaction->value_date->format('Y-m-d') }}
            </div>
            @if($isSplit)
                <div class="bank-op-type mt-1">{{ $transaction->splits->count() }} podpozycje</div>
            @endif
        </div>
        <div class="d-flex flex-column align-items-end gap-1">
            <div class="font-mono fw-semibold {{ $transaction->isDebit() ? 'bank-amount--debit' : 'bank-amount--credit' }}">
                <span class="bank-amount-with-badge">
                    {{ $transaction->isDebit() ? '−' : '+' }}{{ number_format((float) $transaction->amount, 2, ',', ' ') }}
                    @if($isSplit)
                        <span class="bank-split-count">+{{ $transaction->splits->count() }}</span>
                    @endif
                </span>
            </div>
            <div class="small text-muted font-mono">{{ $transaction->currency }}</div>
            @if($companyLabel !== '—' || $accountLabel)
                <div class="small text-muted text-end mt-1" title="{{ $account?->iban }}">
                    <div>{{ $companyLabel }}</div>
                    @if($account?->ibanLast4())
                        <div>z rachunku</div>
                        <div class="font-mono">…{{ $account->ibanLast4() }}</div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <div class="bank-pnl-band mb-2">
        <div class="bank-pnl-band__label">P&amp;L / dashboard</div>
        @if($isSplit)
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="bank-parent-pnl__hint">Na podpozycjach</span>
                <button
                    type="button"
                    class="cr-toggle {{ $irrelevant ? '' : 'cr-toggle--on' }}"
                    wire:click="toggleIrrelevant({{ $id }})"
                    role="switch"
                    aria-checked="{{ $irrelevant ? 'false' : 'true' }}"
                    title="Istotność finansowa"
                    @disabled(! $canUpdate)
                ></button>
            </div>
        @else
            <div class="d-flex flex-wrap align-items-center gap-2">
                @if($canUpdate)
                    <button type="button" class="cr-cat-trigger" wire:click="openCategoryPicker(@js((string) $id))">
                        <span class="cr-cat-trigger__group">{{ $transaction->category ? $groupLabel : 'Kategoria' }}</span>
                        <span class="cr-cat-trigger__sub">{{ $subLabel }}</span>
                    </button>
                    <button type="button" class="cr-cat-trigger" wire:click="openConcernablePicker(@js((string) $id))">
                        @if($context)
                            <span class="cr-cat-trigger__group">{{ $concernableTypeOptions[$transaction->concernable_type] ?? 'Dotyczy' }}</span>
                            <span class="cr-cat-trigger__sub">{{ $context }}</span>
                        @else
                            <span class="cr-cat-trigger__sub text-muted">Dotyczy…</span>
                        @endif
                    </button>
                @else
                    <div class="small text-muted">
                        {{ $transaction->category ? $transaction->category_label : 'Bez kategorii' }}
                        @if($context) · {{ $context }}@endif
                    </div>
                @endif
                <select
                    class="form-select form-select-sm cr-inline"
                    style="max-width: 9.5rem"
                    wire:model.live="rows.{{ $id }}.period"
                    aria-label="Miesiąc rozliczeniowy"
                    title="Miesiąc rozliczeniowy P&L (dashboard)"
                    @disabled(! $canUpdate)
                >
                    @foreach($periodOptions as $value => $label)
                        <option value="{{ $value }}" @selected(($rows[$id]['period'] ?? $transaction->periodKey()) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button
                    type="button"
                    class="cr-toggle {{ $irrelevant ? '' : 'cr-toggle--on' }}"
                    wire:click="toggleIrrelevant({{ $id }})"
                    role="switch"
                    aria-checked="{{ $irrelevant ? 'false' : 'true' }}"
                    title="Istotność finansowa"
                    @disabled(! $canUpdate)
                ></button>
                @if($canUpdate && $transaction->isDebit())
                    <button type="button" class="btn btn-sm btn-link bank-split-cta p-0" wire:click="splitTransaction({{ $id }})">
                        Podziel…
                    </button>
                @endif
            </div>
        @endif
    </div>

    @if(! $isSplit)
        <div class="d-flex flex-wrap gap-3 mb-2">
            <div>
                <div class="bank-pnl-band__label" style="color: var(--text-muted)">KSeF</div>
                @include('livewire.partials.bank-transaction-ksef', ['transaction' => $transaction, 'canUpdate' => $canUpdate])
            </div>
            <div>
                <div class="bank-pnl-band__label" style="color: var(--text-muted)">Plik FV</div>
                @include('livewire.partials.bank-transaction-invoice', ['transaction' => $transaction, 'canUpdate' => $canUpdate])
            </div>
            <div class="flex-grow-1" style="min-width: 10rem">
                <div class="bank-pnl-band__label" style="color: var(--text-muted)">Uzasadnienie</div>
                <input
                    type="text"
                    class="form-control form-control-sm cr-inline w-100 @error("rows.$id.notes") is-invalid @enderror"
                    wire:model.blur="rows.{{ $id }}.notes"
                    value="{{ $rows[$id]['notes'] ?? ($transaction->notes ?? '') }}"
                    placeholder="Uzasadnienie…"
                    maxlength="2000"
                    aria-label="Uzasadnienie"
                    @disabled(! $canUpdate)
                >
                @error("rows.$id.notes")<span class="cr-inline-error">{{ $message }}</span>@enderror
            </div>
        </div>

        <div class="bank-sys-band mb-2">
            <div class="bank-pnl-band__label" style="color: #93c5fd">System</div>
            @include('livewire.partials.bank-transaction-system', ['transaction' => $transaction, 'canUpdate' => $canUpdate])
        </div>
    @else
        <div class="bank-card-children">
            @foreach($transaction->splits as $split)
                @php
                    $sid = $split->id;
                    $pickerKey = 's:'.$sid;
                    $splitGroupKey = \App\Support\CostTaxonomy::groupOf($split->category) ?? 'other';
                    $splitGroupLabel = $categoryGroupOptions[$splitGroupKey] ?? $splitGroupKey;
                    $splitSub = $split->category
                        ? \App\Support\CostTaxonomy::shortLabel($split->category)
                        : '+ Ustaw kategorię';
                    $splitContext = $split->concernableLabel();
                @endphp
                <div class="bank-card-child" wire:key="bank-tx-card-split-{{ $sid }}">
                    <div class="bank-card-child__head">
                        @if($canUpdate)
                            <input
                                type="text"
                                class="form-control form-control-sm bank-child-name flex-grow-1"
                                style="max-width: 14rem"
                                wire:model.blur="splitRows.{{ $sid }}.name"
                                value="{{ $splitRows[$sid]['name'] ?? ($split->name ?? '') }}"
                                placeholder="Podpozycja {{ $split->position + 1 }}"
                                maxlength="120"
                                aria-label="Nazwa podpozycji"
                            >
                        @else
                            <span class="bank-child-label">{{ $split->label() }}</span>
                        @endif
                        <div class="d-flex align-items-center gap-2">
                            <div class="font-mono small fw-semibold {{ $transaction->isDebit() ? 'bank-amount--debit' : 'bank-amount--credit' }}">
                                {{ $transaction->isDebit() ? '−' : '+' }}{{ number_format((float) $split->amount, 2, ',', ' ') }}
                                {{ $transaction->currency }}
                            </div>
                            @if($canUpdate)
                                <button
                                    type="button"
                                    class="bank-child-remove"
                                    wire:click="removeChildSplit({{ $sid }})"
                                    wire:confirm="Usunąć tę podpozycję?{{ $transaction->splits->count() <= 2 ? ' Zostanie scalona z powrotem do jednej pozycji.' : '' }}"
                                    title="Usuń podpozycję"
                                    aria-label="Usuń podpozycję"
                                >
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            @endif
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        @if($canUpdate)
                            <button type="button" class="cr-cat-trigger" wire:click="openCategoryPicker(@js($pickerKey))">
                                <span class="cr-cat-trigger__group">{{ $split->category ? $splitGroupLabel : 'Kategoria' }}</span>
                                <span class="cr-cat-trigger__sub">{{ $splitSub }}</span>
                            </button>
                            <button type="button" class="cr-cat-trigger" wire:click="openConcernablePicker(@js($pickerKey))">
                                @if($splitContext)
                                    <span class="cr-cat-trigger__group">{{ $concernableTypeOptions[$split->concernable_type] ?? 'Dotyczy' }}</span>
                                    <span class="cr-cat-trigger__sub">{{ $splitContext }}</span>
                                @else
                                    <span class="cr-cat-trigger__sub text-muted">Dotyczy…</span>
                                @endif
                            </button>
                        @else
                            <div class="small text-muted">
                                {{ $split->category ? $split->category_label : 'Bez kategorii' }}
                                @if($splitContext) · {{ $splitContext }}@endif
                            </div>
                        @endif
                        <select
                            class="form-select form-select-sm cr-inline"
                            style="max-width: 9.5rem"
                            wire:model.live="splitRows.{{ $sid }}.period"
                            aria-label="Miesiąc rozliczeniowy podpozycji"
                            @disabled(! $canUpdate)
                        >
                            @foreach($periodOptions as $value => $label)
                                <option value="{{ $value }}" @selected(($splitRows[$sid]['period'] ?? $split->periodKey()) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="d-flex flex-wrap gap-3">
                        <div>
                            <div class="bank-pnl-band__label" style="color: var(--text-muted)">KSeF</div>
                            @include('livewire.partials.bank-transaction-ksef', [
                                'transaction' => $transaction,
                                'split' => $split,
                                'canUpdate' => $canUpdate,
                            ])
                        </div>
                        <div>
                            <div class="bank-pnl-band__label" style="color: var(--text-muted)">Plik FV</div>
                            @include('livewire.partials.bank-transaction-invoice', [
                                'transaction' => $transaction,
                                'split' => $split,
                                'canUpdate' => $canUpdate,
                            ])
                        </div>
                        <div>
                            <div class="bank-pnl-band__label" style="color: #93c5fd">System</div>
                            @include('livewire.partials.bank-transaction-system', [
                                'transaction' => $transaction,
                                'split' => $split,
                                'canUpdate' => $canUpdate,
                            ])
                        </div>
                    </div>
                </div>
            @endforeach
            @php
                $splitSum = (float) $transaction->splits->sum(fn ($s) => (float) $s->amount);
                $splitRemaining = round((float) $transaction->amount - $splitSum, 2);
                $splitOk = abs($splitRemaining) < 0.005;
            @endphp
            <div class="bank-split-foot px-1">
                <span class="bank-split-foot__remain {{ $splitOk ? 'is-ok' : 'is-warn' }}">
                    Rozdzielono
                    <strong class="font-mono">{{ number_format($splitSum, 2, ',', ' ') }}</strong>
                    /
                    <strong class="font-mono">{{ number_format((float) $transaction->amount, 2, ',', ' ') }} {{ $transaction->currency }}</strong>
                    · pozostało
                    <strong class="font-mono">{{ number_format($splitRemaining, 2, ',', ' ') }}</strong>
                    @if($splitOk)<span class="bank-split-foot__check" aria-hidden="true">✓</span>@endif
                </span>
                @if($canUpdate)
                    <button type="button" class="btn btn-sm btn-link bank-split-foot__add p-0" wire:click="addChildSplit({{ $id }})">
                        + Dodaj podpozycję
                    </button>
                @endif
            </div>
        </div>
    @endif

    <div class="small text-muted mt-2" title="{{ $account?->iban }}">
        {{ $companyLabel }}@if($accountLabel) · {{ $accountLabel }}@endif
    </div>
</div>
