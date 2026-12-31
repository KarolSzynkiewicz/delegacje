<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Wniosek urlopowy">
            <x-slot name="left">
                <x-ui.button variant="ghost" href="{{ route('mine.leave.index') }}" action="back">Powrót</x-ui.button>
            </x-slot>
            <x-slot name="right">
                <x-ui.badge :variant="$leaveRequest->status->badgeVariant()">{{ $leaveRequest->status->label() }}</x-ui.badge>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    @if(session('success'))
        <x-ui.alert variant="success" dismissible class="mb-4">{{ session('success') }}</x-ui.alert>
    @endif
    @if(session('warning'))
        <x-ui.alert variant="warning" dismissible class="mb-4">{{ session('warning') }}</x-ui.alert>
    @elseif($leaveRequest->routingNotices() !== [])
        <x-ui.alert variant="warning" class="mb-4">{{ implode(' ', $leaveRequest->routingNotices()) }}</x-ui.alert>
    @endif

    <div class="row g-4 justify-content-center">
        <div class="col-lg-7">
            <x-ui.card class="mb-3">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 text-muted">Termin</dt>
                    <dd class="col-sm-8 font-mono">{{ $leaveRequest->rangeLabel() }}</dd>
                    <dt class="col-sm-4 text-muted">Typ</dt>
                    <dd class="col-sm-8">{{ $leaveRequest->type->label() }}</dd>
                    <dt class="col-sm-4 text-muted">Dni robocze</dt>
                    <dd class="col-sm-8 font-mono">{{ $leaveRequest->days_count }}</dd>
                    <dt class="col-sm-4 text-muted">Zatwierdzający</dt>
                    <dd class="col-sm-8">{{ $leaveRequest->isPending() ? $leaveRequest->currentApproverNames() : ($leaveRequest->decidedBy?->name ?? '—') }}</dd>
                    @if($leaveRequest->notes)
                        <dt class="col-sm-4 text-muted">Uwagi</dt>
                        <dd class="col-sm-8">{{ $leaveRequest->notes }}</dd>
                    @endif
                    @if($leaveRequest->decision_note)
                        <dt class="col-sm-4 text-muted">Decyzja</dt>
                        <dd class="col-sm-8">{{ $leaveRequest->decision_note }}</dd>
                    @endif
                </dl>

                @if($leaveRequest->currentApproval)
                    <div class="mt-3">
                        <a href="{{ route('approval-requests.show', $leaveRequest->currentApproval) }}">
                            Karta zatwierdzenia w zadaniach
                        </a>
                    </div>
                @endif

                @if($leaveRequest->isPending() && $leaveRequest->isOwner(auth()->user()))
                    <div class="mt-3">
                        <x-ui.button variant="ghost" href="{{ route('mine.leave.edit', $leaveRequest) }}" class="btn-sm">
                            Zmień daty
                        </x-ui.button>
                    </div>
                @endif
            </x-ui.card>

            <x-ui.card>
                <h3 class="fs-6 fw-semibold mb-3">Historia</h3>
                <div class="profile-list">
                    @foreach($leaveRequest->events as $event)
                        <div class="profile-list__row">
                            <i class="bi bi-clock-history profile-list__icon"></i>
                            <div class="profile-list__body">
                                <div class="profile-list__title">{{ $event->note ?: $event->to_status->label() }}</div>
                                <div class="profile-list__meta">
                                    {{ $event->to_status->label() }}
                                    @if($event->actor) · {{ $event->actor->name }} @endif
                                    · {{ $event->created_at?->format('d.m.Y H:i') }}
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        </div>
    </div>
</x-app-layout>
