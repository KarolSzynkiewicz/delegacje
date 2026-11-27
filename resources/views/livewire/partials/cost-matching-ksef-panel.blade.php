@if(! $selectedInvoice)
    <x-ui.card label="Workflow" reveal>
        <x-ui.empty-state icon="file-earmark-text" message="Wybierz fakturę KSeF. Jeśli nie ma przelewu — wskaż obciążenie bankowe. Potem ewentualnie dołóż kontekst z rejestru." />
    </x-ui.card>
@else
    @php
        $activeLinks = $selectedInvoice->costLinks->where('status', '!=', 'rejected');
        $hasBank = $activeLinks->isNotEmpty();
        $incompleteLink = $activeLinks->first(fn ($l) => ! $l->cost_entry_id);
        $bankList = $bankSearch !== '' ? $searchBanks : ($browseAllBanks ? $allBanks : $suggestionsBanks);
    @endphp
    <x-ui.card label="Faktura KSeF" reveal>
        <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap mb-2">
            <div>
                <div class="fw-semibold">{{ $selectedInvoice->invoice_number }}</div>
                <div class="small text-muted">{{ $selectedInvoice->seller_name }} · NIP {{ $selectedInvoice->seller_nip }}</div>
                <div class="font-mono small text-muted">{{ $selectedInvoice->issue_date?->format('Y-m-d') }}</div>
            </div>
            <div class="text-end font-mono fw-semibold fs-5">
                {{ number_format((float) $selectedInvoice->gross_amount, 2, ',', ' ') }}
                <small class="text-muted">{{ $selectedInvoice->currency }}</small>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('ksef-invoices.show', $selectedInvoice) }}" class="btn btn-sm btn-outline-secondary">Szczegóły FV</a>
            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearSelection">Odznacz</button>
            @if($canUpdate && $incompleteLink && ! $attachToLinkId)
                <button type="button" class="btn btn-sm btn-primary" wire:click="startAttachToLink({{ $incompleteLink->id }})">Dołóż kontekst</button>
            @endif
        </div>
    </x-ui.card>

    <x-ui.card label="Powiązania" reveal class="mt-3">
        <div class="match-link-section">
            <div class="match-field-label mb-2">Operacja bankowa</div>
            @forelse($activeLinks->filter(fn ($l) => $l->bank_transaction_id) as $link)
                <div class="d-flex justify-content-between gap-2 py-2 {{ ! $loop->first ? 'border-top border-secondary border-opacity-25' : '' }}" wire:key="ksef-bank-{{ $link->id }}">
                    <div class="small">
                        <x-ui.badge variant="{{ $link->statusBadgeVariant() }}">{{ $link->statusLabel() }}</x-ui.badge>
                        <div class="mt-1">
                            <button type="button" class="btn btn-link btn-sm p-0 align-baseline" wire:click="openBankHub({{ $link->bank_transaction_id }})">
                                {{ $link->bankTransaction?->displayTitle() ?: 'Operacja #'.$link->bank_transaction_id }}
                            </button>
                        </div>
                        <div class="font-mono text-muted mt-1">{{ number_format((float) $link->amount, 2, ',', ' ') }} {{ $link->currency }}</div>
                    </div>
                    @if($canUpdate)
                        <button type="button" class="btn btn-sm btn-outline-danger" wire:click="deleteLink({{ $link->id }})" wire:confirm="Usunąć?"><i class="bi bi-trash"></i></button>
                    @endif
                </div>
            @empty
                <p class="small text-muted mb-0">Brak operacji bankowej — zmapuj poniżej.</p>
            @endforelse
        </div>
        <div class="match-link-section match-link-section--divider">
            <div class="match-field-label mb-2">Kontekst systemowy (rejestr)</div>
            @forelse($activeLinks->filter(fn ($l) => $l->cost_entry_id) as $link)
                <div class="d-flex justify-content-between gap-2 py-2 {{ ! $loop->first ? 'border-top border-secondary border-opacity-25' : '' }}" wire:key="ksef-cat-{{ $link->id }}">
                    <div class="small">
                        <div class="fw-medium">{{ $link->costEntry?->name }}</div>
                        <div class="text-muted">{{ $link->costEntry?->source_type_label }}</div>
                    </div>
                    @if($canUpdate && ! $link->cost_entry_id)
                        <button type="button" class="btn btn-sm btn-outline-primary" wire:click="startAttachToLink({{ $link->id }})">+ system</button>
                    @endif
                </div>
            @empty
                <p class="small text-muted mb-0">Brak kategorii — dołóż kontekst po spięciu z bankiem.</p>
            @endforelse
        </div>
    </x-ui.card>

    @if($canUpdate && ! $hasBank)
        <x-ui.card label="Krok 1 — wskaż przelew" reveal class="mt-3">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                <p class="small text-muted mb-0">Wybierz obciążenie bankowe tej spółki o zbliżonej kwocie/dacie.</p>
                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="{{ $browseAllBanks ? 'useSuggestionsBanks' : 'showAllBanks' }}">
                    {{ $browseAllBanks ? 'Sugestie' : 'Wszystkie' }}
                </button>
            </div>
            <input type="search" class="form-control form-control-sm mb-2" wire:model.live.debounce.300ms="bankSearch" placeholder="Szukaj w wyciągu…">
            <label class="form-check small mb-2">
                <input type="checkbox" class="form-check-input" wire:model="confirmOnCreate"> Od razu zatwierdź
            </label>
            @forelse($bankList as $tx)
                <div class="match-candidate" wire:key="bank-cand-{{ $tx->id }}">
                    <div class="d-flex justify-content-between gap-2">
                        <div>
                            <div class="fw-medium">{{ $tx->displayTitle() }}</div>
                            <div class="font-mono small text-muted">{{ $tx->value_date->format('Y-m-d') }} · wolne {{ number_format($matching->remainingAmount($tx), 2, ',', ' ') }}</div>
                        </div>
                        <div class="text-end">
                            <div class="font-mono small bank-amount--debit">−{{ number_format((float) $tx->amount, 2, ',', ' ') }}</div>
                            <button type="button" class="btn btn-sm btn-primary mt-1" wire:click="linkInvoiceToBank({{ $tx->id }})">Spięj</button>
                        </div>
                    </div>
                </div>
            @empty
                <p class="small text-muted mb-0">Brak propozycji — spróbuj „Wszystkie” albo wyszukiwarkę.</p>
            @endforelse
        </x-ui.card>
    @endif

    @if($canUpdate && $attachLink && ! $attachLink->cost_entry_id)
        <x-ui.card label="Krok 2 — kontekst systemowy" reveal class="mt-3">
            <div class="alert alert-info py-2 small mb-3">
                Dopinasz kategorię do istniejącego powiązania.
                <button type="button" class="btn btn-sm btn-outline-secondary ms-2" wire:click="cancelAttachToLink">Anuluj</button>
            </div>
            @forelse($suggestionsCosts as $entry)
                <div class="match-candidate" wire:key="cost-attach-{{ $entry->id }}">
                    <div class="d-flex justify-content-between gap-2">
                        <div>
                            <div class="fw-medium">{{ $entry->name }}</div>
                            <div class="small text-muted">{{ $entry->source_type_label }}</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-primary" wire:click="linkCost({{ $entry->id }})">Dopnij</button>
                    </div>
                </div>
            @empty
                <p class="small text-muted mb-0">Brak pozycji w rejestrze dla tej spółki.</p>
            @endforelse
        </x-ui.card>
    @endif
@endif
