@props([
    'code' => null,
    'size' => 22,
])

@php
    $label = is_string($code) && $code !== ''
        ? (\App\Models\BankAccount::bankCodeOptions()[$code] ?? null)
        : null;
    $px = max(12, (int) $size);
    $known = $label && $code !== 'other';
@endphp

@if($known)
    <img {{ $attributes->class('bank-mark flex-shrink-0') }}
         src="{{ asset("images/banks/{$code}.png") }}"
         alt="{{ $label }}" width="{{ $px }}" height="{{ $px }}"
         style="width: {{ $px }}px; height: {{ $px }}px; border-radius: 20%; outline: 1px solid var(--glass-border); outline-offset: -1px">
@else
    <span {{ $attributes->class('bank-mark bank-mark--other flex-shrink-0') }}
          aria-label="{{ $label ?: 'Inny bank' }}"
          style="width: {{ $px }}px; height: {{ $px }}px">
        <i class="bi bi-bank" aria-hidden="true"></i>
    </span>
@endif
