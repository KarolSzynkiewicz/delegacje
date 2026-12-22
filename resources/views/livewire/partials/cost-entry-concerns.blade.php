@php
    $concernItems = $entry->concernItems();
@endphp
@if($concernItems !== [])
    <div class="d-flex flex-column gap-1">
        @foreach($concernItems as $item)
            @if($item['url'])
                <a href="{{ $item['url'] }}" class="table-link cr-link" data-tip="{{ $item['label'] }}">
                    <span class="cr-link__text">{{ $item['label'] }}</span>
                    <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                </a>
            @else
                <span class="cr-context">{{ $item['label'] }}</span>
            @endif
        @endforeach
    </div>
@elseif($context)
    <span class="cr-context">{{ $context }}</span>
@else
    <span class="text-muted small">—</span>
@endif
@if($entry->mpkLabel())
    <div class="text-muted small">MPK: {{ $entry->mpkLabel() }}</div>
@endif
