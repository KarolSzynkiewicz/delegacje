<x-app-layout :fullWidth="true">
    <x-slot name="header">
        <x-ui.page-header title="Koszty">
            <x-slot name="right">
                <div class="d-flex flex-wrap gap-2">
                    <x-ui.button
                        variant="ghost"
                        href="{{ route('ksef-invoices.index') }}"
                        routeName="ksef-invoices.index"
                    >
                        <i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>Faktury KSeF
                    </x-ui.button>
                    <x-ui.button
                        variant="ghost"
                        href="{{ route('bank-transactions.index') }}"
                        routeName="bank-transactions.index"
                    >
                        <i class="bi bi-bank me-1" aria-hidden="true"></i>Wyciągi bankowe
                    </x-ui.button>
                    <x-ui.button
                        variant="ghost"
                        href="{{ route('cost-matching.index') }}"
                        routeName="cost-matching.index"
                    >
                        <i class="bi bi-link-45deg me-1" aria-hidden="true"></i>Dopasowania
                    </x-ui.button>
                    <x-ui.button
                        variant="ghost"
                        href="{{ route('fixed-costs.tab.templates') }}"
                        routeName="fixed-costs.tab.templates"
                    >
                        <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Szablony cykliczne
                    </x-ui.button>
                </div>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    @if (session('success'))
        <x-ui.alert variant="success" dismissible class="mb-3">{{ session('success') }}</x-ui.alert>
    @endif

    <livewire:cost-registry-table />
</x-app-layout>
