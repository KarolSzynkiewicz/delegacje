@if($canUpdate)
    <x-ui.input
        type="checkbox"
        :id="'bank-'.$layout.'-select-'.$id"
        name="selectedIds[]"
        :value="$id"
        class="form-check-compact form-check-table cr-select bank-select"
        wire:model.live="selectedIds"
        aria-label="Zaznacz operację: {{ $transaction->displayListPrimary(56) }}"
    />
@endif
