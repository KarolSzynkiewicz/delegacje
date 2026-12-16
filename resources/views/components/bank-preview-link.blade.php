@props(['link', 'axis'])
@php
    $href = $axis === 'ksef'
        ? route('ksef-invoices.show', $link->ksef_invoice_id)
        : $link->costEntry->detailUrl();
@endphp
<a href="{{ $href }}" aria-haspopup="dialog" {{ $attributes }}
   @click="if (!$event.ctrlKey && !$event.metaKey && !$event.shiftKey) {
       $event.preventDefault();
       $dispatch('bank-link-preview', { id: {{ $link->id }}, axis: '{{ $axis }}' });
   }">{{ $slot }}</a>
