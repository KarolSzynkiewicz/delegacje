<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="{{ $transaction->displayTitle() }}">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('bank-transactions.index', ['period' => $transaction->value_date->format('Y-m')]) }}" action="back">
                    Wyciągi
                </x-ui.button>
            </x-slot>
            <x-slot name="right">
                <x-ui.badge variant="{{ $transaction->sideBadgeVariant() }}">{{ $transaction->sideLabel() }}</x-ui.badge>
                @if($transaction->isDebit())
                    <x-ui.button variant="primary" href="{{ route('cost-matching.index', ['tx' => $transaction->id, 'company' => $transaction->company_id]) }}" routeName="cost-matching.index">
                        <i class="bi bi-link-45deg me-1"></i> Dopasuj
                    </x-ui.button>
                @endif
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    @include('bank-transactions.partials.detail', ['transaction' => $transaction, 'matching' => $matching])
</x-app-layout>
