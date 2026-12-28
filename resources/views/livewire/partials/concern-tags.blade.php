@php
    $items = $items ?? [];
    $canEdit = $canEdit ?? false;
    $pickerFor = $pickerFor ?? null;
    $removeKind = $removeKind ?? null;
    $removeOwner = $removeOwner ?? $pickerFor;
    $emptyLabel = $emptyLabel ?? '+ tag';
    $openPicker = $openPicker ?? 'openConcernablePicker';
    $sections = ['people' => [], 'events' => [], 'other' => []];
    foreach ($items as $item) {
        $sections[\App\Support\ConcernTags::section($item['type'] ?? null)][] = $item;
    }
@endphp
<div class="concern-tags">
    @foreach(['people', 'other'] as $section)
        @foreach($sections[$section] as $item)
            @php
                $hash = \App\Support\ConcernTags::hashtag($item['label'] ?? '');
                $type = $item['type'] ?? null;
                $id = isset($item['id']) ? (int) $item['id'] : null;
            @endphp
            @if($hash)
                <span class="concern-tag concern-tag--{{ $section }}">
                    @if($section === 'people')
                        <i class="bi bi-person concern-tag__ico" aria-hidden="true"></i>
                    @endif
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
    @endforeach

    @if($sections['events'] !== [])
        <div class="concern-tags__events">
            @foreach($sections['events'] as $item)
                @php
                    $type = $item['type'] ?? null;
                    $id = isset($item['id']) ? (int) $item['id'] : null;
                    $label = trim((string) ($item['label'] ?? ''));
                @endphp
                @if($label !== '')
                    <span class="concern-tag concern-tag--event">
                        <i class="bi bi-arrow-up-right concern-tag__ico" aria-hidden="true"></i>
                        @if(! empty($item['url']))
                            <a href="{{ $item['url'] }}" class="concern-tag__link" data-tip="{{ $label }}">{{ $label }}</a>
                        @else
                            <span class="concern-tag__link" data-tip="{{ $label }}">{{ $label }}</span>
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
                                aria-label="Usuń tag {{ $label }}"
                            >&times;</button>
                        @endif
                    </span>
                @endif
            @endforeach
        </div>
    @endif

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
