@php
    $primaryFull = $transaction->displayPrimaryLabel();
    $primary = $transaction->displayListPrimary(56);
    $id = $transaction->id;
    $irrelevant = (bool) $transaction->financially_irrelevant;
    $groupKey = \App\Support\CostTaxonomy::groupOf($transaction->category) ?? 'other';
    $groupLabel = $categoryGroupOptions[$groupKey] ?? $groupKey;
    $leafLabel = $transaction->category
        ? \App\Support\CostTaxonomy::shortLabel($transaction->category)
        : null;
    $catTitle = $transaction->category
        ? trim($groupLabel.($leafLabel ? ' · '.$leafLabel : ''))
        : null;
    $context = $transaction->concernableLabel();
    $account = $transaction->bankAccount;
    $companyLabel = $transaction->company?->name ?: null;
    $rawAccount = preg_replace('/\s+/', '', (string) ($account?->iban ?: $account?->account_identification ?: ''));
    $accountFull = $rawAccount !== '' ? trim(chunk_split($rawAccount, 4, ' ')) : null;
    $accountPretty = $rawAccount === ''
        ? null
        : (strlen($rawAccount) > 12
            ? substr($rawAccount, 0, 4).' '.substr($rawAccount, 4, 4).' … '.substr($rawAccount, -4)
            : $accountFull);
    $isSplit = $transaction->splits->count() >= 2;
    $splitCount = $transaction->splits->count();
    $splitSum = $isSplit ? (float) $transaction->splits->sum(fn ($s) => (float) $s->amount) : 0.0;
    $splitRemaining = $isSplit ? round((float) $transaction->amount - $splitSum, 2) : 0.0;
    $splitOk = abs($splitRemaining) < 0.005;
@endphp
<tr
    wire:key="bank-tx-{{ $id }}"
    @class([
        'bank-ops-row',
        'bank-ops-row--parent' => $isSplit,
        'bank-ops-row--split-group' => $isSplit,
        'bank-ops-row--irrelevant' => $irrelevant,
        'cr-row',
    ])
    :class="{ 'cr-row--saved': savedId === {{ $id }} }"
>
    {{-- BANK — tylko odczyt --}}
    <td class="bank-zone bank-zone--bank" data-zone="Bank">
        <div class="bank-zone__fade" aria-hidden="true"></div>
        <div class="bank-zone__body">
            <div class="bank-bank-grid">
                <div class="bank-bank-date">
                    <div class="font-mono bank-bank-date__val" title="Data operacji z wyciągu">
                        {{ $transaction->value_date->format('Y-m-d') }}
                    </div>
                </div>
                <div class="bank-bank-amount">
                    <span class="font-mono fw-semibold bank-bank-amount__val {{ $transaction->isDebit() ? 'bank-amount--debit' : 'bank-amount--credit' }}">
                        {{ $transaction->isDebit() ? '−' : '+' }}{{ number_format((float) $transaction->amount, 2, ',', ' ') }}
                    </span>
                    <span class="font-mono bank-bank-amount__ccy">{{ $transaction->currency }}</span>
                    <span class="bank-bank-amount__action">
                        @if($isSplit)
                            <button
                                type="button"
                                class="bank-split-badge"
                                @click="toggleSplit({{ $id }})"
                                :aria-expanded="(!isSplitCollapsed({{ $id }})).toString()"
                                title="{{ $splitCount }} podpozycje — kliknij, aby zwinąć/rozwinąć"
                            >
                                ÷ {{ $splitCount }}
                                <span class="bank-split-badge__caret" x-text="isSplitCollapsed({{ $id }}) ? '▾' : '▴'" aria-hidden="true"></span>
                            </button>
                        @elseif($canUpdate && $transaction->isDebit())
                            <button
                                type="button"
                                class="bank-split-fork"
                                wire:click="splitTransaction({{ $id }})"
                                title="Podziel operację"
                                aria-label="Podziel operację"
                            >@include('livewire.partials.bank-split-fork-icon')</button>
                        @endif
                    </span>
                </div>
                <div class="bank-bank-co" title="{{ $companyLabel }}">
                    {{ $companyLabel ?: '—' }}
                </div>
                <div class="bank-bank-acct font-mono" title="{{ $accountFull }}">
                    {{ $accountPretty ?: '—' }}
                </div>
                @include('livewire.partials.bank-source-cell', ['transaction' => $transaction])
                @include('livewire.partials.bank-type-cell', ['transaction' => $transaction])
                @include('livewire.partials.bank-party-cell', ['transaction' => $transaction])
                <div class="bank-bank-title">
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
                        @error("rows.$id.title")<span class="cr-inline-error">{{ $message }}</span>@enderror
                        @if($transaction->customTitle() && $statementInfo !== '—' && $transaction->customTitle() !== $statementInfo)
                            <div class="bank-op-type" title="{{ $statementInfo }}">Z wyciągu: {{ \Illuminate\Support\Str::limit($statementInfo, 72) }}</div>
                        @endif
                        <a href="{{ route('bank-transactions.show', $transaction) }}" class="bank-op-type bank-row-link" wire:click.prevent="openDetail({{ $id }})" @click="closeFilters()">Szczegóły</a>
                    @else
                        <a
                            href="{{ route('bank-transactions.show', $transaction) }}"
                            class="bank-row-link bank-op-title fw-medium"
                            title="{{ $primaryFull }}"
                            wire:click.prevent="openDetail({{ $id }})"
                            @click="closeFilters()"
                        >{{ $primary }}</a>
                    @endif
                </div>
            </div>
        </div>
    </td>

    {{-- KONTEKST — też na rodzicu po podziale P&L --}}
    <td class="bank-zone bank-zone--sys" data-zone="Kontekst">
        <div class="bank-zone__fade" aria-hidden="true"></div>
        <div class="bank-zone__body">
            @include('livewire.partials.bank-transaction-system', [
                'transaction' => $transaction,
                'canUpdate' => $canUpdate,
            ])
        </div>
    </td>

    {{-- KLASYFIKACJA — tu edytujesz --}}
    <td class="bank-zone bank-zone--pnl" data-zone="Klasyfikacja">
        <div class="bank-zone__fade" aria-hidden="true"></div>
        <div class="bank-zone__body">
            <div class="bank-pnl-stack">
                <div class="bank-pnl-cat">
                    @if($isSplit)
                        <span class="bank-parent-pnl__hint">Na podpozycjach</span>
                    @else
                        @if($canUpdate)
                            <button
                                type="button"
                                @class(['bank-cat-chip', 'bank-cat-chip--empty' => ! $transaction->category])
                                wire:click="openCategoryPicker(@js((string) $id))"
                                title="{{ $catTitle ?: 'Ustaw kategorię P&L' }}"
                            >
                                @if($transaction->category)
                                    <span class="bank-cat-chip__group">{{ $groupLabel }}</span>
                                    <span class="bank-cat-chip__leaf">{{ $leafLabel }}</span>
                                @else
                                    + Ustaw kategorię
                                @endif
                            </button>
                        @elseif($transaction->category)
                            <span class="bank-cat-chip bank-cat-chip--readonly" title="{{ $catTitle }}">
                                <span class="bank-cat-chip__group">{{ $groupLabel }}</span>
                                <span class="bank-cat-chip__leaf">{{ $leafLabel }}</span>
                            </span>
                        @else
                            <span class="text-muted small">—</span>
                        @endif

                        @if($canUpdate)
                            <button
                                type="button"
                                class="bank-concern-line"
                                wire:click="openConcernablePicker(@js((string) $id))"
                                title="{{ $context ? 'Dotyczy: '.$context : 'Ustaw, czego dotyczy' }}"
                            >
                                Dotyczy: <span class="{{ $context ? '' : 'text-muted' }}">{{ $context ?: '…' }}</span>
                            </button>
                        @elseif($context)
                            <div class="bank-concern-line bank-concern-line--readonly" title="Dotyczy: {{ $context }}">Dotyczy: {{ $context }}</div>
                        @endif
                    @endif
                </div>

                <div class="bank-pnl-period">
                    @unless($isSplit)
                        @include('livewire.partials.bank-period-card', [
                            'model' => "rows.{$id}.period",
                            'value' => $rows[$id]['period'] ?? $transaction->periodKey(),
                            'canUpdate' => $canUpdate,
                        ])
                        @error("rows.$id.period")<span class="cr-inline-error">{{ $message }}</span>@enderror
                    @endunless
                </div>
                <div class="bank-pnl-flag">
                    <button
                        type="button"
                        class="bank-istotny"
                        wire:click="toggleIrrelevant({{ $id }})"
                        wire:loading.attr="disabled"
                        wire:target="toggleIrrelevant({{ $id }})"
                        role="switch"
                        aria-checked="{{ $irrelevant ? 'false' : 'true' }}"
                        aria-label="Istotny finansowo"
                        title="{{ $irrelevant ? 'Nieistotne — kliknij, aby wliczać' : 'Istotny — kliknij, aby oznaczyć jako nieistotne' }}"
                        @disabled(! $canUpdate)
                    >
                        <span class="cr-toggle {{ $irrelevant ? '' : 'cr-toggle--on' }}"></span>
                    </button>
                </div>
            </div>
        </div>
    </td>

    {{-- FAKTURY — linki mogą być na rodzicu nawet po podziale P&L --}}
    <td class="bank-zone bank-zone--docs" data-zone="Faktury">
        <div class="bank-zone__fade" aria-hidden="true"></div>
        <div class="bank-zone__body">
            @include('livewire.partials.bank-doc-icons', [
                'transaction' => $transaction,
                'canUpdate' => $canUpdate,
                'showNote' => ! $isSplit,
            ])
        </div>
    </td>
</tr>
@if($isSplit)
    @foreach($transaction->splits as $split)
        @include('livewire.partials.bank-transaction-split-row', [
            'transaction' => $transaction,
            'split' => $split,
            'canUpdate' => $canUpdate,
            'categoryGroupOptions' => $categoryGroupOptions,
            'concernableTypeOptions' => $concernableTypeOptions,
            'isLastChild' => $loop->last,
        ])
    @endforeach
    <tr
        class="bank-ops-row bank-ops-row--split-foot"
        wire:key="bank-tx-{{ $id }}-split-foot"
        x-show="!isSplitCollapsed({{ $id }})"
        x-cloak
    >
        <td class="bank-zone bank-zone--bank bank-zone--foot" colspan="1">
            <div class="bank-zone__body">
                <div class="bank-split-foot">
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
                        <button
                            type="button"
                            class="btn btn-sm btn-link bank-split-foot__add p-0"
                            wire:click="addChildSplit({{ $id }})"
                        >+ Dodaj podpozycję</button>
                    @endif
                </div>
            </div>
        </td>
        <td class="bank-zone bank-zone--sys bank-zone--foot"></td>
        <td class="bank-zone bank-zone--pnl bank-zone--foot"></td>
        <td class="bank-zone bank-zone--docs bank-zone--foot"></td>
    </tr>
@endif
