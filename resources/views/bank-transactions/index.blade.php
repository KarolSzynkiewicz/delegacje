<x-app-layout :fullWidth="true">
    <x-slot name="header">
        <x-ui.page-header title="Wyciągi bankowe" />
    </x-slot>

    @if (session('success'))
        <x-ui.alert variant="success" dismissible class="mb-3">{{ session('success') }}</x-ui.alert>
    @endif
    @if (session('warning'))
        <x-ui.alert variant="warning" dismissible class="mb-3">{{ session('warning') }}</x-ui.alert>
    @endif

    <livewire:bank-transactions-table />
</x-app-layout>
