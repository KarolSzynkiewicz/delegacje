@props([
    'code' => null,
    'size' => 22,
])

@php
    $label = is_string($code) ? (\App\Models\BankAccount::bankCodeOptions()[$code] ?? null) : null;
    $px = max(12, (int) $size);
@endphp

@if($label && $code !== 'other')
    <img {{ $attributes->class('bank-mark flex-shrink-0') }}
         src="{{ asset("images/banks/{$code}.png") }}"
         alt="{{ $label }}" width="{{ $px }}" height="{{ $px }}"
         style="width: {{ $px }}px; height: {{ $px }}px; border-radius: 20%; outline: 1px solid var(--glass-border); outline-offset: -1px">
@else
    <span {{ $attributes->class('bank-bank-source__bank') }}>{{ $label ?? '—' }}</span>
@endif
