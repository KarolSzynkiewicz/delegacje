<x-app-layout :fullWidth="true">
    <x-slot name="header">
        <x-ui.page-header title="Studio dopasowań" />
    </x-slot>

    @include('finance-dashboard._switch', ['active' => 'matching'])

    <livewire:cost-match-studio />
</x-app-layout>
