<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Działy">
            <x-slot name="right">
                <x-ui.button variant="secondary" href="{{ route('organization.costs') }}">
                    Koszty działów
                </x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <livewire:organization-chart />
</x-app-layout>
