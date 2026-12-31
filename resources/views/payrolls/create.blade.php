<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Wygeneruj Payroll">
            <x-slot name="left">
                <x-ui.button 
                    variant="ghost" 
                    href="{{ route('payrolls.index') }}"
                    action="back"
                >
                    Powrót
                </x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <x-ui.card label="Wygeneruj Payroll">
                <x-ui.alert variant="info" class="mb-4">
                    <strong>Uwaga:</strong> Payroll zostanie wygenerowany na podstawie TimeLogów i EmployeeRate z wybranego okresu.
                    Wygenerowany payroll jest snapshotem i nie będzie automatycznie aktualizowany.
                </x-ui.alert>

                <form method="POST" action="{{ route('payrolls.store') }}">
                    @csrf

                    <div class="mb-3">
                        <x-ui.input 
                            type="select" 
                            name="employee_id" 
                            id="employee_id"
                            label="Pracownik"
                            required="true"
                        >
                            <option value="">Wybierz pracownika</option>
                            @foreach($employees as $employee)
                                <option value="{{ $employee->id }}" {{ old('employee_id') == $employee->id ? 'selected' : '' }}>
                                    {{ $employee->full_name }} ({{ $employee->email }})
                                </option>
                            @endforeach
                        </x-ui.input>
                    </div>

                    <div class="mb-3">
                        <x-ui.input
                            type="month"
                            name="month"
                            id="month"
                            label="Miesiąc"
                            value="{{ old('month', now()->startOfMonth()->subMonth()->format('Y-m')) }}"
                            required="true"
                        />
                        <div class="form-text">Payroll obejmie pełny miesiąc: od 1. do ostatniego dnia.</div>
                    </div>

                    <div class="mb-4">
                        <x-ui.input 
                            type="textarea" 
                            name="notes" 
                            id="notes"
                            label="Notatki"
                            value="{{ old('notes') }}"
                            rows="4"
                        />
                    </div>

                    <div class="d-flex justify-content-between align-items-center">
                        <x-ui.button 
                            variant="primary" 
                            type="submit"
                            action="save"
                        >
                            Wygeneruj Payroll
                        </x-ui.button>
                        <x-ui.button 
                            variant="ghost" 
                            href="{{ route('payrolls.index') }}"
                            action="cancel"
                        >
                            Anuluj
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>
    </div>
</x-app-layout>
