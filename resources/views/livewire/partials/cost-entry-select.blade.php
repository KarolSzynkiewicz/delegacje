@if($canUpdate && ! $nested && ! $entry->payment_batch_id)
    <x-ui.input
        type="checkbox"
        :id="'cr-'.$layout.'-select-'.$id"
        name="selectedIds[]"
        :value="$id"
        class="form-check-compact form-check-table cr-select"
        wire:model.live="selectedIds"
        aria-label="Zaznacz do przelewu: {{ $entry->name }} ({{ $entry->paymentCode() }})"
    />
@endif
