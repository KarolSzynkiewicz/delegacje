<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Konfiguracja systemu" />
    </x-slot>

    <div class="d-flex flex-column gap-4">
        @if(auth()->user()?->hasPermission('organization.view'))
            <section>
                <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-3">
                    <div>
                        <h2 class="fs-6 fw-semibold mb-1">Konfigurator działów</h2>
                        <p class="small text-muted mb-0">CEO, struktura działów, kierownicy i pracownicy.</p>
                    </div>
                    <a href="{{ route('organization.costs') }}" class="btn btn-sm btn-outline-secondary">Koszty działów</a>
                </div>
                <livewire:organization-chart />
            </section>
        @endif

        <livewire:office-leave-policy-settings />

        <x-ui.card label="Integracja AI">
            <p class="text-muted mb-4">
                Klucz API dostawcy modelu językowego. Aplikacja rozmawia z modelem przez wspólny
                interfejs (<code>LlmClient</code>), więc zmiana dostawcy to wybór z listy poniżej —
                bez zmian w kodzie. Klucz zapisujemy zaszyfrowany i nigdy nie pokazujemy w całości.
            </p>

            <div class="border rounded p-3 mb-0 bg-primary bg-opacity-10">
                <h5 class="mb-3">
                    <i class="bi bi-robot text-primary"></i>
                    Dostawca modelu językowego
                </h5>
                <livewire:llm-provider-settings wire:key="llm-provider-settings" />
            </div>
        </x-ui.card>
    </div>
</x-app-layout>
