@php
    $owner = $owner ?? $transaction;
    $items = $owner->concernItems();
    $pickerKey = $pickerKey ?? (string) ($owner->id ?? '');
    $canEdit = $canUpdate ?? false;
@endphp
@include('livewire.partials.concern-tags', [
    'items' => $items,
    'canEdit' => $canEdit,
    'pickerFor' => $canEdit ? $pickerKey : null,
    'removeKind' => $canEdit ? 'bank' : null,
    'removeOwner' => $pickerKey,
    'emptyLabel' => '+ tag',
])
