<form class="cr-draft" wire:key="cost-entry-draft" wire:submit="saveDraft" aria-label="Nowy koszt">
    <div>
        <x-ui.input name="draft.name" label="Nazwa kosztu" wire:model="draft.name"
                    class="form-control-sm" placeholder="Nazwa nowego kosztu" maxlength="255" />
    </div>
    <div>
        <label class="form-label" for="cr-draft-amount">Kwota</label>
        <div class="cr-draft__amount">
            <div>
                <x-ui.input name="draft.amount" id="cr-draft-amount" wire:model="draft.amount"
                            class="form-control-sm font-mono text-end" inputmode="decimal" placeholder="0,00" />
            </div>
            <div>
                <x-ui.input type="select" name="draft.currency" wire:model="draft.currency" class="form-select-sm" aria-label="Waluta kosztu">
                    @foreach(['PLN', 'EUR', 'USD', 'GBP', 'CZK'] as $cur)
                        <option value="{{ $cur }}">{{ $cur }}</option>
                    @endforeach
                </x-ui.input>
            </div>
        </div>
    </div>
    <div>
        @php
            $draftGroup = $draft['category_group'] ?? 'other';
            $draftGroupLabel = $categoryGroupOptions[$draftGroup] ?? $draftGroup;
            $draftSubLabel = \App\Support\CostTaxonomy::shortLabel($draft['category'] ?? null);
        @endphp
        <span class="form-label d-block">Kategoria</span>
        <button
            type="button"
            class="cr-cat-trigger"
            wire:click="openCategoryPicker('draft')"
            wire:key="cr-cat-draft-trigger"
            aria-label="Wybierz kategorię"
        >
            <span class="cr-cat-trigger__group">{{ $draftGroupLabel }}</span>
            <span class="cr-cat-trigger__sub">{{ $draftSubLabel }}</span>
        </button>
        @error('draft.category')<span class="cr-inline-error">{{ $message }}</span>@enderror
    </div>
    <div>
        @php
            $draftConcernLabel = null;
            if (($draft['concernable_type'] ?? '') !== '' && ($draft['concernable_id'] ?? '') !== '') {
                $draftConcernLabel = ($concernableTypeOptions[$draft['concernable_type']] ?? $draft['concernable_type'])
                    .' #'.$draft['concernable_id'];
            }
        @endphp
        <span class="form-label d-block">Dotyczy</span>
        <button
            type="button"
            class="cr-cat-trigger"
            wire:click="openConcernablePicker('draft')"
            aria-label="Ustaw, czego dotyczy"
        >
            @if($draftConcernLabel)
                <span class="cr-cat-trigger__sub">{{ $draftConcernLabel }}</span>
            @else
                <span class="cr-cat-trigger__sub text-muted">Wybierz powiązanie…</span>
            @endif
        </button>
    </div>
    <div class="cr-draft__comment">
        <x-ui.input name="draft.comment" label="Komentarz" class="form-control-sm" wire:model="draft.comment" placeholder="Opcjonalnie" />
    </div>
    <div class="cr-draft__actions">
        <span class="small text-muted me-auto">Data: dziś</span>
        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="cancelDraft">Anuluj</button>
        <button type="submit" class="btn btn-sm btn-primary" wire:loading.attr="disabled">Zapisz</button>
    </div>
</form>
