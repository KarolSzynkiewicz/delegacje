<div class="cr-entry-fields">
    <div class="d-flex align-items-center gap-1">
        <x-ui.input
            :id="'cr-'.$layout.'-name-'.$id"
            :name="'rows.'.$id.'.name'"
            wire:model.blur="rows.{{ $id }}.name"
            :value="$rows[$id]['name'] ?? $entry->name"
            class="form-control-sm cr-inline cr-inline--name"
            placeholder="Nazwa kosztu"
            aria-label="Nazwa kosztu"
            maxlength="255"
            :disabled="! $canUpdate"
        />
        @if($sourceUrl)
            <a href="{{ $sourceUrl }}" class="table-link table-link--muted cr-source-link"
               aria-label="Otwórz źródło: {{ $entry->source_type_label }}" data-tip="Otwórz źródło: {{ $entry->source_type_label }}">
                <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
            </a>
        @endif
    </div>
    @if($canUpdate || filled($entry->comment))
        <x-ui.input
            :id="'cr-'.$layout.'-comment-'.$id"
            :name="'rows.'.$id.'.comment'"
            wire:model.blur="rows.{{ $id }}.comment"
            :value="$rows[$id]['comment'] ?? $entry->comment ?? ''"
            class="form-control-sm cr-inline cr-inline--comment"
            placeholder="Dodaj komentarz…"
            aria-label="Komentarz"
            :disabled="! $canUpdate"
        />
    @endif
</div>
