@php
    $concernItems = $entry->concernItems();
    $canEdit = ($canUpdate ?? false) && ! ($readonly ?? false);
@endphp
@include('livewire.partials.concern-tags', [
    'items' => $concernItems,
    'canEdit' => $canEdit,
    'pickerFor' => $canEdit ? (string) $entry->id : null,
    'removeKind' => $canEdit ? 'cost' : null,
    'removeOwner' => $entry->id,
    'emptyLabel' => '+ tag',
])
@if($entry->mpkLabel())
    <div class="text-muted small">MPK: {{ $entry->mpkLabel() }}</div>
@endif
