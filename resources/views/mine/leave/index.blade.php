<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Moje urlopy">
            <x-slot name="right">
                <div class="d-flex gap-2 flex-wrap">
                    <x-ui.button variant="ghost" href="{{ route('profile.edit') }}" class="btn-sm">Konto</x-ui.button>
                    @if($profile)
                        <x-ui.button variant="primary" href="{{ route('mine.leave.create') }}" class="btn-sm" action="create">
                            Wnioskuj o urlop
                        </x-ui.button>
                    @endif
                </div>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    @if(session('success'))
        <x-ui.alert variant="success" dismissible class="mb-4">{{ session('success') }}</x-ui.alert>
    @endif
    @if(session('error'))
        <x-ui.alert variant="danger" dismissible class="mb-4">{{ session('error') }}</x-ui.alert>
    @endif

    @if(! $profile)
        <x-ui.card>
            <p class="mb-0 text-muted">Nie masz profilu biurowego — bez niego nie złożysz wniosku o urlop.</p>
        </x-ui.card>
    @else
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <x-ui.card>
                    <div class="small text-muted">Pozostało</div>
                    <div class="fs-4 font-mono">{{ $leave['remaining'] }} <span class="fs-6">dni</span></div>
                </x-ui.card>
            </div>
            <div class="col-md-3">
                <x-ui.card>
                    <div class="small text-muted">Oczekujące</div>
                    <div class="fs-4 font-mono">{{ $leave['pending'] }} <span class="fs-6">dni</span></div>
                </x-ui.card>
            </div>
            <div class="col-md-3">
                <x-ui.card>
                    <div class="small text-muted">Wykorzystane</div>
                    <div class="fs-4 font-mono">{{ $leave['used'] }} <span class="fs-6">dni</span></div>
                </x-ui.card>
            </div>
            <div class="col-md-3">
                <x-ui.card>
                    <div class="small text-muted">Wymiar + korekty</div>
                    <div class="fs-4 font-mono">{{ $leave['available'] }} <span class="fs-6">dni</span></div>
                </x-ui.card>
            </div>
        </div>

        <x-ui.card>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Termin</th>
                            <th>Typ</th>
                            <th class="text-end font-mono">Dni</th>
                            <th>Status</th>
                            <th>Zatwierdzający</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($requests as $row)
                            <tr>
                                <td class="font-mono">{{ $row->rangeLabel() }}</td>
                                <td>{{ $row->type->label() }}</td>
                                <td class="text-end font-mono">{{ $row->days_count }}</td>
                                <td>
                                    <x-ui.badge :variant="$row->status->badgeVariant()">{{ $row->status->label() }}</x-ui.badge>
                                </td>
                                <td>{{ $row->isPending() ? $row->currentApproverNames() : '—' }}</td>
                                <td class="text-end">
                                    <a href="{{ route('mine.leave.show', $row) }}" class="btn btn-sm btn-outline-secondary">Szczegóły</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-muted">Nie masz jeszcze wniosków urlopowych.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if(method_exists($requests, 'links'))
                <div class="mt-3">{{ $requests->links() }}</div>
            @endif
        </x-ui.card>
    @endif
</x-app-layout>
