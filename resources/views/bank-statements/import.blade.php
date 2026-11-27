<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Import MT940">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('bank-transactions.index') }}" action="back">
                    Wyciągi
                </x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    @if (session('success'))
        <x-ui.alert variant="success" dismissible class="mb-3">{{ session('success') }}</x-ui.alert>
    @endif
    @if (session('warning'))
        <x-ui.alert variant="warning" dismissible class="mb-3">{{ session('warning') }}</x-ui.alert>
    @endif

    <div class="row g-3">
        <div class="col-lg-6">
            <x-ui.card label="Plik wyciągu" reveal>
                <p class="small text-muted mb-3">
                    Wgraj plik <strong>.sta / .mt940</strong> pobrany z banku.
                    Konto (:25:) zostanie dopasowane albo utworzone automatycznie dla wybranej spółki.
                </p>

                <form method="POST" action="{{ route('bank-statements.store') }}" enctype="multipart/form-data"
                      x-data="{
                          companyId: @js(old('company_id', $selectedCompanyId ? (string) $selectedCompanyId : '')),
                          accountsByCompany: @js($accountsByCompany),
                          get companyAccounts() { return this.accountsByCompany[this.companyId] || []; }
                      }">
                    @csrf

                    <div class="mb-3">
                        <label class="form-label" for="company_id">Spółka <span class="text-danger">*</span></label>
                        <select name="company_id" id="company_id" class="form-select @error('company_id') is-invalid @enderror"
                                x-model="companyId" required>
                            <option value="">— wybierz —</option>
                            @foreach($companies as $company)
                                <option value="{{ $company->id }}">{{ $company->name }}@if($company->nip) · {{ $company->nip }}@endif</option>
                            @endforeach
                        </select>
                        @error('company_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="bank_account_id">Konto (opcjonalnie)</label>
                        <select name="bank_account_id" id="bank_account_id" class="form-select @error('bank_account_id') is-invalid @enderror">
                            <option value="">— auto z pliku MT940 —</option>
                            <template x-for="account in companyAccounts" :key="account.id">
                                <option :value="account.id" x-text="account.label"></option>
                            </template>
                        </select>
                        <div class="form-text">Zostaw puste, jeśli chcesz utworzyć / dopasować konto po numerze z pliku.</div>
                        @error('bank_account_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="mt940_file">Plik MT940 <span class="text-danger">*</span></label>
                        <input type="file" name="mt940_file" id="mt940_file" accept=".sta,.mt940,.txt,.swi,.940"
                               class="form-control @error('mt940_file') is-invalid @enderror" required>
                        @error('mt940_file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="d-flex gap-2">
                        <x-ui.button variant="primary" type="submit" action="save">
                            <i class="bi bi-upload me-1"></i> Importuj
                        </x-ui.button>
                        <x-ui.button variant="ghost" href="{{ route('bank-transactions.index') }}" action="cancel">Anuluj</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>

        <div class="col-lg-6">
            <x-ui.card label="Ostatnie importy" reveal>
                @if($recentImports->isEmpty())
                    <x-ui.empty-state icon="clock-history" message="Brak importów — wgraj pierwszy plik MT940." />
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Kiedy</th>
                                    <th>Spółka / konto</th>
                                    <th class="text-end">Nowe</th>
                                    <th class="text-end">Duble</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($recentImports as $import)
                                    <tr>
                                        <td class="font-mono small text-nowrap">
                                            {{ $import->imported_at?->format('Y-m-d H:i') ?? '—' }}
                                            <div class="text-muted" style="font-size:.68rem;">{{ $import->original_filename }}</div>
                                        </td>
                                        <td class="small">
                                            {{ $import->company?->name }}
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
</x-app-layout>
