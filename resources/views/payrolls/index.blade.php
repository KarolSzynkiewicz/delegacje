<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Payroll">
            <x-slot name="right">
                <form action="{{ route('payrolls.recalculate-all') }}" method="POST" class="m-0">
                    @csrf
                    <button
                        type="submit"
                        class="btn btn-sm btn-outline-secondary"
                        onclick="return confirm('Czy na pewno chcesz przeliczyć wszystkie payrolle?');"
                    >
                        <i class="bi bi-arrow-clockwise me-1"></i>Przelicz Wszystkie
                    </button>
                </form>
                <x-ui.button
                    variant="ghost"
                    href="{{ route('payrolls.generate-batch') }}"
                    routeName="payrolls.generate-batch"
                    class="btn-sm"
                >
                    <i class="bi bi-people me-1"></i>Wygeneruj dla wszystkich
                </x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <livewire:payrolls-table />
</x-app-layout>
