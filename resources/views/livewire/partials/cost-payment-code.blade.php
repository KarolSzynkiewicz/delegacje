@if($childCode ?? false)
    <code class="cr-zz font-mono">{{ $code }}</code>
@else
    <button type="button" @class(['cr-zz', 'font-mono', 'cr-zz--zx' => $isBatch ?? false])
            x-data="{ copied: false }"
            @click="copyCode($refs.code).then(ok => { copied = ok; setTimeout(() => copied = false, 1500) })"
            aria-label="Kopiuj kod przelewu {{ $code }}" data-tip="Kopiuj kod przelewu">
        <span x-ref="code">{{ $code }}</span>
        <i class="bi" :class="copied ? 'bi-check-lg' : 'bi-copy'" aria-hidden="true"></i>
        <span class="visually-hidden" role="status" x-text="copied ? 'Skopiowano' : ''"></span>
    </button>
@endif
