<x-app-layout :fullWidth="true">
    <x-slot name="header">
        <x-ui.page-header title="Faktury KSeF" />
    </x-slot>

    <livewire:ksef-invoices-table />
</x-app-layout>
