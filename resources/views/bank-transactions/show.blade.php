<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Szczegóły operacji">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('bank-transactions.index', ['period' => $transaction->value_date->format('Y-m')]) }}" action="back">
                    Wyciągi
                </x-ui.button>
            </x-slot>
            <x-slot name="right">
                @php
                    $detailCostLink = $transaction->costLinks
                        ->filter(fn ($link) => $link->cost_entry_id
                            && $link->costEntry
                            && $link->status !== \App\Models\CostLink::STATUS_REJECTED)
                        ->sortBy(fn ($link) => $link->status === \App\Models\CostLink::STATUS_CONFIRMED ? 0 : 1)
                        ->first();
                    $costHref = $detailCostLink?->costEntry?->sourceUrl();
                @endphp
                @if($detailCostLink && $costHref)
                    <x-ui.button variant="primary" href="{{ $costHref }}">
                        <i class="bi bi-journal-text me-1"></i>
                        {{ \Illuminate\Support\Str::limit($detailCostLink->costEntry->name, 32) }}
                    </x-ui.button>
                @elseif($detailCostLink)
                    <button
                        type="button"
                        class="btn btn-primary"
                        x-on:click="$dispatch('bank-link-preview', { id: {{ $detailCostLink->id }}, axis: 'cost' })"
                    >
                        <i class="bi bi-journal-text me-1"></i>
                        {{ \Illuminate\Support\Str::limit($detailCostLink->costEntry->name, 32) }}
                    </button>
                @endif
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="mx-auto" style="max-width: min(75vw, 72rem)">
        @include('bank-transactions.partials.detail', ['transaction' => $transaction, 'matching' => $matching])
    </div>
    <livewire:bank-link-preview />
</x-app-layout>
