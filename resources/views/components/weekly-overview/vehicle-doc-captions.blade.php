@props(['vehicle'])

@php
    $todayStart = \Carbon\Carbon::today();
    $rows = [];
    foreach ([
        'insurance_valid_to' => 'OC',
        'inspection_valid_to' => 'Przegląd',
    ] as $field => $label) {
        $date = $vehicle->{$field} ?? null;
        if (! $date) {
            continue;
        }
        $d = (int) $todayStart->diffInDays($date->copy()->startOfDay(), false);
        if ($d < 0) {
            $rows[] = ['label' => $label, 'value' => 'po terminie', 'tone' => 'danger'];
        } elseif ($d === 0) {
            $rows[] = ['label' => $label, 'value' => 'ostatni dzień', 'tone' => 'warn'];
        } else {
            $dayWord = $d === 1 ? 'dzień' : 'dni';
            $rows[] = ['label' => $label, 'value' => $d.' '.$dayWord, 'tone' => $d <= 14 ? 'warn' : 'ok'];
        }
    }
@endphp

@if(count($rows) > 0)
    <div class="wo-doc-captions">
        @foreach($rows as $row)
            <div class="wo-doc-caption wo-doc-caption--{{ $row['tone'] }}">
                <span>{{ $row['label'] }}</span>
                <strong>{{ $row['value'] }}</strong>
            </div>
        @endforeach
    </div>
@endif
