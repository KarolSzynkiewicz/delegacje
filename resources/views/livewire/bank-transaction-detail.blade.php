<div>
    @if($detailTransaction)
        @teleport('body')
            <div
                class="bank-detail-modal"
                wire:key="bank-detail-modal-{{ $detailTransaction->id }}"
                x-data
                x-init="$nextTick(() => $refs.closeDetail.focus({ preventScroll: true }))"
                x-on:keydown.escape.window="if (!document.querySelector('.cr-cat-picker-backdrop:not([hidden]), .bank-preview[open]')) $wire.closeDetail()"
            >
                <div class="bank-detail-modal__backdrop" wire:click="closeDetail"></div>
                <div class="bank-detail-modal__card" role="dialog" aria-modal="true" aria-label="Szczegóły transakcji">
                    <div class="bank-detail-modal__head">
                        <div class="bank-detail-modal__title">
                            <i class="bi bi-bank" aria-hidden="true"></i> Szczegóły operacji
                        </div>
                        <div class="bank-detail-modal__actions">
                            @php
                                $detailCostLink = $detailTransaction->costLinks
                                    ->filter(fn ($link) => $link->cost_entry_id
                                        && $link->costEntry
                                        && $link->status !== \App\Models\CostLink::STATUS_REJECTED)
                                    ->sortBy(fn ($link) => $link->status === \App\Models\CostLink::STATUS_CONFIRMED ? 0 : 1)
                                    ->first();
                            @endphp
                            @if($detailCostLink)
                                <button
                                    type="button"
                                    class="bank-detail-modal__match"
                                    @click="$dispatch('bank-link-preview', { id: {{ $detailCostLink->id }}, axis: 'cost' })"
                                >
                                    <i class="bi bi-journal-text" aria-hidden="true"></i>
                                    {{ \Illuminate\Support\Str::limit($detailCostLink->costEntry->name, 32) }}
                                </button>
                            @endif
                            <button type="button" class="bank-detail-modal__close" x-ref="closeDetail" wire:click="closeDetail" aria-label="Zamknij"><i class="bi bi-x-lg"></i></button>
                        </div>
                    </div>
                    <div class="bank-detail-modal__body">
                        @include('bank-transactions.partials.detail', [
                            'transaction' => $detailTransaction,
                            'matching' => $detailMatching,
                        ])
                    </div>
                </div>
            </div>
        @endteleport
    @endif
</div>
