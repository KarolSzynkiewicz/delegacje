@props(['accommodation', 'checkDate' => null])

@php
    $checkDate = $checkDate ?? now();
    $coveringLease = $accommodation->leaseCoveringDate($checkDate);
    $currentCount = $accommodation->occupied_count ?? $accommodation->getPeakOccupancy($checkDate, $checkDate);
    $isFull = $currentCount >= $accommodation->capacity;
    $isOverfilled = $currentCount > $accommodation->capacity;
    $tenure = $accommodation->currentTenure($checkDate);
@endphp

<x-ui.card class="dt-card" wire:key="accommodation-card-{{ $accommodation->id }}">
    <div class="d-flex align-items-start gap-3 mb-2">
        <x-ui.avatar
            :image-url="$accommodation->image_path ? $accommodation->image_url : null"
            :alt="$accommodation->name"
            :initials="substr($accommodation->name, 0, 2)"
            size="48px"
            shape="rounded"
        />
        <div class="flex-grow-1 min-width-0">
            <div class="dt-card__title mb-0">
                <a href="{{ route('accommodations.show', $accommodation) }}" class="stretched-link">{{ $accommodation->name }}</a>
            </div>
            @if($accommodation->location?->city || $accommodation->location?->name)
                <div class="small text-muted text-truncate">
                    {{ $accommodation->location->name }}{{ $accommodation->location->city ? ' · '.$accommodation->location->city : '' }}
                </div>
            @elseif($accommodation->address)
                <div class="small text-muted text-truncate">{{ $accommodation->address }}</div>
            @endif
        </div>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Najem</span>
        <span class="dt-card__value">
            @if($tenure === 'rented')
                Najem
                @if($coveringLease?->end_date)
                    <span class="font-mono text-muted">do {{ $coveringLease->end_date->format('d.m.Y') }}</span>
                @endif
            @elseif($tenure === 'ended')
                Najem zakończony
            @else
                Własny
            @endif
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Pojemność</span>
        <span class="dt-card__value">
            <x-ui.fill-meter :value="$currentCount" :max="$accommodation->capacity" />
        </span>
    </div>

    <div class="dt-card__row">
        <span class="dt-card__label">Obłożenie</span>
        <span class="dt-card__value">
            @if($tenure === 'ended')
                <x-ui.badge variant="secondary">Poza użytkiem</x-ui.badge>
            @elseif($isOverfilled)
                <x-ui.badge variant="danger">Przepełnione</x-ui.badge>
            @elseif($isFull)
                <x-ui.badge variant="warning">Pełne</x-ui.badge>
            @else
                <x-ui.badge variant="success">Wolne</x-ui.badge>
            @endif
        </span>
    </div>

    <div class="dt-card__actions">
        <x-ui.button variant="ghost" href="{{ route('accommodations.edit', $accommodation) }}" class="btn-sm">
            <i class="bi bi-pencil"></i> Edytuj
        </x-ui.button>
    </div>
</x-ui.card>
