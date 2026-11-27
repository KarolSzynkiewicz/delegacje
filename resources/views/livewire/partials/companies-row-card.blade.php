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
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">NIP</span>
        <span class="dt-card__value font-mono">{{ $company->nip ?: '—' }}</span>
    </div>

    @if($company->president_name)
        <div class="dt-card__row">
            <span class="dt-card__label">Prezes</span>
            <span class="dt-card__value">{{ $company->president_name }}</span>
        </div>
    @endif

    <div class="dt-card__row">
        <span class="dt-card__label">Założona</span>
        <span class="dt-card__value font-mono">{{ $company->founded_at?->format('d.m.Y') ?? '—' }}</span>
    </div>

    <div class="dt-card__actions">
        <x-ui.button variant="ghost" href="{{ route('companies.edit', $company) }}" class="btn-sm">
            <i class="bi bi-pencil"></i> Edytuj
        </x-ui.button>
    </div>
</x-ui.card>
