@php
    $pct = fn (int $done, int $total) => $total <= 0 ? 100 : (int) round(($done / $total) * 100);
    $bankUnclassified = (int) ($progress['bank_unclassified'] ?? 0);
    $bankDocDone = (int) $progress['bank_with_document'];
    $bankSysDone = (int) ($progress['bank_with_system'] ?? $progress['bank_with_category']);
    $bankDocLeft = (int) $progress['bank_without_document'];
    $bankSysLeft = (int) ($progress['bank_without_system'] ?? $progress['bank_without_category']);
    $bankClassified = (int) ($progress['bank_classified'] ?? 0);
    $bankTotal = (int) $progress['bank_total'];
    $ksefLinked = (int) $progress['ksef_linked'];
    $ksefOpen = (int) $progress['ksef_open'];
    $ksefTotal = (int) $progress['ksef_total'];
    $costLinked = (int) $progress['cost_linked'];
    $costOpen = (int) $progress['cost_open'];
    $costTotal = (int) $progress['cost_total'];
@endphp
<div>
    <div class="match-modes mb-3" data-cl-reveal-items>
        <button type="button" class="match-mode {{ $mode === 'bank' ? 'match-mode--active' : '' }}" wire:click="setMode('bank')">
            <span class="match-mode__label">① Bank</span>
            <span class="match-mode__value font-mono">{{ $bankUnclassified }}</span>
            <span class="match-mode__hint">bez kategorii P&amp;L</span>
        </button>
        <button type="button" class="match-mode {{ $mode === 'ksef' ? 'match-mode--active' : '' }}" wire:click="setMode('ksef')">
            <span class="match-mode__label">② KSeF</span>
            <span class="match-mode__value font-mono">{{ $ksefOpen }}</span>
            <span class="match-mode__hint">mapuj operację bankową</span>
        </button>
        <button type="button" class="match-mode {{ $mode === 'system' ? 'match-mode--active' : '' }}" wire:click="setMode('system')">
            <span class="match-mode__label">③ System</span>
            <span class="match-mode__value font-mono">{{ $costOpen }}</span>
            <span class="match-mode__hint">mapuj operację bankową</span>
        </button>
    </div>

    <x-ui.card :label="$mode === 'bank' ? 'Postęp kolejki bankowej' : ($mode === 'ksef' ? 'Postęp kolejki KSeF' : 'Postęp kolejki rejestru')" reveal class="mb-3">
        <div class="match-progress" data-cl-reveal-items>
            @if($mode === 'bank')
                <div class="match-progress__bars">
                    <div>
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Klasyfikacja P&amp;L na przelewie</span>
                            <span class="font-mono">{{ $bankUnclassified }} / {{ $bankTotal }}</span>
                        </div>
                        <div class="match-bar">
                            <span class="match-bar__fill match-bar__fill--cat" style="width: {{ $pct($bankClassified, $bankTotal) }}%"></span>
                        </div>
                        <div class="small text-muted mt-1">sklasyfikowane: {{ $bankClassified }} · bez kategorii: {{ $bankUnclassified }}</div>
                    </div>
                    <div>
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Dokument (KSeF lub plik FV)</span>
                            <span class="font-mono">{{ $bankDocLeft }} / {{ $bankTotal }}</span>
                        </div>
                        <div class="match-bar">
                            <span class="match-bar__fill match-bar__fill--doc" style="width: {{ $pct($bankDocDone, $bankTotal) }}%"></span>
                        </div>
                        <div class="small text-muted mt-1">z dokumentem: {{ $bankDocDone }} · brak: {{ $bankDocLeft }}</div>
                    </div>
                    <div>
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Kontekst systemowy (opcjonalnie)</span>
                            <span class="font-mono">{{ $bankSysLeft }} / {{ $bankTotal }}</span>
                        </div>
                        <div class="match-bar">
                            <span class="match-bar__fill match-bar__fill--cat" style="width: {{ $pct($bankSysDone, $bankTotal) }}%"></span>
                        </div>
                        <div class="small text-muted mt-1">z pozycją rejestru: {{ $bankSysDone }} · bez: {{ $bankSysLeft }}</div>
                    </div>
                </div>
            @elseif($mode === 'ksef')
                <div class="match-progress__bars">
                    <div>
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Mapuj operację bankową</span>
                            <span class="font-mono">{{ $ksefOpen }} / {{ $ksefTotal }}</span>
                        </div>
                        <div class="match-bar">
                            <span class="match-bar__fill match-bar__fill--doc" style="width: {{ $pct($ksefLinked, $ksefTotal) }}%"></span>
                        </div>
                        <div class="small text-muted mt-1">zmapowane: {{ $ksefLinked }} · do zmapowania: {{ $ksefOpen }}</div>
                    </div>
                </div>
            @else
                <div class="match-progress__bars">
                    <div>
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Mapuj operację bankową</span>
                            <span class="font-mono">{{ $costOpen }} / {{ $costTotal }}</span>
                        </div>
                        <div class="match-bar">
                            <span class="match-bar__fill match-bar__fill--cat" style="width: {{ $pct($costLinked, $costTotal) }}%"></span>
                        </div>
                        <div class="small text-muted mt-1">zmapowane: {{ $costLinked }} · do zmapowania: {{ $costOpen }}</div>
                    </div>
                </div>
            @endif
        </div>
    </x-ui.card>

    <div class="d-flex flex-wrap gap-2 mb-3">
        @if($mode === 'bank')
            <button type="button" class="btn btn-sm {{ $coverageFilter === 'need_class' ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="$set('coverageFilter', 'need_class')">Bez kategorii P&amp;L</button>
            <button type="button" class="btn btn-sm {{ $coverageFilter === 'need_doc' ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="$set('coverageFilter', 'need_doc')">Bez dokumentu</button>
            <button type="button" class="btn btn-sm {{ in_array($coverageFilter, ['need_cat', 'need_sys'], true) ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="$set('coverageFilter', 'need_sys')">Bez systemu</button>
        @else
            <button type="button" class="btn btn-sm {{ $coverageFilter === 'open' ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="$set('coverageFilter', 'open')">Mapuj operację bankową</button>
            <button type="button" class="btn btn-sm {{ $coverageFilter === 'matched' ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="$set('coverageFilter', 'matched')">Zmapowane</button>
        @endif
        <button type="button" class="btn btn-sm {{ $coverageFilter === 'all' ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="$set('coverageFilter', 'all')">Wszystkie</button>
        <div class="ms-auto d-flex flex-wrap gap-2" style="flex:1;min-width:14rem;justify-content:flex-end">
            <input type="search" class="form-control form-control-sm" style="max-width:16rem"
                   wire:model.live.debounce.300ms="search"
                   placeholder="{{ $mode === 'bank' ? 'Szukaj tytułu / IBAN…' : ($mode === 'ksef' ? 'Szukaj FV / NIP…' : 'Szukaj kosztu…') }}">
            <select wire:model.live="companyFilter" class="form-select form-select-sm" style="max-width:12rem" aria-label="Spółka">
                <option value="">Spółka</option>
                @foreach($companies as $company)
                    <option value="{{ $company->id }}">{{ $company->name }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <x-ui.card :label="$mode === 'bank' ? 'Kolejka bankowa' : ($mode === 'ksef' ? 'Kolejka KSeF' : 'Kolejka rejestru')" reveal>
                @if($items->isEmpty())
                    <x-ui.empty-state
                        icon="{{ $mode === 'bank' ? 'bank' : ($mode === 'ksef' ? 'file-earmark-text' : 'receipt') }}"
                        message="{{ in_array($coverageFilter, ['open', 'need_doc', 'need_cat', 'need_sys', 'need_class'], true) ? 'Brak pozycji w tym filtrze kolejki.' : 'Brak pozycji w tym filtrze.' }}"
                    />
                @else
                    <div class="match-tx-list" data-cl-reveal-items>
                        @if($mode === 'bank')
                            @foreach($items as $tx)
                                @php
                                    $hasDoc = $tx->hasInvoice()
                                        || $tx->activeCostLinks->contains(fn ($l) => $l->ksef_invoice_id)
                                        || ($tx->relationLoaded('splits') && $tx->splits->contains(fn ($s) => $s->hasInvoice()));
                                    $hasSys = $tx->activeCostLinks->contains(fn ($l) => $l->cost_entry_id);
                                    $hasClass = $tx->financially_irrelevant
                                        || filled($tx->category)
                                        || ($tx->relationLoaded('splits') && $tx->splits->count() >= 2
                                            && $tx->splits->every(fn ($s) => filled($s->category)));
                                    $cov = $hasClass ? ($hasDoc ? 'matched' : 'partial') : 'unmatched';
                                    $statusLabel = match (true) {
                                        $hasClass && $hasDoc => 'Sklasyfikowany'.($hasSys ? ' + system' : ''),
                                        $hasClass => 'Sklasyfikowany — doklej FV',
                                        default => 'Ustaw kategorię P&L',
                                    };
                                @endphp
                                <button type="button"
                                        class="match-tx {{ (string) $tx->id === $selectedId ? 'match-tx--active' : '' }} match-tx--{{ $cov }}"
                                        wire:click="selectTransaction({{ $tx->id }})"
                                        wire:key="match-tx-{{ $tx->id }}">
                                    <div class="d-flex justify-content-between gap-2">
                                        <div class="font-mono small text-muted">{{ $tx->value_date->format('Y-m-d') }}</div>
                                        <div class="d-flex gap-1 align-items-center">
                                            @if($hasClass)<span class="match-chip match-chip--on" title="Kategoria P&L">CAT</span>@else<span class="match-chip" title="Brak kategorii P&L">CAT</span>@endif
                                            @if($hasDoc)<span class="match-chip match-chip--on" title="Dokument">FV</span>@else<span class="match-chip" title="Brak dokumentu">FV</span>@endif
                                            @if($hasSys)<span class="match-chip match-chip--on" title="Kontekst systemowy">SYS</span>@else<span class="match-chip" title="Bez pozycji rejestru">SYS</span>@endif
                                        </div>
                                    </div>
                                    <div class="fw-semibold text-start">{{ $tx->displayTitle() }}</div>
                                    <div class="d-flex justify-content-between align-items-end gap-2 mt-1">
                                        <div class="small text-muted text-start">{{ $statusLabel }}</div>
                                        <div class="font-mono fw-semibold bank-amount--debit">
                                            −{{ number_format((float) $tx->amount, 2, ',', ' ') }}
                                            <small class="text-muted">{{ $tx->currency }}</small>
                                        </div>
                                    </div>
                                </button>
                            @endforeach
                        @elseif($mode === 'ksef')
                            @foreach($items as $invoice)
                                <button type="button"
                                        class="match-tx {{ (string) $invoice->id === $selectedKsefId ? 'match-tx--active' : '' }} match-tx--{{ ($invoice->active_links_count ?? 0) > 0 ? 'matched' : 'unmatched' }}"
                                        wire:click="selectInvoice({{ $invoice->id }})"
                                        wire:key="match-ksef-{{ $invoice->id }}">
                                    <div class="d-flex justify-content-between gap-2">
                                        <div class="font-mono small text-muted">{{ $invoice->issue_date?->format('Y-m-d') }}</div>
                                        <x-ui.badge variant="{{ ($invoice->active_links_count ?? 0) > 0 ? 'success' : 'danger' }}">
                                            {{ ($invoice->active_links_count ?? 0) > 0 ? 'Zmapowane' : 'Mapuj operację bankową' }}
                                        </x-ui.badge>
                                    </div>
                                    <div class="fw-semibold text-start">{{ $invoice->invoice_number }}</div>
                                    <div class="d-flex justify-content-between align-items-end gap-2 mt-1">
                                        <div class="small text-muted text-start">{{ $invoice->seller_name }}</div>
                                        <div class="font-mono fw-semibold">
                                            {{ number_format((float) $invoice->gross_amount, 2, ',', ' ') }}
                                            <small class="text-muted">{{ $invoice->currency }}</small>
                                        </div>
                                    </div>
                                </button>
                            @endforeach
                        @else
                            @foreach($items as $entry)
                                <button type="button"
                                        class="match-tx {{ (string) $entry->id === $selectedCostId ? 'match-tx--active' : '' }} match-tx--{{ ($entry->active_links_count ?? 0) > 0 ? 'matched' : 'unmatched' }}"
                                        wire:click="selectCostEntry({{ $entry->id }})"
                                        wire:key="match-cost-{{ $entry->id }}">
                                    <div class="d-flex justify-content-between gap-2">
                                        <div class="small text-muted">{{ $entry->period_label }}</div>
                                        <x-ui.badge variant="{{ ($entry->active_links_count ?? 0) > 0 ? 'success' : 'danger' }}">
                                            {{ ($entry->active_links_count ?? 0) > 0 ? 'Zmapowane' : 'Mapuj operację bankową' }}
                                        </x-ui.badge>
                                    </div>
                                    <div class="fw-semibold text-start">{{ $entry->name }}</div>
                                    <div class="d-flex justify-content-between align-items-end gap-2 mt-1">
                                        <div class="small text-muted text-start">{{ $entry->source_type_label }}</div>
                                        <div class="font-mono fw-semibold">
                                            {{ $entry->amount() !== null ? number_format($entry->amount(), 2, ',', ' ') : '—' }}
                                            <small class="text-muted">{{ $entry->currency() }}</small>
                                        </div>
                                    </div>
                                </button>
                            @endforeach
                        @endif
                    </div>
                    <div class="mt-3">{{ $items->links() }}</div>
                @endif
            </x-ui.card>
        </div>

        <div class="col-lg-7">
            @if (session('match_ok'))
                <div class="alert alert-success mb-3 py-2">{{ session('match_ok') }}</div>
            @endif
            @error('link') <div class="text-danger small mb-2">{{ $message }}</div> @enderror
            @error('amount') <div class="text-danger small mb-2">{{ $message }}</div> @enderror
            @error('ksef') <div class="text-danger small mb-2">{{ $message }}</div> @enderror
            @error('cost') <div class="text-danger small mb-2">{{ $message }}</div> @enderror

            @if($mode === 'bank')
                @include('livewire.partials.cost-matching-bank-panel')
            @elseif($mode === 'ksef')
                @include('livewire.partials.cost-matching-ksef-panel')
            @else
                @include('livewire.partials.cost-matching-system-panel')
            @endif
        </div>
    </div>

    <style>
        .match-field-label {
            font-size: 0.66rem; font-weight: 650; letter-spacing: 0.06em;
            text-transform: uppercase; color: var(--text-muted);
        }
        .match-progress__bars { display: grid; gap: 0.9rem; }
        .match-bar {
            height: 0.55rem; border-radius: 999px; background: rgba(255,255,255,0.08); overflow: hidden;
        }
        .match-bar__fill { display: block; height: 100%; border-radius: 999px; }
        .match-bar__fill--doc { background: linear-gradient(135deg, #60a5fa, #3b82f6); }
        .match-bar__fill--cat { background: linear-gradient(135deg, #c084fc, #a855f7); }
        .match-modes { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.55rem; }
        .match-mode {
            display: flex; flex-direction: column; gap: 0.15rem; text-align: left;
            padding: 0.7rem 0.85rem; border-radius: 14px; border: 1px solid var(--glass-border);
            background: rgba(255,255,255,0.03); color: var(--text-main);
        }
        .match-mode--active { border-color: rgba(59,130,246,0.55); box-shadow: 0 0 0 1px rgba(59,130,246,0.25); background: rgba(59,130,246,0.08); }
        .match-mode__label { font-size: 0.66rem; font-weight: 650; letter-spacing: 0.06em; text-transform: uppercase; color: var(--text-muted); }
        .match-mode__value { font-size: 1.35rem; font-weight: 650; }
        .match-mode__hint { font-size: 0.78rem; color: var(--text-muted); }
        .match-tx-list { display: flex; flex-direction: column; gap: 0.45rem; max-height: 70vh; overflow: auto; }
        .match-tx {
            display: block; width: 100%; padding: 0.7rem 0.8rem; border-radius: 12px;
            border: 1px solid var(--glass-border); background: rgba(255,255,255,0.02);
            color: var(--text-main); text-align: left;
        }
        .match-tx:hover { background: rgba(255,255,255,0.05); }
        .match-tx--active { border-color: rgba(59,130,246,0.6); background: rgba(59,130,246,0.08); }
        .match-tx--unmatched { border-left: 3px solid #f87171; }
        .match-tx--partial { border-left: 3px solid #fbbf24; }
        .match-tx--matched { border-left: 3px solid #4ade80; }
        .match-chip {
            font-size: 0.62rem; font-weight: 700; letter-spacing: 0.04em;
            padding: 0.12rem 0.35rem; border-radius: 6px;
            border: 1px solid rgba(255,255,255,0.12); color: var(--text-muted); opacity: 0.55;
        }
        .match-chip--on { opacity: 1; color: #4ade80; border-color: rgba(74,222,128,0.4); }
        .match-pre {
            white-space: pre-wrap; word-break: break-word; font-family: 'JetBrains Mono', monospace;
            font-size: 0.72rem; padding: 0.6rem 0.75rem; border-radius: 10px;
            border: 1px solid var(--glass-border); background: rgba(0,0,0,0.22); margin: 0;
        }
        .match-pane {
            border: 1px solid var(--glass-border); border-radius: 12px; padding: 0.75rem;
            background: rgba(255,255,255,0.02); min-height: 10rem;
        }
        .match-pane__title {
            font-size: 0.66rem; font-weight: 650; letter-spacing: 0.06em; text-transform: uppercase;
            color: var(--text-muted); margin-bottom: 0.5rem;
        }
        .match-candidate { padding: 0.55rem 0; border-top: 1px solid rgba(255,255,255,0.06); }
        .match-candidate:first-of-type { border-top: 0; }
        .match-link--attach { outline: 1px solid rgba(59, 130, 246, 0.55); background: rgba(59, 130, 246, 0.08); }
        .match-link-section--divider {
            margin-top: 1rem; padding-top: 1rem;
            border-top: 1px solid rgba(255,255,255,0.08);
        }
        .match-layers { display: flex; flex-wrap: wrap; gap: 0.45rem; }
        .match-layer {
            display: inline-flex; align-items: center; gap: 0.4rem;
            padding: 0.35rem 0.65rem; border-radius: 999px;
            border: 1px solid var(--glass-border); font-size: 0.8rem;
            background: rgba(255,255,255,0.03);
        }
        .match-layer--on { border-color: rgba(74, 222, 128, 0.45); }
        .match-layer--off { opacity: 0.75; }
        .match-layer__n {
            display: inline-flex; align-items: center; justify-content: center;
            width: 1.15rem; height: 1.15rem; border-radius: 999px;
            background: rgba(255,255,255,0.08); font-size: 0.68rem; font-weight: 700;
        }
        .bank-amount--debit { color: #f87171; }
        @media (max-width: 991.98px) {
            .match-modes { grid-template-columns: 1fr; }
        }
    </style>
</div>
