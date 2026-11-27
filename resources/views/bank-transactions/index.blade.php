<x-app-layout :fullWidth="true">
    <x-slot name="header">
        <x-ui.page-header title="Wyciągi bankowe">
            <x-slot name="right">
                <x-ui.button variant="primary" href="{{ route('bank-statements.import') }}" routeName="bank-statements.import">
                    <i class="bi bi-upload me-1"></i> Import MT940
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

    <livewire:bank-transactions-table />
</x-app-layout>
