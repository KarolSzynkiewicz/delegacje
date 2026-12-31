@php
    $editing = $requestModel !== null;
    $routing = $routing ?? ['notices' => [], 'auto_approve' => false, 'error' => null];
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header :title="$editing ? 'Edycja wniosku urlopowego' : 'Wniosek o urlop'">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('mine.leave.index') }}" action="back">Powrót</x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="row g-4 justify-content-center">
        <div class="col-lg-7">
            <x-ui.card class="mb-3">
                <div class="d-flex flex-wrap gap-4">
                    <div>
                        <div class="small text-muted">Pozostało w {{ $leave['year'] }}</div>
                        <div class="fs-4 font-mono">{{ $leave['remaining'] }} dni</div>
                    </div>
                    <div>
                        <div class="small text-muted">Oczekujące</div>
                        <div class="fs-4 font-mono">{{ $leave['pending'] }} dni</div>
                    </div>
                    <div>
                        <div class="small text-muted">Wykorzystane</div>
                        <div class="fs-4 font-mono">{{ $leave['used'] }} dni</div>
                    </div>
                </div>
                <p class="small text-muted mb-0 mt-3">
                    Liczymy dni robocze (poniedziałek–piątek). Złożony wniosek rezerwuje saldo.
                    @if(! empty($routing['auto_approve']))
                        Wniosek CEO zatwierdza się automatycznie i od razu trafia do siatki.
                    @else
                        Urlop w siatce pojawia się dopiero po akceptacji.
                    @endif
                </p>
            </x-ui.card>

            @if(! $editing && ! empty($routing['error']))
                <x-ui.alert variant="danger" class="mb-3">{{ $routing['error'] }}</x-ui.alert>
            @elseif(! $editing && ! empty($routing['notices']))
                <x-ui.alert variant="warning" class="mb-3">{{ implode(' ', $routing['notices']) }}</x-ui.alert>
            @endif

            <x-ui.card>
                <form method="POST" action="{{ $editing ? route('mine.leave.update', $requestModel) : route('mine.leave.store') }}">
                    @csrf
                    @if($editing)
                        @method('PUT')
                    @endif

                    <div class="mb-3">
                        <label class="form-label" for="leave-type">Typ urlopu</label>
                        <select id="leave-type" name="type" class="form-select @error('type') is-invalid @enderror" required>
                            @foreach($types as $value => $label)
                                <option value="{{ $value }}" @selected(old('type', $requestModel?->type?->value ?? 'annual') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label" for="leave-start">Od</label>
                            <input id="leave-start" type="date" name="starts_on" class="form-control font-mono @error('starts_on') is-invalid @enderror"
                                   value="{{ old('starts_on', $requestModel?->starts_on?->toDateString()) }}" required>
                            @error('starts_on') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="leave-end">Do</label>
                            <input id="leave-end" type="date" name="ends_on" class="form-control font-mono @error('ends_on') is-invalid @enderror"
                                   value="{{ old('ends_on', $requestModel?->ends_on?->toDateString()) }}" required>
                            @error('ends_on') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="leave-notes">Uwagi (opcjonalnie)</label>
                        <textarea id="leave-notes" name="notes" rows="3" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $requestModel?->notes) }}</textarea>
                        @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <x-ui.button variant="primary" type="submit">
                        {{ $editing ? 'Zapisz zmiany' : 'Złóż wniosek' }}
                    </x-ui.button>
                </form>
            </x-ui.card>
        </div>
    </div>
</x-app-layout>
