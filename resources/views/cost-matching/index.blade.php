<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Dopasowania">
            <x-slot name="right">
                <x-ui.button variant="ghost" href="{{ route('bank-transactions.index') }}" routeName="bank-transactions.index">
                    <i class="bi bi-bank me-1"></i> Wyciągi
                </x-ui.button>
                <x-ui.button variant="ghost" href="{{ route('ksef-invoices.index') }}" routeName="ksef-invoices.index">
                    <i class="bi bi-file-earmark-text me-1"></i> KSeF
                </x-ui.button>
                <x-ui.button variant="ghost" href="{{ route('cost-registry.index') }}" routeName="cost-registry.index">
                    <i class="bi bi-receipt me-1"></i> Rejestr
                </x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <livewire:cost-matching-board />
</x-app-layout>
