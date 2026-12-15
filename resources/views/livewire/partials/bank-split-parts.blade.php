@php
    $canSplit = $canUpdate && $transaction->isDebit() && (float) $transaction->amount >= 0.02;
    $periodKey = $transaction->periodKey()
        ?: ($transaction->value_date?->format('Y-m') ?: now()->format('Y-m'));
    $periodMonths = ['Sty', 'Lut', 'Mar', 'Kwi', 'Maj', 'Cze', 'Lip', 'Sie', 'Wrz', 'Paź', 'Lis', 'Gru'];
@endphp
@if($isSplit)
    <button
        type="button"
        class="bank-split-badge"
        @click="toggleSplit({{ $id }})"
        :aria-expanded="(!isSplitCollapsed({{ $id }})).toString()"
        data-tip="Pokaż lub ukryj podpozycje ({{ $splitCount }})"
        aria-label="Pokaż lub ukryj podpozycje ({{ $splitCount }})"
    >
        {{ $splitCount }}
        <span class="bank-split-badge__caret" x-text="isSplitCollapsed({{ $id }}) ? '▾' : '▴'" aria-hidden="true"></span>
    </button>
@elseif($canSplit)
    <div
        class="bank-split-parts"
        x-data="{
            open: false,
            n: 2,
            mode: 'cascade',
            months: @js($periodMonths),
            start: @js($periodKey),
            year: {{ (int) substr($periodKey, 0, 4) }},
            monthName(v) {
                if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(v || '')) return '—';
                return this.months[parseInt(v.slice(5, 7), 10) - 1] + ' ' + v.slice(0, 4);
            },
            pick(month) {
                this.start = this.year + '-' + String(month).padStart(2, '0');
            },
            isOn(month) {
                return this.start === this.year + '-' + String(month).padStart(2, '0');
            },
            submit() {
                const parts = Math.min(36, Math.max(2, Number(this.n) || 2));
                this.n = parts;
                this.open = false;
                $wire.splitTransaction({{ $id }}, parts, this.mode === 'cascade', this.start);
            },
        }"
    >
        <button
            type="button"
            class="bank-split-fork"
            @click="open = true; year = parseInt(start.slice(0, 4), 10)"
            wire:loading.attr="disabled"
            wire:target="splitTransaction"
            data-tip="Podziel na podpozycje"
            aria-label="Podziel operację"
            :aria-expanded="open.toString()"
        >@include('livewire.partials.bank-split-fork-icon')</button>

        <template x-teleport="body">
            <div x-show="open" x-cloak @keydown.escape.window="open = false">
                <div class="bank-cal-modal">
                    <div class="bank-cal-modal__backdrop" @click="open = false"></div>
                    <div class="bank-cal-modal__card bank-split-modal" role="dialog" aria-modal="true" aria-label="Podziel operację" @click.stop>
                        <div class="bank-cal__title">Na ile podpozycji podzielić?</div>
                        <p class="bank-split-modal__hint">Równe kwoty od wybranego miesiąca.</p>
                        <div class="bank-split-modal__row">
                            <input
                                type="number"
                                class="form-control form-control-sm font-mono bank-split-modal__n"
                                min="2" max="36" step="1"
                                x-model.number="n"
                                x-ref="parts"
                                x-init="$watch('open', v => { if (v) $nextTick(() => $refs.parts?.focus()) })"
                                @keydown.enter.prevent="submit()"
                                aria-label="Liczba podpozycji"
                            >
                            <div class="bank-split-modal__presets">
                                <button type="button" class="bank-split-modal__chip" @click="n = 2">2</button>
                                <button type="button" class="bank-split-modal__chip" @click="n = 3">3</button>
                                <button type="button" class="bank-split-modal__chip" @click="n = 12; mode = 'cascade'">12</button>
                            </div>
                        </div>

                        <div class="bank-split-modal__modes" role="radiogroup" aria-label="Okresy podpozycji">
                            <button
                                type="button"
                                class="bank-split-modal__mode"
                                :class="mode === 'same' ? 'is-on' : ''"
                                role="radio"
                                :aria-checked="(mode === 'same').toString()"
                                @click="mode = 'same'"
                            >
                                <span class="bank-split-modal__mode-title">Wszystkie w jednym okresie</span>
                                <span class="bank-split-modal__mode-hint" x-text="'Każda pozycja w ' + monthName(start)"></span>
                            </button>
                            <button
                                type="button"
                                class="bank-split-modal__mode"
                                :class="mode === 'cascade' ? 'is-on' : ''"
                                role="radio"
                                :aria-checked="(mode === 'cascade').toString()"
                                @click="mode = 'cascade'"
                            >
                                <span class="bank-split-modal__mode-title">Kaskada co miesiąc</span>
                                <span class="bank-split-modal__mode-hint" x-text="'Od ' + monthName(start) + ' w przyszłość — 1., 2., 3.… miesiąc'"></span>
                            </button>
                        </div>

                        <div class="bank-split-modal__start">
                            <div class="bank-split-modal__start-label">Pierwszy miesiąc</div>
                            <div class="bank-cal__yearbar">
                                <button type="button" class="bank-cal__nav" @click="year--" aria-label="Poprzedni rok">‹</button>
                                <span class="bank-cal__yearval font-mono" x-text="year"></span>
                                <button type="button" class="bank-cal__nav" @click="year++" aria-label="Następny rok">›</button>
                            </div>
                            <div class="bank-cal__months">
                                @foreach($periodMonths as $index => $label)
                                    <button
                                        type="button"
                                        class="bank-cal__m"
                                        :class="isOn({{ $index + 1 }}) ? 'is-on' : ''"
                                        @click="pick({{ $index + 1 }})"
                                    >{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>

                        <div class="bank-cal__foot">
                            <button type="button" class="bank-cal__ghost" @click="open = false">Anuluj</button>
                            <button type="button" class="bank-cal__apply" @click="submit()">Podziel</button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
@else
    <span class="bank-split-parts__empty text-muted">—</span>
@endif
