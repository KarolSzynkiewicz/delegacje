@php
    $periodValue = (string) ($value ?? '');
    $canEdit = (bool) ($canUpdate ?? false);
    $months = ['Sty', 'Lut', 'Mar', 'Kwi', 'Maj', 'Cze', 'Lip', 'Sie', 'Wrz', 'Paź', 'Lis', 'Gru'];
    $leafYear = strlen($periodValue) >= 4 ? substr($periodValue, 0, 4) : '';
    $leafMonth = '';
    if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodValue)) {
        $leafMonth = $months[((int) substr($periodValue, 5, 2)) - 1];
    }
@endphp

<div
    class="bank-cal"
    x-data="{
        open: false,
        value: @js($periodValue),
        year: {{ $leafYear !== '' ? (int) $leafYear : (int) now()->format('Y') }},
        draft: @js($periodValue !== '' ? $periodValue : now()->format('Y-m')),
        months: @js($months),
        current: @js(now()->format('Y-m')),
        canEdit: @js($canEdit),
        toggle() {
            if (!this.canEdit) return;
            this.open = !this.open;
            if (this.open) {
                const base = this.value || this.current;
                this.year = parseInt(base.slice(0, 4), 10);
                this.draft = base;
            }
        },
        pick(month) {
            this.draft = this.year + '-' + String(month).padStart(2, '0');
        },
        isOn(month) {
            return this.draft === this.year + '-' + String(month).padStart(2, '0');
        },
        today() {
            this.draft = this.current;
            this.year = parseInt(this.current.slice(0, 4), 10);
        },
        monthName(v) {
            if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(v || '')) return '—';
            return this.months[parseInt(v.slice(5, 7), 10) - 1];
        },
        apply() {
            this.value = this.draft;
            this.open = false;
            $wire.set(@js($model), this.draft);
        },
    }"
>
    <button
        type="button"
        class="bank-cal__leaf"
        @click="toggle()"
        :aria-expanded="open.toString()"
        aria-label="Miesiąc rozliczeniowy {{ $leafMonth }} {{ $leafYear }}"
        data-tip="Miesiąc rozliczeniowy"
        @disabled(! $canEdit)
    >
        <span class="bank-cal__year" x-text="value ? value.slice(0, 4) : '—'">{{ $leafYear !== '' ? $leafYear : '—' }}</span>
        <span class="bank-cal__month" x-text="monthName(value)">{{ $leafMonth !== '' ? $leafMonth : '—' }}</span>
    </button>

    @if($canEdit)
        <template x-teleport="body">
            <div x-show="open" x-cloak @keydown.escape.window="open = false">
                <div class="bank-cal-modal">
                    <div class="bank-cal-modal__backdrop" @click="open = false"></div>
                    <div class="bank-cal-modal__card" role="dialog" aria-modal="true" aria-label="Wybierz okres rozliczeniowy" @click.stop>
                        <div class="bank-cal__title">Wybierz okres rozliczeniowy</div>
                        <div class="bank-cal__yearbar">
                            <button type="button" class="bank-cal__nav" @click="year--" aria-label="Poprzedni rok">‹</button>
                            <span class="bank-cal__yearval font-mono" x-text="year"></span>
                            <button type="button" class="bank-cal__nav" @click="year++" aria-label="Następny rok">›</button>
                        </div>
                        <div class="bank-cal__months">
                            @foreach($months as $index => $label)
                                <button
                                    type="button"
                                    class="bank-cal__m"
                                    :class="isOn({{ $index + 1 }}) ? 'is-on' : ''"
                                    @click="pick({{ $index + 1 }})"
                                >{{ $label }}</button>
                            @endforeach
                        </div>
                        <div class="bank-cal__foot">
                            <button type="button" class="bank-cal__ghost" @click="today()">Bieżący miesiąc</button>
                            <button type="button" class="bank-cal__apply" @click="apply()">Zastosuj</button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    @endif
</div>
