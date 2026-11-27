@php
    $pickerSelected = null;
    if ($categoryPickerFor === 'draft') {
        $pickerSelected = $draft['category'] ?? null;
    } elseif (is_string($categoryPickerFor) && ctype_digit($categoryPickerFor)) {
        $pickerSelected = $rows[(int) $categoryPickerFor]['category'] ?? null;
    }

    $taxonomyColumns = [];
    foreach ($categoryGroupOptions as $groupKey => $groupLabel) {
        $taxonomyColumns[] = [
            'key' => $groupKey,
            'label' => $groupLabel,
            'leaves' => \App\Support\CostTaxonomy::leavesForGroup($groupKey),
        ];
    }
@endphp

{{-- @if musi być NA ZEWNĄTRZ @teleport (patrz ground-transfer-slot / task-quick-edit). --}}
@if($categoryPickerFor !== null)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="cr-cat-picker-{{ $categoryPickerFor }}"
            wire:click="closeCategoryPicker"
            x-data
            x-on:keydown.escape.window="$wire.closeCategoryPicker()"
        >
            <div
                class="cr-cat-picker-panel"
                role="dialog"
                aria-modal="true"
                aria-label="Wybierz kategorię kosztu"
                @click.stop
            >
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true">
                            <i class="bi bi-tags"></i>
                        </span>
                        <div>
                            <h6 class="mb-0">Kategoria kosztu</h6>
                            <div class="cr-cat-picker-head__hint">Wybierz grupę i podkategorię</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn-close btn-close-white flex-shrink-0 mt-1"
                        aria-label="Zamknij"
                        wire:click="closeCategoryPicker"
                    ></button>
                </div>

                <div class="cr-cat-picker-body">
                    <div class="cr-cat-picker-grid">
                        @foreach($taxonomyColumns as $column)
                            <div class="cr-cat-picker-col">
                                <div class="cr-cat-picker-col__title">{{ $column['label'] }}</div>
                                <div class="cr-cat-picker-col__leaves">
                                    @foreach($column['leaves'] as $code => $label)
                                        <button
                                            type="button"
                                            class="cr-cat-picker-leaf {{ $pickerSelected === $code ? 'cr-cat-picker-leaf--on' : '' }}"
                                            wire:click="pickCategory(@js($code))"
                                        >
                                            {{ $label }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    @endteleport
@endif
