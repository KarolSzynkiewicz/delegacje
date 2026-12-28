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
    $catSource = $transaction->categorySourceLabel();
    $catTitle = $transaction->category
        ? trim($groupLabel.($leafLabel ? ' · '.$leafLabel : '').($catSource ? ' · '.$catSource : ''))
        : null;
    $context = $transaction->concernableLabel();
    $mpkLabel = $transaction->resolvedMpkLabel();
    $account = $transaction->bankAccount;
    $companyLabel = $transaction->company?->name ?: null;
    $rawAccount = ltrim(preg_replace('/\s+/', '', (string) ($account?->iban ?: $account?->account_identification ?: '')) ?? '', '/');
    $accountFull = $rawAccount !== '' ? trim(chunk_split($rawAccount, 4, ' ')) : null;
    $accountPretty = $rawAccount === ''
        ? null
        : (strlen($rawAccount) > 12
            ? substr($rawAccount, 0, 4).' '.substr($rawAccount, 4, 4).' … '.substr($rawAccount, -4)
            : $accountFull);
    $isSplit = $transaction->splits->count() >= 2;
    $splitCount = $transaction->splits->count();
    $sharedSplitCategory = null;
    $sharedSplitGroupLabel = null;
    $sharedSplitLeafLabel = null;
    $sharedSplitSource = null;
    $sharedSplitMpk = null;
    $splitMpkHint = null;
    if ($isSplit) {
        $sharedCats = $transaction->splits->pluck('category')->unique()->values();
        if ($sharedCats->count() === 1 && filled($sharedCats->first())) {
            $sharedSplitCategory = (string) $sharedCats->first();
            $sharedSplitGroupKey = \App\Support\CostTaxonomy::groupOf($sharedSplitCategory) ?? 'other';
            $sharedSplitGroupLabel = $categoryGroupOptions[$sharedSplitGroupKey] ?? $sharedSplitGroupKey;
            $sharedSplitLeafLabel = \App\Support\CostTaxonomy::shortLabel($sharedSplitCategory);
            $sharedSplitSources = $transaction->splits->map(fn ($s) => $s->categorySourceLabel())->filter()->unique()->values();
            $sharedSplitSource = $sharedSplitSources->count() === 1 ? $sharedSplitSources->first() : 'Kategoria ustawiona na podpozycjach';
        }
        $sharedMpks = $transaction->splits->map(fn ($split) => $split->resolvedMpkLabel())->unique()->values();
        if ($sharedMpks->count() === 1 && filled($sharedMpks->first())) {
            $sharedSplitMpk = (string) $sharedMpks->first();
        } elseif ($sharedMpks->filter()->isNotEmpty()) {
            $splitMpkHint = 'Na podpozycjach';
        }
    }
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
    @if($canUpdate)
        <td class="bank-select-cell">
            @include('livewire.partials.bank-transaction-select', ['layout' => 'row'])
        </td>
    @endif
    {{-- BANK — tylko odczyt --}}
    <td class="bank-zone bank-zone--bank" data-zone="Bank">
        <div class="bank-zone__fade" aria-hidden="true"></div>
        <div class="bank-zone__body">
            <div class="bank-bank-grid">
                @include('livewire.partials.bank-operation-date')
                <div class="bank-bank-amount">
                    <span class="font-mono fw-semibold bank-bank-amount__val {{ $transaction->isDebit() ? 'bank-amount--debit' : 'bank-amount--credit' }}">
                        {{ $transaction->isDebit() ? '−' : '+' }}{{ number_format((float) $transaction->amount, 2, ',', ' ') }}
                    </span>
                    <span class="font-mono bank-bank-amount__ccy">{{ $transaction->currency }}</span>
                </div>
                <div class="bank-bank-parts">
                    @include('livewire.partials.bank-split-parts')
                </div>
                <div class="bank-account-info" @if($companyLabel || $accountFull) data-tip="{{ collect([$companyLabel, $accountFull])->filter()->implode("\n") }}" @endif>
                    <div class="bank-bank-co">{{ $companyLabel ?: '—' }}</div>
                    <div class="bank-bank-acct font-mono">{{ $accountPretty ?: '—' }}</div>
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
                            data-tip="{{ $rows[$id]['title'] ?? $primaryFull }}"
                            placeholder="Tytuł z wyciągu"
                        >
                        @error("rows.$id.title")<span class="cr-inline-error">{{ $message }}</span>@enderror
                        @if($transaction->customTitle() && $statementInfo !== '—' && $transaction->customTitle() !== $statementInfo)
                            <div class="bank-op-type" data-tip="{{ $statementInfo }}">Z wyciągu: {{ \Illuminate\Support\Str::limit($statementInfo, 72) }}</div>
                        @endif
                        <a href="{{ route('bank-transactions.show', $transaction) }}" class="bank-op-type bank-row-link" data-bank-open="detail" data-detail-id="{{ $id }}" @click="closeFilters()">Szczegóły</a>
                    @else
                        <a
                            href="{{ route('bank-transactions.show', $transaction) }}"
                            class="bank-row-link bank-op-title fw-medium"
                            data-tip="{{ $primaryFull }}"
                            data-bank-open="detail" data-detail-id="{{ $id }}"
                            @click="closeFilters()"
                        >{{ $primary }}</a>
                    @endif
                    @include('livewire.partials.bank-ksef-jump')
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
                        <button type="button" class="bank-parent-pnl" @click="toggleSplit({{ $id }})"
                                :aria-expanded="(!isSplitCollapsed({{ $id }})).toString()">
                            @include('livewire.partials.bank-split-fork-icon')
                            Na podpozycjach
                        </button>
                        @if($canUpdate)
                            <button
                                type="button"
                                @class(['bank-cat-chip', 'bank-cat-chip--empty' => ! $sharedSplitCategory, 'bank-cat-chip--shared' => true])
                                data-bank-open="category" data-picker-for="all:{{ $id }}" data-selected-category="{{ $sharedSplitCategory }}"
                                data-tip="{{ $sharedSplitCategory ? ($sharedSplitGroupLabel.' · '.$sharedSplitLeafLabel.($sharedSplitSource ? ' · '.$sharedSplitSource : '')) : 'Ustaw wspólną kategorię na wszystkich podpozycjach' }}"
                            >
                                @if($sharedSplitCategory)
                                    <span class="bank-cat-chip__group">{{ $sharedSplitGroupLabel }}</span>
                                    <span class="bank-cat-chip__leaf">{{ $sharedSplitLeafLabel }}</span>
                                @else
                                    Wspólna kategoria…
                                @endif
                            </button>
                        @elseif($sharedSplitCategory)
                            <span class="bank-cat-chip bank-cat-chip--readonly" data-tip="{{ $sharedSplitGroupLabel }} · {{ $sharedSplitLeafLabel }}{{ $sharedSplitSource ? ' · '.$sharedSplitSource : '' }}">
                                <span class="bank-cat-chip__group">{{ $sharedSplitGroupLabel }}</span>
                                <span class="bank-cat-chip__leaf">{{ $sharedSplitLeafLabel }}</span>
                            </span>
                        @endif
                    @else
                        @if($canUpdate)
                            <button
                                type="button"
                                @class(['bank-cat-chip', 'bank-cat-chip--empty' => ! $transaction->category])
                                data-edi-category
                                data-bank-open="category" data-picker-for="{{ $id }}" data-selected-category="{{ $transaction->category }}"
                                data-tip="{{ $catTitle ?: 'Ustaw kategorię P&L' }}"
                            >
                                @if($transaction->category)
                                    <span class="bank-cat-chip__group">{{ $groupLabel }}</span>
                                    <span class="bank-cat-chip__leaf">{{ $leafLabel }}</span>
                                @else
                                    + Ustaw kategorię
                                @endif
                            </button>
                        @elseif($transaction->category)
                            <span class="bank-cat-chip bank-cat-chip--readonly" data-tip="{{ $catTitle }}">
                                <span class="bank-cat-chip__group">{{ $groupLabel }}</span>
                                <span class="bank-cat-chip__leaf">{{ $leafLabel }}</span>
                            </span>
                        @else
                            <span class="text-muted small">—</span>
                        @endif

                        @include('livewire.partials.bank-concern-tags', [
                            'owner' => $transaction,
                            'pickerKey' => (string) $id,
                            'canUpdate' => $canUpdate,
                        ])
                    @endif
                </div>

                @if($isSplit)
                    @include('livewire.partials.bank-mpk-cell', [
                        'pickerKey' => 'all:'.$id,
                        'mpkOwner' => $transaction,
                        'label' => $sharedSplitMpk ?: $splitMpkHint,
                        'empty' => 'Wspólne…',
                        'tip' => $sharedSplitMpk ?: ($splitMpkHint ?: 'Ustaw wspólne MPK na wszystkich podpozycjach'),
                        'canUpdate' => $canUpdate,
                    ])
                @else
                    @include('livewire.partials.bank-mpk-cell', [
                        'pickerKey' => (string) $id,
                        'mpkOwner' => $transaction,
                        'label' => $mpkLabel,
                        'canUpdate' => $canUpdate,
                    ])
                @endif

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
                        data-tip="{{ $irrelevant ? 'Nieistotne — kliknij, aby wliczać' : 'Istotny — kliknij, aby oznaczyć jako nieistotne' }}"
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
        :class="{ 'is-split-revealing': isSplitRevealing({{ $id }}) }"
        x-show="!isSplitCollapsed({{ $id }})"
        x-cloak
    >
        <td class="bank-zone bank-zone--foot" colspan="{{ $canUpdate ? 5 : 4 }}">
            @include('livewire.partials.bank-split-foot')
        </td>
    </tr>
@endif
