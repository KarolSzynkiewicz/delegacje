@php
    $pending = $pending ?? null;
    $previewReady = $previewReady ?? false;
    $needsCompany = ! $previewReady && is_array($pending) && ! empty($pending['accounts']);
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Import wyciągu">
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
    @if (session('error'))
        <x-ui.alert variant="danger" dismissible class="mb-3">{{ session('error') }}</x-ui.alert>
    @endif
    <x-ui.errors />
    @if(! empty($pending['account_notice']))
        <x-ui.alert variant="warning" class="mb-3">{{ $pending['account_notice'] }}</x-ui.alert>
    @endif

    <div class="row g-3">
        @if($previewReady)
            <div class="col-12">
                <livewire:bank-statement-import-preview />
            </div>
        @endif
        @unless($previewReady)
        <div class="col-lg-6">
            <x-ui.card label="Plik wyciągu" reveal>
                @if($needsCompany)
                    <p class="small text-muted mb-3">
                        Plik <strong>{{ $pending['filename'] ?? 'wyciąg' }}</strong> został odczytany.
                        Wybierz spółkę — system <strong>utworzy nowy rachunek</strong> na podstawie numeru z pliku.
                    </p>

                    <div class="mb-3 p-3 rounded-3" style="border:1px solid var(--glass-border); background: rgba(255,255,255,0.03);">
                        <div class="small text-muted mb-2">Rachunki w pliku</div>
                        <ul class="list-unstyled mb-0 small">
                            @foreach($pending['accounts'] as $row)
                                <li class="mb-2">
                                    <span class="font-mono">{{ $row['account_identification'] }}</span>
                                    <span class="text-muted">· {{ $row['currency'] }} · {{ $row['transaction_count'] }} op.</span>
                                    @if($row['matched'])
                                        <div class="text-success" style="font-size:.72rem;">
                                            Już w systemie: {{ $row['company_name'] }} ({{ $row['bank_label'] }})
                                        </div>
                                    @else
                                        <div class="text-warning" style="font-size:.72rem;">
                                            Brak w systemie — zostanie utworzony nowy rachunek dla wybranej spółki.
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <form method="POST" action="{{ route('bank-statements.store') }}">
                        @csrf
                        @if(! empty($pending['intended_account_id']))
                            <input type="hidden" name="intended_account_id" value="{{ $pending['intended_account_id'] }}">
                        @endif
                        <div class="mb-3">
                            <label class="form-label" for="company_id">Spółka <span class="text-danger">*</span></label>
                            <select name="company_id" id="company_id" class="form-select @error('company_id') is-invalid @enderror" required>
                                <option value="">— wybierz spółkę —</option>
                                @foreach($companies as $company)
                                    <option value="{{ $company->id }}" @selected((string) old('company_id', $selectedCompanyId) === (string) $company->id)>
                                        {{ $company->name }}@if($company->nip) · {{ $company->nip }}@endif
                                    </option>
                                @endforeach
                            </select>
                            @error('company_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <x-ui.button variant="primary" type="submit" action="save">
                                <i class="bi bi-plus-circle me-1"></i> Utwórz rachunek i importuj
                            </x-ui.button>
                            <button type="submit" name="cancel_pending" value="1" class="btn btn-sm btn-outline-secondary">
                                Anuluj
                            </button>
                        </div>
                    </form>
                @else
                    <p class="small text-muted mb-3">
                        Wgraj <strong>.sta / .mt940</strong>, <strong>.csv</strong> (BPN / Qonto / SG)
                        albo <strong>.pdf</strong> (Credit Agricole / mBank / Qonto / BPN / SG / Wise / BNP Paribas / Revolut / GOonline Biznes).
                        PDF często ma bogatszy opis niż MT940 (kontrahent, tytuł, miejsce karty).
                        Uszkodzone / zaszyfrowane PDF (SG, BNP) odczytamy przez Ghostscript.
                        CSV bez nagłówka rachunku — import z listy rachunku (Impek).
                    </p>
                    @if($intendedAccount)
                        <p class="small mb-3">Import z listy przy rachunku <strong>{{ $intendedAccount->shortLabel() }}</strong>. Zapis i tak pójdzie na numer z pliku (gdy go zawiera).</p>
                    @endif

                    <form method="POST" action="{{ route('bank-statements.store') }}" enctype="multipart/form-data">
                        @csrf
                        @if($intendedAccount)
                            <input type="hidden" name="intended_account_id" value="{{ $intendedAccount->id }}">
                        @endif

                        <div class="mb-3">
                            <label class="form-label" for="mt940_file">Plik wyciągu <span class="text-danger">*</span></label>
                            <input type="file" name="mt940_file" id="mt940_file" accept=".sta,.mt940,.txt,.swi,.940,.csv,.pdf"
                                   class="form-control @error('mt940_file') is-invalid @enderror" required>
                            @error('mt940_file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="d-flex gap-2">
                            <x-ui.button variant="primary" type="submit" action="save">
                                <i class="bi bi-upload me-1"></i> Wczytaj plik
                            </x-ui.button>
                            <x-ui.button variant="ghost" href="{{ route('bank-transactions.index') }}" action="cancel">Anuluj</x-ui.button>
                        </div>
                    </form>
                @endif
            </x-ui.card>
        </div>
        @endunless

        <div class="{{ $previewReady ? 'col-12' : 'col-lg-6' }}">
            <x-ui.card label="Ostatnie importy" reveal>
                @if($recentImports->isEmpty())
                    <x-ui.empty-state icon="clock-history" message="Brak importów — wgraj pierwszy wyciąg (MT940 / CSV)." />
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
