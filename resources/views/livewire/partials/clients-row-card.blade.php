@php
    $initials = collect(preg_split('/\s+/u', trim((string) $client->name)) ?: [])
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
    if ($initials === '') {
        $initials = mb_strtoupper(mb_substr((string) $client->name, 0, 2));
    }

    $meta = collect([$client->short_name, $client->city])->filter()->implode(' · ');
    $contact = $client->primaryContact;
    $phone = $contact?->phone;
    $email = $contact?->email;
@endphp

<x-ui.card class="dt-card clients-card" wire:key="client-card-{{ $client->id }}">
    <div class="clients-card__head">
        <span class="clients-card__mark" aria-hidden="true">{{ $initials }}</span>
        <div class="clients-card__identity">
            <div class="dt-card__title">
                <a href="{{ route('clients.show', $client) }}" class="stretched-link">{{ $client->name }}</a>
            </div>
            @if($meta !== '')
                <div class="clients-card__meta">{{ $meta }}</div>
            @endif
            <div class="clients-card__badges">
                <x-ui.badge variant="{{ $client->type === \App\Enums\ClientType::ServiceProvider ? 'accent' : 'info' }}">
                    {{ $client->type?->shortLabel() ?? 'Klient' }}
                </x-ui.badge>
                @if(! $client->is_active)
                    <x-ui.badge variant="secondary">Nieaktywny</x-ui.badge>
                @endif
            </div>
        </div>
    </div>

    @if($client->nip)
        <div class="dt-card__row">
            <span class="dt-card__label">NIP</span>
            <span class="dt-card__value font-mono">{{ $client->nip }}</span>
        </div>
    @endif

    <div class="dt-card__row">
        <span class="dt-card__label">Kontakt</span>
        <span class="dt-card__value clients-card__contact">
            @if($contact)
                <span class="clients-card__contact-name">{{ $contact->name }}</span>
                @if($phone)
                    <a href="tel:{{ preg_replace('/\s+/', '', $phone) }}" class="clients-card__link font-mono">{{ $phone }}</a>
                @elseif($email)
                    <a href="mailto:{{ $email }}" class="clients-card__link">{{ $email }}</a>
                @endif
            @else
                {{ $client->contact_person ?? '—' }}
            @endif
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Ostatni</span>
        <span class="dt-card__value">
            @if($client->last_contact_at)
                <span class="font-mono">{{ \Carbon\Carbon::parse($client->last_contact_at)->format('d.m.Y') }}</span>
            @else
                <span class="text-muted">brak</span>
            @endif
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Follow-upy</span>
        <span class="dt-card__value">
            @if(($client->overdue_followups_count ?? 0) > 0)
                <x-ui.badge variant="danger">{{ $client->overdue_followups_count }} zaległe</x-ui.badge>
                @if(($client->due_followups_count ?? 0) > ($client->overdue_followups_count ?? 0))
                    <x-ui.badge variant="warning">{{ $client->due_followups_count }} w 3 dniach</x-ui.badge>
                @endif
            @elseif(($client->due_followups_count ?? 0) > 0)
                <x-ui.badge variant="warning">{{ $client->due_followups_count }} w 3 dniach</x-ui.badge>
            @else
                <span class="text-muted">—</span>
            @endif
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Projekty</span>
        <span class="dt-card__value font-mono">
            @if($client->canOwnProjects())
                {{ $client->projects_count }}
            @else
                <span class="text-muted">—</span>
            @endif
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Faktury</span>
        <span class="dt-card__value font-mono">
            <a href="{{ route('clients.show', $client) }}?tab=invoices" class="clients-card__link">
                {{ (int) ($client->invoices_count ?? 0) }}
            </a>
        </span>
    </div>

    <div class="dt-card__actions">
        <x-ui.button
            variant="ghost"
            href="{{ route('clients.edit', $client) }}"
            routeName="clients.edit"
            action="edit"
            class="btn-sm"
        >
            Edytuj
        </x-ui.button>
        <form
            action="{{ route('clients.destroy', $client) }}"
            method="POST"
            class="clients-card__form"
            onsubmit="return confirm({{ \Illuminate\Support\Js::from('Czy na pewno chcesz usunąć tego kontrahenta?') }})"
        >
            @csrf
            @method('DELETE')
            <x-ui.button
                variant="danger"
                type="submit"
                routeName="clients.destroy"
                action="delete"
                class="btn-sm"
            >
                Usuń
            </x-ui.button>
        </form>
    </div>
</x-ui.card>
