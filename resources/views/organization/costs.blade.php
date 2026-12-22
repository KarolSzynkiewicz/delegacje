<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Koszty działów">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('organization.index') }}" action="back">
                    Działy
                </x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <livewire:department-cost-rules />
</x-app-layout>
