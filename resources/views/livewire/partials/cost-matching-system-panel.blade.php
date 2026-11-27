@if(! $selectedCost)
    <x-ui.card label="Workflow" reveal>
        <x-ui.empty-state icon="receipt" message="Wybierz koszt z rejestru. Spięj go z przelewem, a potem ewentualnie z FV KSeF." />
    </x-ui.card>
@else
    @php
        $activeLinks = $selectedCost->costLinks->where('status', '!=', 'rejected');
        $hasBank = $activeLinks->isNotEmpty();
        $incompleteLink = $activeLinks->first(fn ($l) => ! $l->ksef_invoice_id);
        $bankList = $bankSearch !== '' ? $searchBanks : ($browseAllBanks ? $allBanks : $suggestionsBanks);
    @endphp
    <x-ui.card label="Koszt systemowy" reveal>
        <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap mb-2">
            <div>
                <div class="fw-semibold">{{ $selectedCost->name }}</div>
                <div class="small text-muted">{{ $selectedCost->source_type_label }} · {{ $selectedCost->period_label }}</div>
                <div class="small text-muted">{{ $selectedCost->company?->name }}</div>
            </div>
            <div class="text-end font-mono fw-semibold fs-5">
                {{ $selectedCost->amount() !== null ? number_format($selectedCost->amount(), 2, ',', ' ') : '—' }}
                <small class="text-muted">{{ $selectedCost->currency() }}</small>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($selectedCost->sourceUrl())
                <a href="{{ $selectedCost->sourceUrl() }}" class="btn btn-sm btn-outline-secondary">Źródło</a>
            @endif
            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearSelection">Odznacz</button>
            @if($canUpdate && $incompleteLink && ! $attachToLinkId)
                <button type="button" class="btn btn-sm btn-primary" wire:click="startAttachToLink({{ $incompleteLink->id }})">Dołóż dokument</button>
            @endif
        </div>
    </x-ui.card>

    <x-ui.card label="Powiązania" reveal class="mt-3">
        <div class="match-link-section">
            <div class="match-field-label mb-2">Operacja bankowa</div>
            @forelse($activeLinks->filter(fn ($l) => $l->bank_transaction_id) as $link)
                <div class="d-flex justify-content-between gap-2 py-2 {{ ! $loop->first ? 'border-top border-secondary border-opacity-25' : '' }}" wire:key="sys-bank-{{ $link->id }}">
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
            <div class="match-field-label mb-2">Dokument (KSeF / plik)</div>
            @forelse($activeLinks->filter(fn ($l) => $l->ksef_invoice_id) as $link)
                <div class="d-flex justify-content-between gap-2 py-2 {{ ! $loop->first ? 'border-top border-secondary border-opacity-25' : '' }}" wire:key="sys-doc-{{ $link->id }}">
                    <div class="small">
                        <a href="{{ route('ksef-invoices.show', $link->ksefInvoice) }}">{{ $link->ksefInvoice->invoice_number }}</a>
                        <div class="text-muted">{{ $link->ksefInvoice->seller_name }}</div>
                    </div>
                </div>
            @empty
                <p class="small text-muted mb-0">Brak dokumentu — dołóż FV po spięciu z bankiem.</p>
            @endforelse
        </div>
    </x-ui.card>

    @if($canUpdate && ! $hasBank)
        <x-ui.card label="Krok 1 — wskaż przelew" reveal class="mt-3">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                <p class="small text-muted mb-0">Znajdź obciążenie odpowiadające temu kosztowi.</p>
                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="{{ $browseAllBanks ? 'useSuggestionsBanks' : 'showAllBanks' }}">
                    {{ $browseAllBanks ? 'Sugestie' : 'Wszystkie' }}
                </button>
            </div>
            <input type="search" class="form-control form-control-sm mb-2" wire:model.live.debounce.300ms="bankSearch" placeholder="Szukaj w wyciągu…">
            <label class="form-check small mb-2">
                <input type="checkbox" class="form-check-input" wire:model="confirmOnCreate"> Od razu zatwierdź
            </label>
            @forelse($bankList as $tx)
                <div class="match-candidate" wire:key="bank-cand-sys-{{ $tx->id }}">
                    <div class="d-flex justify-content-between gap-2">
                        <div>
                            <div class="fw-medium">{{ $tx->displayTitle() }}</div>
                            <div class="font-mono small text-muted">{{ $tx->value_date->format('Y-m-d') }} · wolne {{ number_format($matching->remainingAmount($tx), 2, ',', ' ') }}</div>
                        </div>
                        <div class="text-end">
                            <div class="font-mono small bank-amount--debit">−{{ number_format((float) $tx->amount, 2, ',', ' ') }}</div>
                            <button type="button" class="btn btn-sm btn-primary mt-1" wire:click="linkCostToBank({{ $tx->id }})">Spięj</button>
                        </div>
                    </div>
                </div>
            @empty
                <p class="small text-muted mb-0">Brak propozycji — spróbuj „Wszystkie” albo wyszukiwarkę.</p>
            @endforelse
        </x-ui.card>
    @endif

    @if($canUpdate && $attachLink && ! $attachLink->ksef_invoice_id)
        <x-ui.card label="Krok 2 — dokument KSeF" reveal class="mt-3">
            <div class="alert alert-info py-2 small mb-3">
                Dopinasz FV do istniejącego powiązania.
                <button type="button" class="btn btn-sm btn-outline-secondary ms-2" wire:click="cancelAttachToLink">Anuluj</button>
            </div>
            @forelse($suggestionsInvoices as $invoice)
                <div class="match-candidate" wire:key="ksef-attach-{{ $invoice->id }}">
                    <div class="d-flex justify-content-between gap-2">
                        <div>
                            <div class="fw-medium">{{ $invoice->invoice_number }}</div>
                            <div class="small text-muted">{{ $invoice->seller_name }}</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-primary" wire:click="linkInvoice({{ $invoice->id }})">Dopnij</button>
                    </div>
                </div>
            @empty
                <p class="small text-muted mb-0">Brak faktur KSeF dla spółki kosztu.</p>
            @endforelse
        </x-ui.card>
    @endif
@endif
