@php
    $taxonomyColumns = [];
    foreach ($categoryGroupOptions as $groupKey => $groupLabel) {
        $taxonomyColumns[] = [
            'key' => $groupKey,
            'label' => $groupLabel,
            'leaves' => \App\Support\CostTaxonomy::leavesForGroup($groupKey),
        ];
    }
@endphp

@teleport('body')
    <div
        class="cr-cat-picker-backdrop"
        data-bank-picker="category"
        data-bank-owner="{{ $bankPickerOwner ?? '' }}"
        hidden
        wire:ignore
        wire:key="bank-cat-picker-static"
    >
        <div
            class="cr-cat-picker-panel"
            role="dialog"
            aria-modal="true"
            aria-label="Kategoria kosztu"
            @click.stop
        >
            <div class="cr-cat-picker-head">
                <div class="cr-cat-picker-head__title">
                    <span class="cr-cat-picker-head__icon" aria-hidden="true">
                        <i class="bi bi-tags"></i>
                    </span>
                    <div>
                        <h6 class="mb-0" data-bank-picker-title>Kategoria kosztu</h6>
                        <div class="cr-cat-picker-head__hint" data-bank-picker-hint>Klasyfikacja przelewu bankowego</div>
                    </div>
                </div>
                <button
                    type="button"
                    class="btn-close btn-close-white flex-shrink-0 mt-1"
                    aria-label="Zamknij"
                    data-bank-picker-close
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
                                        class="cr-cat-picker-leaf"
                                        data-cat-leaf="{{ $code }}"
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
