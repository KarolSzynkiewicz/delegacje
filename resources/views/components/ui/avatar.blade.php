@props([
    'imageUrl' => null,
    'alt' => '',
    'initials' => '',
    'size' => '50px',
    'shape' => 'circle', // circle, square, rounded
    'border' => true,
])

@php
    $sizeValue = is_numeric($size) ? $size . 'px' : $size;
    $shapeClass = match($shape) {
        'circle' => 'rounded-circle',
        'square' => 'rounded-0',
        'rounded' => 'rounded',
        default => 'rounded-circle'
    };
    $borderClass = $border ? 'border border-2' : '';
@endphp

@php
    $boxStyle = "width: {$sizeValue}; height: {$sizeValue}; min-width: {$sizeValue}; min-height: {$sizeValue}; flex-shrink: 0; aspect-ratio: 1 / 1;";
@endphp

@if($imageUrl)
    <img src="{{ $imageUrl }}"
         alt="{{ $alt }}"
         class="avatar-ui avatar-ui--image {{ $shapeClass }} {{ $borderClass }}"
         style="{{ $boxStyle }} object-fit: cover;"
    >
@else
    <div class="avatar-ui {{ $shapeClass }} {{ $borderClass }}"
         style="{{ $boxStyle }}"
    >
        <span>{{ $initials }}</span>
    </div>
@endif
