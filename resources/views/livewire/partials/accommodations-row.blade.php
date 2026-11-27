@props(['accommodation', 'checkDate' => null])

@php
    $checkDate = $checkDate ?? now();
    $coveringLease = $accommodation->leaseCoveringDate($checkDate);
    $currentCount = $accommodation->occupied_count ?? $accommodation->getPeakOccupancy($checkDate, $checkDate);
    $isFull = $currentCount >= $accommodation->capacity;
    $isOverfilled = $currentCount > $accommodation->capacity;
    $tenure = $accommodation->currentTenure($checkDate);
    $locationLabel = $accommodation->location?->name
        ?? ($accommodation->address ?: null);
    $locationCity = $accommodation->location?->city;
@endphp

<tr wire:key="accommodation-{{ $accommodation->id }}">
    <td class="accommodations-table__photo">
        <x-ui.avatar
            :image-url="$accommodation->image_path ? $accommodation->image_url : null"
            :alt="$accommodation->name"
            :initials="substr($accommodation->name, 0, 2)"
            size="40px"
            shape="rounded"
        />
    </td>
    <td class="accommodations-table__cell accommodations-table__cell--main">
        <a
            href="{{ route('accommodations.show', $accommodation) }}"
            class="table-link fw-semibold accommodations-table__truncate"
            title="{{ $accommodation->name }}"
        >
            {{ $accommodation->name }}
        </a>
        @if($accommodation->hasCoordinates())
            <div class="small text-muted accommodations-table__truncate">
                <i class="bi bi-geo-alt"></i>
                {{ number_format((float) $accommodation->latitude, 4) }}, {{ number_format((float) $accommodation->longitude, 4) }}
            </div>
        @endif
    </td>
    <td class="accommodations-table__cell accommodations-table__cell--location">
        @if($locationLabel)
            @if($accommodation->location)
                <a href="{{ route('locations.show', $accommodation->location) }}" class="table-link table-link--muted accommodations-table__truncate" title="{{ $locationLabel }}">
                    {{ $locationLabel }}
                </a>
            @else
                <span class="accommodations-table__truncate text-muted small" title="{{ $locationLabel }}">{{ $locationLabel }}</span>
            @endif
            @if($locationCity)
                <div class="small text-muted accommodations-table__truncate">{{ $locationCity }}</div>
            @endif
        @else
            <span class="text-muted">—</span>
        @endif
    </td>
    <td>
        @if($tenure === 'rented')
            <x-ui.badge variant="info">Najem</x-ui.badge>
            @if($coveringLease?->end_date)
                <div class="small text-muted font-mono mt-1">do {{ $coveringLease->end_date->format('d.m.Y') }}</div>
            @endif
        @elseif($tenure === 'ended')
            <x-ui.badge variant="warning">Zakończony</x-ui.badge>
        @else
            <x-ui.badge variant="secondary">Własny</x-ui.badge>
        @endif
    </td>
    <td>
        <x-ui.fill-meter :value="$currentCount" :max="$accommodation->capacity" />
    </td>
    <td>
        @if($tenure === 'ended')
            <x-ui.badge variant="secondary">Poza użytkiem</x-ui.badge>
        @elseif($isOverfilled)
            <x-ui.badge variant="danger">Przepełnione</x-ui.badge>
        @elseif($isFull)
            <x-ui.badge variant="warning">Pełne</x-ui.badge>
        @else
            <x-ui.badge variant="success">Wolne</x-ui.badge>
        @endif
    </td>
    <td class="text-end accommodations-table__actions">
        <x-ui.button variant="ghost" href="{{ route('accommodations.edit', $accommodation) }}" class="btn-sm" title="Edytuj">
            <i class="bi bi-pencil"></i>
        </x-ui.button>
    </td>
</tr>
