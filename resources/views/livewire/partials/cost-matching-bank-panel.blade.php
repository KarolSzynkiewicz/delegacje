@if(! $selected)
    <x-ui.card label="Workflow" reveal>
        <x-ui.empty-state icon="link-45deg" message="Wybierz obciążenie z lewej. Dopinasz dokument KSeF i/lub pozycję z rejestru do tej samej kwoty." />
    </x-ui.card>
@else
    @php
        $activeLinks = $selected->costLinks->where('status', '!=', 'rejected');
        if ($selected->isSplit()) {
            $activeLinks = $selectedSplitId !== ''
                ? $activeLinks->where('bank_transaction_split_id', (int) $selectedSplitId)
                : $activeLinks->whereNull('bank_transaction_split_id');
        }
        $documentLinks = $activeLinks->filter(fn ($l) => $l->ksef_invoice_id);
        $categoryLinks = $activeLinks->filter(fn ($l) => $l->cost_entry_id);
        $incompleteLink = $activeLinks->first(fn ($l) => ! $l->ksef_invoice_id || ! $l->cost_entry_id);
    @endphp
    <x-ui.card label="Operacja bankowa" reveal>
        <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap mb-2">
            <div>
                <div class="fw-semibold">{{ $selected->displayTitle() }}</div>
                <div class="small text-muted">{{ $selected->displayTypeLabel() }} · {{ $selected->company?->name }}</div>
                <div class="font-mono small text-muted">{{ $selected->value_date->format('Y-m-d') }}</div>
            </div>
            <div class="text-end font-mono fw-semibold fs-5 bank-amount--debit">
                −{{ number_format((float) $selected->amount, 2, ',', ' ') }}
                <small class="text-muted">{{ $selected->currency }}</small>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('bank-transactions.show', $selected) }}" class="btn btn-sm btn-outline-secondary">Szczegóły</a>
            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearSelection">Odznacz</button>
            @if($canUpdate && $incompleteLink && ! $attachToLinkId)
                <button type="button" class="btn btn-sm btn-primary" wire:click="startAttachToLink({{ $incompleteLink->id }})">Dołóż brakującą warstwę</button>
            @endif
        </div>
        @if($selected->isSplit())
            <div class="mt-3">
                <div class="match-field-label mb-2">Zakres linku</div>
                <div class="d-flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="btn btn-sm {{ $selectedSplitId === '' ? 'btn-primary' : 'btn-outline-secondary' }}"
                        wire:click="selectParentScope"
                    >
                        Cała operacja
                        <span class="font-mono ms-1">{{ number_format((float) $selected->amount, 2, ',', ' ') }}</span>
                    </button>
                    @foreach($selected->splits as $split)
                        <button
                            type="button"
                            class="btn btn-sm {{ (string) $split->id === $selectedSplitId ? 'btn-primary' : 'btn-outline-secondary' }}"
                            wire:click="selectSplit({{ $split->id }})"
                        >
                            {{ $split->label() }}
                            <span class="font-mono ms-1">{{ number_format((float) $split->amount, 2, ',', ' ') }}</span>
                        </button>
                    @endforeach
                </div>
                <p class="small text-muted mb-0 mt-2">Podział P&amp;L jest osobny — FV/koszt zwykle na całą operację; podpozycja tylko gdy dokument dotyczy części.</p>
            </div>
        @endif
    </x-ui.card>

    @if(! $selected->isSplit())
        @livewire('bank-transaction-classification', ['transaction' => $selected, 'compact' => true], key('match-class-'.$selected->id))
    @endif

    <x-ui.card label="Powiązania" reveal class="mt-3">
        <div class="match-link-section {{ $attachToLinkId && $documentLinks->contains('id', $attachToLinkId) ? 'match-link--attach' : '' }}">
            <div class="match-field-label mb-2">Dokument (KSeF / plik)</div>
            @forelse($documentLinks as $link)
                <div class="d-flex justify-content-between gap-2 py-2 {{ ! $loop->first ? 'border-top border-secondary border-opacity-25' : '' }}" wire:key="doc-link-{{ $link->id }}">
                    <div class="small">
                        <x-ui.badge variant="{{ $link->statusBadgeVariant() }}">{{ $link->statusLabel() }}</x-ui.badge>
                        <div class="mt-1">
                            @if($link->ksefInvoice)
                                <a href="{{ route('ksef-invoices.show', $link->ksefInvoice) }}">{{ $link->ksefInvoice->invoice_number }}</a>
                                <div class="text-muted">{{ $link->ksefInvoice->seller_name }}</div>
                            @endif
                        </div>
                        <div class="font-mono text-muted mt-1">{{ number_format((float) $link->amount, 2, ',', ' ') }} {{ $link->currency }}</div>
                    </div>
                    <div class="text-nowrap">
                        @if($canUpdate)
                            @if($link->status === 'proposed')
                                <button type="button" class="btn btn-sm btn-outline-success" wire:click="confirmLink({{ $link->id }})"><i class="bi bi-check-lg"></i></button>
                            @endif
                            @if(! $link->cost_entry_id)
                                <button type="button" class="btn btn-sm btn-outline-primary" wire:click="startAttachToLink({{ $link->id }})">+ system</button>
                            @endif
                            <button type="button" class="btn btn-sm btn-outline-danger" wire:click="deleteLink({{ $link->id }})" wire:confirm="Usunąć powiązanie?"><i class="bi bi-trash"></i></button>
                        @endif
                    </div>
                </div>
            @empty
                <p class="small text-muted mb-0">Brak dokumentu — zmapuj FV poniżej.</p>
            @endforelse
        </div>

        <div class="match-link-section match-link-section--divider {{ $attachToLinkId && $categoryLinks->contains('id', $attachToLinkId) ? 'match-link--attach' : '' }}">
            <div class="match-field-label mb-2">Kontekst systemowy (rejestr)</div>
            @forelse($categoryLinks as $link)
                <div class="d-flex justify-content-between gap-2 py-2 {{ ! $loop->first ? 'border-top border-secondary border-opacity-25' : '' }}" wire:key="cat-link-{{ $link->id }}">
                    <div class="small">
                        <x-ui.badge variant="{{ $link->statusBadgeVariant() }}">{{ $link->statusLabel() }}</x-ui.badge>
                        <div class="mt-1 fw-medium">{{ $link->costEntry?->name }}</div>
                        <div class="text-muted">{{ $link->costEntry?->source_type_label }}</div>
                        <div class="font-mono text-muted mt-1">{{ number_format((float) $link->amount, 2, ',', ' ') }} {{ $link->currency }}</div>
                    </div>
                    <div class="text-nowrap">
                        @if($canUpdate)
                            @if($link->status === 'proposed')
                                <button type="button" class="btn btn-sm btn-outline-success" wire:click="confirmLink({{ $link->id }})"><i class="bi bi-check-lg"></i></button>
                            @endif
                            @if(! $link->ksef_invoice_id)
                                <button type="button" class="btn btn-sm btn-outline-primary" wire:click="startAttachToLink({{ $link->id }})">+ FV</button>
                            @endif
                            <button type="button" class="btn btn-sm btn-outline-danger" wire:click="deleteLink({{ $link->id }})" wire:confirm="Usunąć powiązanie?"><i class="bi bi-trash"></i></button>
                        @endif
                    </div>
                </div>
            @empty
                <p class="small text-muted mb-0">Brak pozycji systemowej — opcjonalnie doklej poniżej (najpierw ustaw kategorię P&amp;L na przelewie).</p>
            @endforelse
        </div>
    </x-ui.card>

    @if($canUpdate)
        @php
            $ksefList = $ksefSearch !== '' ? $searchInvoices : ($browseAllKsef ? $allInvoices : $suggestionsInvoices);
            $costList = $costSearch !== '' ? $searchCosts : ($browseAllCosts ? $allCosts : $suggestionsCosts);
            $showKsefPane = $attachLink ? ! $attachLink->ksef_invoice_id : ($remaining > 0.009);
            $showCostPane = $attachLink ? ! $attachLink->cost_entry_id : ($remaining > 0.009);
        @endphp
        <x-ui.card label="{{ $attachLink ? 'Uzupełnij warstwę' : 'Dopnij warstwy' }}" reveal class="mt-3">
            @if($attachLink)
                <div class="alert alert-info py-2 small mb-3">
                    Uzupełniasz istniejące powiązanie — bez nowej kwoty.
                    <button type="button" class="btn btn-sm btn-outline-secondary ms-2" wire:click="cancelAttachToLink">Anuluj</button>
                </div>
            @elseif($remaining > 0.009)
                <div class="row g-2 mb-3">
                    <div class="col-sm-4">
                        <label class="form-label small mb-1">Kwota</label>
                        <input type="text" class="form-control form-control-sm font-mono" wire:model="linkAmount">
                        <div class="form-text">Wolne: {{ number_format((float) $remaining, 2, ',', ' ') }} {{ $selected->currency }}</div>
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label small mb-1">Notatka</label>
                        <input type="text" class="form-control form-control-sm" wire:model="linkNotes">
                    </div>
                    <div class="col-sm-3 d-flex align-items-end">
                        <label class="form-check small mb-2">
                            <input type="checkbox" class="form-check-input" wire:model="confirmOnCreate"> Od razu zatwierdź
                        </label>
                    </div>
                </div>
            @endif

            @if($showKsefPane || $showCostPane)
                <div class="row g-3">
                    @if($showKsefPane)
                        <div class="{{ $showCostPane ? 'col-md-6' : 'col-12' }}">
                            <div class="match-pane">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                    <div class="match-pane__title mb-0">Dokument (KSeF)</div>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="{{ $browseAllKsef ? 'useSuggestionsKsef' : 'showAllKsef' }}">
                                        {{ $browseAllKsef ? 'Sugestie' : 'Wszystkie' }}
                                    </button>
                                </div>
                                <input type="search" class="form-control form-control-sm mb-2" wire:model.live.debounce.300ms="ksefSearch" placeholder="Numer / NIP / sprzedawca…">
                                @forelse($ksefList as $invoice)
                                    <div class="match-candidate" wire:key="ksef-cand-{{ $invoice->id }}">
                                        <div class="d-flex justify-content-between gap-2">
                                            <div>
                                                <div class="fw-medium">{{ $invoice->invoice_number }}</div>
                                                <div class="small text-muted">{{ $invoice->seller_name }}</div>
                                            </div>
                                            <div class="text-end">
                                                <div class="font-mono small">{{ number_format((float) $invoice->gross_amount, 2, ',', ' ') }}</div>
                                                <button type="button" class="btn btn-sm btn-primary mt-1" wire:click="linkInvoice({{ $invoice->id }})">
                                                    {{ $attachLink ? 'Dopnij' : 'Powiąż' }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="small text-muted mb-0">Brak propozycji — użyj „Wszystkie” albo wyszukiwarki.</p>
                                @endforelse
                            </div>
                        </div>
                    @endif
                    @if($showCostPane)
                        <div class="{{ $showKsefPane ? 'col-md-6' : 'col-12' }}">
                            <div class="match-pane">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                    <div class="match-pane__title mb-0">Kontekst systemowy</div>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="{{ $browseAllCosts ? 'useSuggestionsCosts' : 'showAllCosts' }}">
                                        {{ $browseAllCosts ? 'Sugestie' : 'Wszystkie' }}
                                    </button>
                                </div>
                                <input type="search" class="form-control form-control-sm mb-2" wire:model.live.debounce.300ms="costSearch" placeholder="Nazwa kosztu…">
                                @forelse($costList as $entry)
                                    <div class="match-candidate" wire:key="cost-cand-{{ $entry->id }}">
                                        <div class="d-flex justify-content-between gap-2">
                                            <div>
                                                <div class="fw-medium">{{ $entry->name }}</div>
                                                <div class="small text-muted">{{ $entry->source_type_label }}</div>
                                            </div>
                                            <div class="text-end">
                                                <div class="font-mono small">{{ $entry->amount() !== null ? number_format($entry->amount(), 2, ',', ' ') : '—' }}</div>
                                                <button type="button" class="btn btn-sm btn-primary mt-1" wire:click="linkCost({{ $entry->id }})">
                                                    {{ $attachLink ? 'Dopnij' : 'Powiąż' }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="small text-muted mb-0">Brak propozycji — użyj „Wszystkie” albo wyszukiwarki.</p>
                                @endforelse
                            </div>
                        </div>
                    @endif
                </div>
            @elseif($remaining <= 0.009)
                <p class="small text-muted mb-0">Kwota pokryta. Brakujące warstwy dołóż z sekcji powiązań.</p>
            @endif
        </x-ui.card>
    @endif
@endif
