@props(['company'])

@php
    $initials = collect(preg_split('/\s+/', trim((string) $company->name)) ?: [])
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
    if ($initials === '') {
        $initials = mb_strtoupper(mb_substr((string) $company->name, 0, 2));
    }

    $isActive = $company->isActiveOn(now());
    $activityHint = collect([
        $company->active_from?->format('d.m.Y'),
        $company->active_until?->format('d.m.Y') ?? 'nadal',
    ])->filter()->implode(' – ');

    $credential = $company->ksefCredential;
    if (! $company->requiresKsef()) {
        $ksefLabel = 'Poza KSeF';
        $ksefVariant = 'secondary';
    } elseif ($credential === null) {
        $ksefLabel = 'Brak';
        $ksefVariant = 'warning';
    } else {
        $ksefLabel = $credential->statusLabel();
        $ksefVariant = $credential->statusBadgeVariant();
    }

    $accounts = (int) ($company->bank_accounts_count ?? 0);
@endphp

<x-ui.card class="dt-card" wire:key="company-card-{{ $company->id }}">
    <div class="d-flex align-items-start gap-3 mb-2">
        <span class="companies-table__mark-chip" aria-hidden="true">{{ $initials }}</span>
        <div class="flex-grow-1 min-width-0">
            <div class="dt-card__title mb-0">
                <a href="{{ route('companies.show', $company) }}" class="stretched-link">{{ $company->name }}</a>
            </div>
            @if($company->city)
                <div class="small text-muted text-truncate">{{ $company->city }}</div>
            @endif
        </div>
        <x-ui.badge :variant="$isActive ? 'success' : 'secondary'">
            {{ $isActive ? 'Aktywna' : 'Nieaktywna' }}
        </x-ui.badge>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">NIP</span>
        <span class="dt-card__value font-mono">{{ $company->nip ?: '—' }}</span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">KSeF</span>
        <span class="dt-card__value">
            <x-ui.badge :variant="$ksefVariant">{{ $ksefLabel }}</x-ui.badge>
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Rachunki</span>
        <span class="dt-card__value font-mono">{{ $accounts }}</span>
    </div>

    @if($activityHint !== '')
        <div class="dt-card__row">
            <span class="dt-card__label">Okres</span>
            <span class="dt-card__value font-mono">{{ $activityHint }}</span>
        </div>
    @endif

    <div class="dt-card__actions">
        <x-ui.button variant="ghost" href="{{ route('companies.edit', $company) }}" class="btn-sm">
            <i class="bi bi-pencil"></i> Edytuj
        </x-ui.button>
    </div>
</x-ui.card>
