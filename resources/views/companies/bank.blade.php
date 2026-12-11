<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Bank: {{ $company->name }}">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('companies.show', $company) }}" action="back">
                    Spółka
                </x-ui.button>
            </x-slot>
            <x-slot name="right">
                <x-ui.button variant="primary" href="{{ route('bank-statements.import', ['company' => $company->id]) }}" routeName="bank-statements.import">
                    <i class="bi bi-upload me-1"></i> Import wyciągu
                </x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="bank-totals mb-3" data-cl-reveal-items>
        <div class="bank-total"><span class="bank-total__label">Konta</span><span class="bank-total__value font-mono">{{ $stats['accounts'] }}</span></div>
        <div class="bank-total"><span class="bank-total__label">Operacje</span><span class="bank-total__value font-mono">{{ $stats['transactions'] }}</span></div>
        <div class="bank-total bank-total--debit"><span class="bank-total__label">Obciążenia</span><span class="bank-total__value font-mono">{{ $stats['debits'] }}</span></div>
        <div class="bank-total bank-total--credit"><span class="bank-total__label">Uznania</span><span class="bank-total__value font-mono">{{ $stats['credits'] }}</span></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <x-ui.card label="Konta bankowe" reveal>
                @forelse($accounts as $account)
                    <form method="POST" action="{{ route('companies.bank.accounts.update', [$company, $account]) }}" class="bank-account-edit mb-3">
                        @csrf
                        @method('PUT')
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <div class="font-mono small text-muted">{{ $account->iban ?: $account->account_identification }}</div>
                                <div class="small text-muted">{{ $account->currency }}@if($account->bic) · {{ $account->bic }}@endif</div>
                            </div>
                            <x-ui.badge variant="{{ $account->is_active ? 'success' : 'secondary' }}">
                                {{ $account->is_active ? 'aktywne' : 'wyłączone' }}
                            </x-ui.badge>
                        </div>
                        <div class="mb-2">
                            <input type="text" name="name" value="{{ old('name', $account->name) }}" class="form-control form-control-sm" maxlength="255" required>
                        </div>
                        <div class="mb-2">
                            <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Notatki">{{ old('notes', $account->notes) }}</textarea>
                        </div>
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <label class="form-check small mb-0">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" class="form-check-input" @checked(old('is_active', $account->is_active))>
                                Aktywne
                            </label>
                            <button type="submit" class="btn btn-sm btn-outline-secondary">Zapisz</button>
                        </div>
                    </form>
                    @if(! $loop->last)<hr class="border-secondary opacity-25">@endif
                @empty
                    <x-ui.empty-state icon="bank" message="Brak kont — pojawią się po pierwszym imporcie MT940." />
                @endforelse
            </x-ui.card>
        </div>

        <div class="col-lg-7">
            <x-ui.card label="Ostatnie operacje" reveal>
                <div class="d-flex justify-content-end mb-2">
                    <a href="{{ route('bank-transactions.index', ['company' => $company->id]) }}" class="btn btn-sm btn-outline-secondary">Pełna lista</a>
                </div>
                @if($recent->isEmpty())
                    <x-ui.empty-state icon="arrow-left-right" message="Brak operacji dla tej spółki." />
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Typ / tytuł</th>
                                    <th>Strona</th>
                                    <th class="text-end">Kwota</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($recent as $tx)
                                    @php
                                        $txTitle = $tx->displayInformation();
                                        $txName = $tx->displayCounterpartyName();
                                        $txType = $tx->displayTypeLabel();
                                        $txPrimary = $txTitle !== '—' ? $txTitle : ($txName ?: $txType);
                                    @endphp
                                    <tr>
                                        <td class="font-mono small">{{ $tx->value_date->format('Y-m-d') }}</td>
                                        <td>
                                            <div class="small text-muted">{{ $txType }}</div>
                                            <a href="{{ route('bank-transactions.show', $tx) }}">{{ $txPrimary }}</a>
                                            @if($txName && $txPrimary !== $txName)
                                                <div class="small">{{ $txName }}</div>
                                            @endif
                                        </td>
                                        <td><x-ui.badge variant="{{ $tx->sideBadgeVariant() }}">{{ $tx->sideLabel() }}</x-ui.badge></td>
                                        <td class="text-end font-mono {{ $tx->isDebit() ? 'bank-amount--debit' : 'bank-amount--credit' }}">
                                            {{ $tx->isDebit() ? '−' : '+' }}{{ number_format((float) $tx->amount, 2, ',', ' ') }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>

            <x-ui.card label="Historia importów" reveal class="mt-3">
                @if($imports->isEmpty())
                    <x-ui.empty-state icon="clock-history" message="Brak importów MT940." />
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Kiedy</th>
                                    <th>Plik / konto</th>
                                    <th class="text-end">Nowe</th>
                                    <th class="text-end">Duble</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($imports as $import)
                                    <tr>
                                        <td class="font-mono small">{{ $import->imported_at?->format('Y-m-d H:i') }}</td>
                                        <td class="small">
                                            {{ $import->original_filename }}
                                            <div class="font-mono text-muted" style="font-size:.68rem;">
                                                {{ $import->bankAccount?->iban ?: $import->bankAccount?->account_identification }}
                                            </div>
                                        </td>
                                        <td class="text-end font-mono">{{ $import->created_count }}</td>
                                        <td class="text-end font-mono text-muted">{{ $import->duplicate_count }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>
        </div>
    </div>

    <style>
        .bank-totals { display: flex; flex-wrap: wrap; gap: 0.5rem; }
        .bank-total {
            display: flex; flex-direction: column; gap: 0.15rem;
            min-width: 8rem; padding: 0.6rem 0.9rem;
            border: 1px solid var(--glass-border); border-radius: 14px;
            background: rgba(255, 255, 255, 0.03);
        }
        .bank-total--debit { border-color: rgba(239, 68, 68, 0.35); }
        .bank-total--credit { border-color: rgba(34, 197, 94, 0.35); }
        .bank-total__label { font-size: 0.66rem; font-weight: 650; letter-spacing: 0.06em; text-transform: uppercase; color: var(--text-muted); }
        .bank-total__value { font-size: 1.15rem; font-weight: 600; }
        .bank-account-edit { padding: 0.2rem 0; }
        .bank-amount--debit { color: #f87171; }
        .bank-amount--credit { color: #4ade80; }
    </style>
</x-app-layout>
