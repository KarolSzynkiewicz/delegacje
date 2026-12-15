@php
    $canManageAccounts = auth()->user()?->hasPermission('bank-statements.update') ?? false;
    $bankCodeOptions = \App\Models\BankAccount::bankCodeOptions();
    $addingNew = $errors->hasAny(['name', 'iban', 'currency', 'bank_code', 'bic', 'notes'])
        && ! old('account_id');
@endphp

<div x-data="{ adding: {{ $addingNew ? 'true' : 'false' }} }">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <p class="small text-muted mb-0">Rachunki spółki: IBAN, bank, waluta.</p>
        @if($canManageAccounts)
            <button
                type="button"
                class="btn btn-sm btn-primary"
                @click="adding = !adding"
                x-text="adding ? 'Anuluj' : 'Dodaj rachunek'"
            ></button>
        @endif
    </div>

    @if($canManageAccounts)
        <div class="company-bank-row__edit mb-3" x-show="adding" x-cloak>
            <form method="POST" action="{{ route('companies.bank.accounts.store', $company) }}">
                @csrf
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Nazwa</label>
                        <input type="text" name="name" value="{{ $addingNew ? old('name') : '' }}" class="form-control form-control-sm @error('name') is-invalid @enderror" maxlength="255" placeholder="np. Paribas EUR operacyjny" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Bank</label>
                        <select name="bank_code" class="form-select form-select-sm">
                            <option value="">— auto z IBAN —</option>
                            @foreach($bankCodeOptions as $code => $label)
                                <option value="{{ $code }}" @selected($addingNew && old('bank_code') === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Waluta</label>
                        <input type="text" name="currency" value="{{ $addingNew ? old('currency', 'EUR') : 'EUR' }}" class="form-control form-control-sm font-mono" maxlength="3" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">BIC</label>
                        <input type="text" name="bic" value="{{ $addingNew ? old('bic') : '' }}" class="form-control form-control-sm font-mono" maxlength="11">
                    </div>
                    <div class="col-md-9">
                        <label class="form-label small mb-1">IBAN</label>
                        <input type="text" name="iban" value="{{ $addingNew ? old('iban') : '' }}" class="form-control form-control-sm font-mono @error('iban') is-invalid @enderror" maxlength="42" required>
                        @error('iban')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-sm btn-primary w-100">Zapisz</button>
                    </div>
                </div>
            </form>
        </div>
    @endif

    @forelse($bankAccounts as $account)
        @php
            $editingThis = $errors->hasAny(['name', 'iban', 'currency', 'bank_code', 'bic', 'notes'])
                && (int) old('account_id') === $account->id;
        @endphp
        <div
            class="company-bank-row {{ $account->is_active ? '' : 'is-inactive' }}"
            x-data="{ open: {{ $editingThis ? 'true' : 'false' }} }"
        >
            <div class="company-bank-row__main">
                <div class="min-w-0">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="fw-semibold">{{ $account->name }}</span>
                        <x-ui.badge variant="{{ $account->is_active ? 'success' : 'secondary' }}">
                            {{ $account->is_active ? 'aktywne' : 'wyłączone' }}
                        </x-ui.badge>
                    </div>
                    <div class="font-mono small mt-1">{{ $account->iban ?: $account->account_identification }}</div>
                    <div class="small text-muted mt-1">
                        {{ $account->resolvedBankLabel() ?: 'Bank?' }}
                        · {{ $account->currency }}
                        @if($account->bic) · BIC {{ $account->bic }}@endif
                    </div>
                </div>
                @if($canManageAccounts)
                    <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" @click="open = !open" x-text="open ? 'Anuluj' : 'Edytuj'"></button>
                @endif
            </div>

            @if($canManageAccounts)
                <div class="company-bank-row__edit" x-show="open" x-cloak>
                    <form method="POST" action="{{ route('companies.bank.accounts.update', [$company, $account]) }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="account_id" value="{{ $account->id }}">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label small mb-1">Nazwa</label>
                                <input type="text" name="name" value="{{ $editingThis ? old('name', $account->name) : $account->name }}" class="form-control form-control-sm" maxlength="255" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Bank</label>
                                <select name="bank_code" class="form-select form-select-sm">
                                    <option value="">— auto z IBAN —</option>
                                    @foreach($bankCodeOptions as $code => $label)
                                        <option value="{{ $code }}" @selected(($editingThis ? old('bank_code') : ($account->bank_code ?: $account->resolvedBankCode())) === $code)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">Waluta</label>
                                <input type="text" name="currency" value="{{ $editingThis ? old('currency', $account->currency) : $account->currency }}" class="form-control form-control-sm font-mono" maxlength="3" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">BIC</label>
                                <input type="text" name="bic" value="{{ $editingThis ? old('bic', $account->bic) : $account->bic }}" class="form-control form-control-sm font-mono" maxlength="11">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small mb-1">IBAN</label>
                                <input type="text" name="iban" value="{{ $editingThis ? old('iban', $account->iban ?: $account->account_identification) : ($account->iban ?: $account->account_identification) }}" class="form-control form-control-sm font-mono" maxlength="42" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1">Notatki</label>
                                <input type="text" name="notes" value="{{ $editingThis ? old('notes', $account->notes) : $account->notes }}" class="form-control form-control-sm" maxlength="5000">
                            </div>
                            <div class="col-12 d-flex justify-content-between align-items-center gap-2 pt-1">
                                <label class="form-check small mb-0">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" name="is_active" value="1" class="form-check-input" @checked($editingThis ? old('is_active', $account->is_active) : $account->is_active)>
                                    Aktywne
                                </label>
                                <button type="submit" class="btn btn-sm btn-primary">Zapisz</button>
                            </div>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    @empty
        <x-ui.empty-state icon="bank" message="Brak rachunków — dodaj pierwszy IBAN spółki." />
    @endforelse
</div>

<style>
    .company-bank-row {
        padding: 0.85rem 0;
        border-bottom: 1px solid var(--glass-border);
    }
    .company-bank-row:last-of-type { border-bottom: 0; }
    .company-bank-row.is-inactive { opacity: 0.65; }
    .company-bank-row__main {
        display: flex; justify-content: space-between; align-items: flex-start; gap: 0.75rem;
    }
    .company-bank-row__edit {
        margin-top: 0.85rem;
        padding: 0.85rem;
        border: 1px solid var(--glass-border);
        border-radius: 12px;
        background: rgba(255, 255, 255, 0.03);
    }
</style>
