@if($ksefPickerFor !== null)
    @teleport('body')
        <div
            class="cr-cat-picker-backdrop"
            wire:key="cost-ksef-picker-{{ $ksefPickerFor }}"
            wire:click="closeKsefPicker"
            x-data="{}"
            x-on:keydown.escape.window="$wire.closeKsefPicker()"
        >
            <div
                class="cr-cat-picker-panel cr-concern-panel ksef-pick-dialog"
                role="dialog"
                aria-modal="true"
                aria-label="Powiąż fakturę KSeF"
                @click.stop
                wire:loading.class="opacity-75"
            >
                <div class="cr-cat-picker-head">
                    <div class="cr-cat-picker-head__title">
                        <span class="cr-cat-picker-head__icon" aria-hidden="true">
                            <i class="bi bi-file-earmark-text"></i>
                        </span>
                        <div>
                            <h6 class="mb-0">Faktura KSeF</h6>
                            <div class="cr-cat-picker-head__hint">Powiązanie kosztu z dokumentem KSeF, zanim powstanie przelew.</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn-close btn-close-white flex-shrink-0 mt-1"
                        aria-label="Zamknij"
                        wire:click="closeKsefPicker"
                    ></button>
                </div>

                <div class="cr-cat-picker-body">
                    <div class="ksef-pick">
                        <div
                            class="ksef-pick__amount"
                            wire:ignore
                            wire:key="ksef-amt-{{ $ksefPickerFor }}"
                            x-data="{
                                cap: {{ (int) $ksefAmountCap }},
                                minText: @js($ksefAmountMin),
                                maxText: @js($ksefAmountMax),
                                lo: 0,
                                hi: {{ (int) $ksefAmountCap }},
                                timer: null,
                                parse(v) {
                                    const s = String(v ?? '').trim().replace(/\s/g, '').replace(',', '.');
                                    if (s === '' || Number.isNaN(Number(s))) return null;
                                    return Math.max(0, Number(s));
                                },
                                format(n) {
                                    return Number(n).toLocaleString('pl-PL', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                },
                                fromFields() {
                                    const min = this.parse(this.minText);
                                    const max = this.parse(this.maxText);
                                    this.lo = min === null ? 0 : Math.min(this.cap, min);
                                    this.hi = max === null ? this.cap : Math.min(this.cap, Math.max(this.lo, max));
                                },
                                onLo() {
                                    if (this.lo > this.hi) this.lo = this.hi;
                                    this.minText = this.lo <= 0 ? '' : this.format(this.lo);
                                },
                                onHi() {
                                    if (this.hi < this.lo) this.hi = this.lo;
                                    this.maxText = this.hi >= this.cap ? '' : this.format(this.hi);
                                },
                                onMinInput() {
                                    const n = this.parse(this.minText);
                                    this.lo = n === null ? 0 : Math.min(this.hi, n);
                                },
                                onMaxInput() {
                                    const n = this.parse(this.maxText);
                                    this.hi = n === null ? this.cap : Math.min(this.cap, Math.max(this.lo, n));
                                },
                                track() {
                                    const a = (this.lo / this.cap) * 100;
                                    const b = (this.hi / this.cap) * 100;
                                    return `linear-gradient(90deg, rgba(255,255,255,.14) ${a}%, #3b82f6 ${a}%, #a855f7 ${b}%, rgba(255,255,255,.14) ${b}%)`;
                                },
                                push() {
                                    clearTimeout(this.timer);
                                    this.timer = setTimeout(() => {
                                        $wire.set('ksefAmountMin', this.minText);
                                        $wire.set('ksefAmountMax', this.maxText);
                                    }, 280);
                                },
                            }"
                            x-init="fromFields()"
                        >
                            <div class="ksef-pick__label">Zakres kwot</div>
                            <div class="ksef-pick__slider">
                                <div class="ksef-pick__track" :style="`background:${track()}`"></div>
                                <input type="range" min="0" :max="cap" step="1" x-model.number="lo" @input="onLo(); push()" :style="`z-index:${lo >= hi ? 4 : 2}`" aria-label="Kwota od, suwak">
                                <input type="range" min="0" :max="cap" step="1" x-model.number="hi" @input="onHi(); push()" :style="`z-index:${hi > lo ? 4 : 3}`" aria-label="Kwota do, suwak">
                            </div>
                            <div class="ksef-pick__scale">
                                <span>0,00</span>
                                <span x-text="format(cap)"></span>
                            </div>
                            <div class="ksef-pick__fields">
                                <label>
                                    <span>Od</span>
                                    <input type="text" inputmode="decimal" x-model="minText" @input="onMinInput(); push()" placeholder="0,00" aria-label="Kwota od">
                                </label>
                                <label>
                                    <span>Do</span>
                                    <input type="text" inputmode="decimal" x-model="maxText" @input="onMaxInput(); push()" placeholder="0,00" aria-label="Kwota do">
                                </label>
                            </div>
                        </div>
                        <div class="ksef-pick__tools">
                            <button
                                type="button"
                                class="ksef-pick__free {{ $ksefOnlyFree ? 'is-on' : '' }}"
                                wire:click="$toggle('ksefOnlyFree')"
                                aria-pressed="{{ $ksefOnlyFree ? 'true' : 'false' }}"
                            >Wolne</button>
                            <input
                                type="search"
                                wire:model.live.debounce.300ms="ksefPickerSearch"
                                placeholder="Kontrahent, numer FV, NIP…"
                                aria-label="Szukaj faktury KSeF"
                                autocomplete="off"
                            >
                        </div>
                    </div>

                    <div class="cr-concern-list bank-cost-list">
                        @forelse($ksefPickerOptions as $option)
                            <button
                                type="button"
                                class="cr-cat-picker-leaf bank-cost-row"
                                wire:click="pickKsefLink({{ $option['id'] }})"
                                wire:loading.attr="disabled"
                            >
                                <span class="bank-cost-row__main">
                                    <span class="bank-cost-row__name">{{ $option['label'] }}</span>
                                    <span class="bank-cost-row__amt font-mono">{{ $option['amount'] }}</span>
                                </span>
                                <span class="bank-cost-row__meta">
                                    <span class="bank-cost-row__src">{{ $option['source'] }}</span>
                                    @if($option['meta'] !== '')
                                        <span>{{ $option['meta'] }}</span>
                                    @endif
                                </span>
                            </button>
                        @empty
                            <p class="ksef-pick__empty">Brak faktur KSeF w tym zakresie. Poszerz „od–do” albo wyłącz „Wolne”.</p>
                        @endforelse
                    </div>

                    @error('link')
                        <div class="alert alert-warning py-2 px-3 small mb-3">{{ $message }}</div>
                    @enderror

                    <div class="d-flex justify-content-end gap-2 mt-3 pt-2 border-top border-secondary border-opacity-25">
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="closeKsefPicker">
                            Anuluj
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endteleport
@endif
