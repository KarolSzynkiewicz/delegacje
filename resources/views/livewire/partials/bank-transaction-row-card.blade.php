@php
    $primaryFull = $transaction->displayPrimaryLabel();
    $primary = $transaction->displayListPrimary(56);
    $id = $transaction->id;
    $irrelevant = (bool) $transaction->financially_irrelevant;
    $groupKey = \App\Support\CostTaxonomy::groupOf($transaction->category) ?? 'other';
    $groupLabel = $categoryGroupOptions[$groupKey] ?? $groupKey;
    $subLabel = $transaction->category
        ? \App\Support\CostTaxonomy::shortLabel($transaction->category)
        : ($transaction->isDebit() ? 'Ustaw…' : '—');
    $context = $transaction->concernableLabel();
    $mpkLabel = $transaction->resolvedMpkLabel();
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
        @if($canUpdate)
            <div class="bank-select-cell bank-select-cell--card">
                @include('livewire.partials.bank-transaction-select', ['layout' => 'card'])
            </div>
        @endif
        @include('livewire.partials.bank-operation-date')
        <div class="min-w-0 flex-grow-1">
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
                    <div class="bank-op-type mt-1" data-tip="{{ $statementInfo }}">Z wyciągu: {{ \Illuminate\Support\Str::limit($statementInfo, 72) }}</div>
                @endif
                <a href="{{ route('bank-transactions.show', $transaction) }}" class="bank-op-type bank-row-link" data-bank-open="detail" data-detail-id="{{ $id }}" @click="closeFilters()">Szczegóły</a>
            @else
                <a
                    href="{{ route('bank-transactions.show', $transaction) }}"
                    class="bank-row-link bank-op-title fw-semibold"
                    data-tip="{{ $primaryFull }}"
                    data-bank-open="detail" data-detail-id="{{ $id }}"
                    @click="closeFilters()"
                >{{ $primary }}</a>
            @endif
            @include('livewire.partials.bank-ksef-jump')
            <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                @include('livewire.partials.bank-type-cell', ['transaction' => $transaction])
                @include('livewire.partials.bank-source-cell', ['transaction' => $transaction])
            </div>
            @include('livewire.partials.bank-party-cell', ['transaction' => $transaction, 'showEmpty' => false])
        </div>
        <div class="text-end flex-shrink-0">
            <div class="font-mono small fw-semibold {{ $transaction->isDebit() ? 'bank-amount--debit' : 'bank-amount--credit' }}">
                {{ $transaction->isDebit() ? '−' : '+' }}{{ number_format((float) $transaction->amount, 2, ',', ' ') }}
            </div>
            <div class="small text-muted font-mono">{{ $transaction->currency }}</div>
        </div>
    </div>

    <div class="bank-sys-band mb-2">
        <div class="bank-pnl-band__label bank-pnl-band__label--sys">Kontekst</div>
        @include('livewire.partials.bank-transaction-system', ['transaction' => $transaction, 'canUpdate' => $canUpdate])
    </div>

    <div class="bank-pnl-band mb-2">
        <div class="bank-pnl-band__label">Klasyfikacja · P&amp;L</div>
        @if($isSplit)
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button type="button" class="bank-parent-pnl" @click="toggleSplit({{ $id }})"
                        :aria-expanded="(!isSplitCollapsed({{ $id }})).toString()">
                    <i class="bi" :class="isSplitCollapsed({{ $id }}) ? 'bi-chevron-right' : 'bi-chevron-down'" aria-hidden="true"></i>
                    Podpozycje ({{ $transaction->splits->count() }})
                </button>
                @if($canUpdate)
                    <button type="button" class="cr-cat-trigger" data-bank-open="category" data-picker-for="all:{{ $id }}">
                        <span class="cr-cat-trigger__group">Wspólna</span>
                        <span class="cr-cat-trigger__sub">Kategoria dla wszystkich…</span>
                    </button>
                    @php [$bulkMpkType, $bulkMpkId] = \App\Support\CostMpk::resolve($transaction); @endphp
                    <button type="button" class="cr-cat-trigger" data-bank-open="mpk" data-picker-for="all:{{ $id }}" data-mpk-type="{{ $bulkMpkType }}" data-mpk-id="{{ $bulkMpkId }}">
                        <span class="cr-cat-trigger__group">MPK</span>
                        <span class="cr-cat-trigger__sub">Dla wszystkich…</span>
                    </button>
                @endif
                <button
                    type="button"
                    class="cr-toggle {{ $irrelevant ? '' : 'cr-toggle--on' }}"
                    wire:click="toggleIrrelevant({{ $id }})"
                    role="switch"
                    aria-checked="{{ $irrelevant ? 'false' : 'true' }}"
                    data-tip="Istotność finansowa"
                    @disabled(! $canUpdate)
                ></button>
            </div>
        @else
            <div class="bank-card-pnl">
                @if($canUpdate)
                    <button type="button" class="cr-cat-trigger" data-edi-category data-bank-open="category" data-picker-for="{{ $id }}" data-selected-category="{{ $transaction->category }}">
                        <span class="cr-cat-trigger__group">{{ $transaction->category ? $groupLabel : 'Kategoria' }}</span>
                        <span class="cr-cat-trigger__sub">{{ $subLabel }}</span>
                    </button>
                    @include('livewire.partials.bank-concern-tags', [
                        'owner' => $transaction,
                        'pickerKey' => (string) $id,
                        'canUpdate' => $canUpdate,
                    ])
                @else
                    <div class="small text-muted">
                        {{ $transaction->category ? $transaction->category_label : 'Bez kategorii' }}
                    </div>
                    @include('livewire.partials.bank-concern-tags', [
                        'owner' => $transaction,
                        'pickerKey' => (string) $id,
                        'canUpdate' => false,
                    ])
                @endif
                @include('livewire.partials.bank-mpk-cell', [
                    'pickerKey' => (string) $id,
                    'mpkOwner' => $transaction,
                    'label' => $mpkLabel,
                    'canUpdate' => $canUpdate,
                ])
                @include('livewire.partials.bank-period-card', [
                    'model' => "rows.{$id}.period",
                    'value' => $rows[$id]['period'] ?? $transaction->periodKey(),
                    'canUpdate' => $canUpdate,
                ])
                <button
                    type="button"
                    class="cr-toggle {{ $irrelevant ? '' : 'cr-toggle--on' }}"
                    wire:click="toggleIrrelevant({{ $id }})"
                    role="switch"
                    aria-checked="{{ $irrelevant ? 'false' : 'true' }}"
                    data-tip="Istotność finansowa"
                    @disabled(! $canUpdate)
                ></button>
                @if($canUpdate && $transaction->isDebit() && (float) $transaction->amount >= 0.02)
                    <div class="bank-split-cta">
                        @include('livewire.partials.bank-split-parts', [
                            'transaction' => $transaction,
                            'canUpdate' => $canUpdate,
                            'isSplit' => false,
                            'splitCount' => 0,
                            'id' => $id,
                        ])
                    </div>
                @endif
            </div>
        @endif
    </div>

    <div class="mb-2">
        <div class="bank-pnl-band__label bank-pnl-band__label--docs">Faktury</div>
        @include('livewire.partials.bank-doc-icons', ['transaction' => $transaction, 'canUpdate' => $canUpdate])
    </div>
    @if($isSplit)
        <div
            class="bank-card-children"
            x-show="!isSplitCollapsed({{ $id }})"
            x-collapse.duration.220ms
            x-cloak
            :class="{ 'is-split-revealing': isSplitRevealing({{ $id }}) }"
        >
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
                    $splitMpk = $split->resolvedMpkLabel();
                @endphp
                <div class="bank-card-child" wire:key="bank-tx-card-split-{{ $sid }}">
                    @include('livewire.partials.bank-split-fields')
                    <div class="bank-card-pnl mb-2">
                        @if($canUpdate)
                            <button type="button" class="cr-cat-trigger" data-edi-category data-bank-open="category" data-picker-for="{{ $pickerKey }}">
                                <span class="cr-cat-trigger__group">{{ $split->category ? $splitGroupLabel : 'Kategoria' }}</span>
                                <span class="cr-cat-trigger__sub">{{ $splitSub }}</span>
                            </button>
                            @include('livewire.partials.bank-concern-tags', [
                                'owner' => $split,
                                'pickerKey' => $pickerKey,
                                'canUpdate' => $canUpdate,
                            ])
                        @else
                            <div class="small text-muted">
                                {{ $split->category ? $split->category_label : 'Bez kategorii' }}
                            </div>
                            @include('livewire.partials.bank-concern-tags', [
                                'owner' => $split,
                                'pickerKey' => $pickerKey,
                                'canUpdate' => false,
                            ])
                        @endif
                        @include('livewire.partials.bank-mpk-cell', [
                            'pickerKey' => $pickerKey,
                            'mpkOwner' => $split,
                            'label' => $splitMpk,
                            'canUpdate' => $canUpdate,
                        ])
                        @include('livewire.partials.bank-period-card', [
                            'model' => "splitRows.{$sid}.period",
                            'value' => $splitRows[$sid]['period'] ?? $split->periodKey(),
                            'canUpdate' => $canUpdate,
                        ])
                    </div>
                    <div class="mb-2">
                        <div class="bank-pnl-band__label bank-pnl-band__label--sys">Kontekst</div>
                        @include('livewire.partials.bank-transaction-system', [
                            'transaction' => $transaction,
                            'split' => $split,
                            'canUpdate' => $canUpdate,
                        ])
                    </div>
                    <div>
                        <div class="bank-pnl-band__label bank-pnl-band__label--docs">Faktury</div>
                        @include('livewire.partials.bank-doc-icons', [
                            'transaction' => $transaction,
                            'split' => $split,
                            'canUpdate' => $canUpdate,
                        ])
                    </div>
                </div>
            @endforeach
            @include('livewire.partials.bank-split-foot')
        </div>
    @endif

    <div class="small text-muted mt-2" data-tip="{{ $account?->iban }}">
        {{ $companyLabel }}@if($accountLabel) · {{ $accountLabel }}@endif
    </div>
</div>
