@php
    $date = $transaction->value_date;
    $dateLabel = 'Data operacji: '.$date->format('d.m.Y');
@endphp
<time class="bank-cal__leaf bank-operation-date" datetime="{{ $date->toDateString() }}"
      data-tip="{{ $dateLabel }}" aria-label="{{ $dateLabel }}">
    <span class="bank-cal__year">{{ $date->locale('pl')->isoFormat('MMM') }}</span>
    <span class="bank-cal__month">{{ $date->format('d') }}</span>
</time>
