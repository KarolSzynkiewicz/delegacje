<button
    type="button"
    class="dcr-tile {{ $selectedCategory === $tile['code'] ? 'is-selected' : '' }}"
    wire:key="tile-{{ $tile['code'] }}"
    @if ($canUpdate)
        draggable="true"
        @dragstart.stop="start(@js($tile['code']), $event)"
        @dragend="end()"
        wire:click.stop="selectCategory(@js($tile['code']))"
    @else
        disabled
    @endif
>
    <span class="dcr-tile__group">{{ $tile['group'] }}</span>
    <span class="dcr-tile__label">{{ $tile['label'] }}</span>
</button>
