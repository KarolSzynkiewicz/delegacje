@php
    $items = $items ?? [];
    $canEdit = $canEdit ?? false;
    $pickerFor = $pickerFor ?? null;
    $removeKind = $removeKind ?? null;
    $removeOwner = $removeOwner ?? $pickerFor;
    $emptyLabel = $emptyLabel ?? '+ tag';
    $openPicker = $openPicker ?? 'openConcernablePicker';
@endphp
<div class="concern-tags">
    @foreach($items as $item)
        @php
            $hash = \App\Support\ConcernTags::hashtag($item['label'] ?? '');
            $type = $item['type'] ?? null;
            $id = isset($item['id']) ? (int) $item['id'] : null;
        @endphp
        @if($hash)
            <span class="concern-tag">
                @if(! empty($item['url']))
                    <a href="{{ $item['url'] }}" class="concern-tag__link" data-tip="{{ $item['label'] }}">{{ $hash }}</a>
                @else
                    <span class="concern-tag__link" data-tip="{{ $item['label'] }}">{{ $hash }}</span>
                @endif
                @if($canEdit && $removeKind && $type && $id)
                    <button
                        type="button"
                        class="concern-tag__x"
                        @if($removeKind === 'bank')
                            wire:click="removeConcernTag(@js((string) $removeOwner), @js((string) $type), {{ $id }})"
                        @elseif($removeKind === 'cost')
                            wire:click="removeConcernTag({{ (int) $removeOwner }}, @js((string) $type), {{ $id }})"
                        @else
                            wire:click="removeConcernTag(@js((string) $type), {{ $id }})"
                        @endif
                        wire:loading.attr="disabled"
                        aria-label="Usuń tag {{ $item['label'] }}"
                    >&times;</button>
                @endif
            </span>
        @endif
    @endforeach
    @if($canEdit && $pickerFor !== null)
        <button
            type="button"
            class="concern-tag concern-tag--add"
            @if($openPicker === 'openConcernablePickerDetail')
                wire:click="openConcernablePicker"
            @else
                wire:click="openConcernablePicker(@js((string) $pickerFor))"
            @endif
            data-tip="Dodaj tag"
        >{{ $items === [] ? $emptyLabel : '+' }}</button>
    @elseif($items === [] && ! $canEdit)
        <span class="text-muted small">—</span>
    @endif
</div>
