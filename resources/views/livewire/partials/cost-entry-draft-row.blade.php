<tr class="cr-row cr-row--draft" wire:key="cost-entry-draft">
    <td class="text-end cr-lp font-mono text-muted">—</td>
    <td class="cr-zz-cell"><span class="text-muted small">—</span></td>
    <td>
        <input
            type="text"
            class="form-control form-control-sm @error('draft.name') is-invalid @enderror"
            wire:model="draft.name"
            placeholder="Nazwa nowego kosztu"
            maxlength="255"
            aria-label="Nazwa"
        >
        @error('draft.name')<span class="cr-inline-error">{{ $message }}</span>@enderror
    </td>
    <td class="cr-cat-cell">
        @php
            $draftGroup = $draft['category_group'] ?? 'other';
            $draftGroupLabel = $categoryGroupOptions[$draftGroup] ?? $draftGroup;
            $draftSubLabel = \App\Support\CostTaxonomy::shortLabel($draft['category'] ?? null);
        @endphp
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
    </td>
    <td class="cr-concern-cell">
        @php
            $draftConcernLabel = null;
            if (($draft['concernable_type'] ?? '') !== '' && ($draft['concernable_id'] ?? '') !== '') {
                $draftConcernLabel = ($concernableTypeOptions[$draft['concernable_type']] ?? $draft['concernable_type'])
                    .' #'.$draft['concernable_id'];
            }
        @endphp
        <button
            type="button"
            class="cr-cat-trigger"
            wire:click="openConcernablePicker('draft')"
            aria-label="Ustaw, czego dotyczy"
        >
            @if($draftConcernLabel)
                <span class="cr-cat-trigger__sub">{{ $draftConcernLabel }}</span>
            @else
                <span class="cr-cat-trigger__sub text-muted">Ustaw…</span>
            @endif
        </button>
    </td>
    <td><span class="text-muted small">dziś</span></td>
    <td class="text-end">
        <div class="d-flex gap-1 justify-content-end align-items-center">
            <input
                type="text"
                class="form-control form-control-sm font-mono text-end @error('draft.amount') is-invalid @enderror"
                style="max-width: 7rem"
                wire:model="draft.amount"
                placeholder="0,00"
                aria-label="Kwota"
            >
            <select class="form-select form-select-sm @error('draft.currency') is-invalid @enderror" style="max-width: 5rem" wire:model="draft.currency" aria-label="Waluta">
                @foreach(['PLN', 'EUR', 'USD', 'GBP', 'CZK'] as $cur)
                    <option value="{{ $cur }}">{{ $cur }}</option>
                @endforeach
            </select>
        </div>
        @error('draft.amount')<span class="cr-inline-error">{{ $message }}</span>@enderror
    </td>
    <td>
        <input type="text" class="form-control form-control-sm" wire:model="draft.comment" placeholder="Komentarz…" aria-label="Komentarz">
    </td>
    <td colspan="2"></td>
    <td class="text-end text-nowrap">
        <button type="button" class="btn btn-sm btn-primary" wire:click="saveDraft" wire:loading.attr="disabled">Zapisz</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="cancelDraft">Anuluj</button>
    </td>
</tr>
