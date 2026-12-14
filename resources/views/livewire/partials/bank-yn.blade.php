@props([
    'model',
    'value' => '',
    'label',
    'yes' => 'Tak',
    'no' => 'Nie',
])

<div class="bank-yn" role="group" aria-label="{{ $label }}">
    <span class="bank-yn__label">{{ $label }}</span>
    <div class="bank-yn__opts">
        <button type="button" class="bank-yn__opt {{ $value === '' ? 'is-on' : '' }}" wire:click="$set('{{ $model }}', '')">Wszystkie</button>
        <button type="button" class="bank-yn__opt {{ $value === 'yes' ? 'is-on' : '' }}" wire:click="$set('{{ $model }}', 'yes')">{{ $yes }}</button>
        <button type="button" class="bank-yn__opt {{ $value === 'no' ? 'is-on' : '' }}" wire:click="$set('{{ $model }}', 'no')">{{ $no }}</button>
    </div>
</div>
