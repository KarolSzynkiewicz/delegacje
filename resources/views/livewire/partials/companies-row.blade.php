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

<tr wire:key="company-{{ $company->id }}">
    <td class="companies-table__mark">
        <span class="companies-table__mark-chip" aria-hidden="true">{{ $initials }}</span>
    </td>
    <td class="companies-table__cell companies-table__cell--main">
        <a
            href="{{ route('companies.show', $company) }}"
            class="table-link fw-semibold companies-table__truncate"
            title="{{ $company->name }}"
        >
            {{ $company->name }}
        </a>
        @if($company->president_name)
            <div class="small text-muted companies-table__truncate" title="{{ $company->president_name }}">
                {{ $company->president_name }}
            </div>
        @endif
    </td>
    <td class="companies-table__cell">
        <span class="font-mono small companies-table__truncate" title="{{ $company->nip }}">{{ $company->nip ?: '—' }}</span>
    </td>
    <td class="companies-table__cell d-none d-md-table-cell">
        <span class="companies-table__truncate" title="{{ $company->city ?? '' }}">{{ $company->city ?: '—' }}</span>
    </td>
    <td class="companies-table__cell">
        <x-ui.badge :variant="$isActive ? 'success' : 'secondary'" :title="$activityHint">
            {{ $isActive ? 'Aktywna' : 'Nieaktywna' }}
        </x-ui.badge>
        @if($activityHint !== '')
            <div class="small text-muted font-mono mt-1">{{ $activityHint }}</div>
        @endif
    </td>
    <td class="companies-table__cell">
        <a href="{{ route('companies.show', ['company' => $company, 'tab' => 'ksef']) }}" class="text-decoration-none">
            <x-ui.badge :variant="$ksefVariant">{{ $ksefLabel }}</x-ui.badge>
        </a>
    </td>
    <td class="text-end companies-table__cell">
        <a
            href="{{ route('companies.show', ['company' => $company, 'tab' => 'bank']) }}"
            class="table-link font-mono fw-semibold"
            title="Aktywne rachunki bankowe"
        >
            {{ $accounts }}
        </a>
    </td>
    <td class="text-end companies-table__actions">
        <x-ui.button variant="ghost" href="{{ route('companies.edit', $company) }}" class="btn-sm" title="Edytuj">
            <i class="bi bi-pencil"></i>
        </x-ui.button>
    </td>
</tr>
