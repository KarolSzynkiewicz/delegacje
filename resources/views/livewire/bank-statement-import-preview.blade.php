<div>
    @if(! $loaded)
        <x-ui.alert variant="warning">Podgląd wygasł — wgraj plik jeszcze raz.</x-ui.alert>
    @else
        <x-ui.card label="Podgląd importu" reveal>
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <div class="fw-semibold">{{ $filename }}</div>
                    <div class="small text-muted">
                        {{ $companyName }}
                        · {{ count($rows) }} {{ count($rows) === 1 ? 'operacja' : 'operacji' }}
                        · <span style="color:#34d399;">{{ $newCount }} {{ $newCount === 1 ? 'nowa' : 'nowych' }}</span>
                        @if($sameCount > 0)
                            · <span style="color:#a78bfa;">{{ $sameCount }} już w systemie</span>
                        @endif
                        @if($enrichCount > 0)
                            · <span style="color:#60a5fa;">{{ $enrichCount }} {{ $enrichCount === 1 ? 'propozycja wzbogacenia' : 'propozycje wzbogacenia' }}</span>
                        @endif
                        @if($truncatedCount > 0)
                            · <span style="color:#fbbf24;">{{ $truncatedCount }} {{ $truncatedCount === 1 ? 'tytuł ucięty' : 'tytułów uciętych' }} do 255</span>
                        @endif
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="addManual">
                    <i class="bi bi-plus-lg me-1"></i>Dopisz operację
                </button>
            </div>

            @if($formError)
                <x-ui.alert variant="danger" class="mb-3">{{ $formError }}</x-ui.alert>
            @endif

            <div class="table-responsive" style="max-height:28rem; overflow-y:auto;">
                <table class="table table-sm align-middle mb-0">
                    <thead style="position:sticky; top:0; z-index:1; background:rgba(13,18,30,.96);">
                        <tr class="small text-muted">
                            <th>Data</th>
                            @if($severalAccounts)<th>Rachunek</th>@endif
                            <th>Strona</th>
                            <th class="text-end">Kwota</th>
                            <th>Kontrahent</th>
                            <th style="min-width:16rem;">Tytuł</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $i => $row)
                            @php
                                $status = $row['match_status'] ?? (($row['exists'] ?? false) ? 'same' : 'new');
                                $proposal = $row['enrich_proposal'] ?? [];
                            @endphp
                            <tr wire:key="preview-{{ $row['fingerprint'] }}" @style(['opacity:.55' => $status === 'same'])>
                                <td class="font-mono small text-nowrap">{{ $row['value_date'] }}</td>
                                @if($severalAccounts)
                                    <td class="small">{{ $row['account_label'] }}</td>
                                @endif
                                <td class="small">{{ $row['debit_credit'] === 'D' ? 'Obciążenie' : 'Uznanie' }}</td>
                                <td class="text-end font-mono small text-nowrap">
                                    {{ number_format((float) $row['amount'], 2, ',', ' ') }}
                                    <span class="text-muted">{{ $row['currency'] }}</span>
                                </td>
                                <td class="small">
                                    {{ $row['counterparty'] !== '' ? $row['counterparty'] : '—' }}
                                    @if($status === 'enrich' && isset($proposal['counterparty_name']))
                                        <div class="mt-1" style="font-size:.68rem;color:#60a5fa;">
                                            było: {{ ($row['existing_counterparty'] ?? '') !== '' ? $row['existing_counterparty'] : '—' }}
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @php
                                        $titleTruncated = ! empty($row['title_truncated'])
                                            || mb_strlen((string) ($row['suggested'] ?? '')) > 255;
                                    @endphp
                                    <input type="text"
                                           class="form-control form-control-sm"
                                           maxlength="255"
                                           placeholder="Tytuł operacji"
                                           wire:model="rows.{{ $i }}.title"
                                           @disabled($status === 'same')
                                           @style([
                                               'border-color:#fbbf24' => $titleTruncated,
                                               'box-shadow:0 0 0 .15rem rgba(251,191,36,.18)' => $titleTruncated,
                                           ])>
                                    @if($titleTruncated)
                                        <div class="mt-1" style="font-size:.68rem;color:#fbbf24;">
                                            Tytuł ucięty do 255 znaków
                                            @if(mb_strlen((string) ($row['suggested'] ?? '')) > 255)
                                                <span class="text-muted">· poniżej pełny tekst z wyciągu</span>
                                            @endif
                                        </div>
                                    @endif
                                    @if(($row['suggested'] ?? '') !== '' && ($row['suggested'] ?? '') !== ($row['title'] ?? ''))
                                        <div class="text-muted mt-1" style="font-size:.68rem;@if($titleTruncated) word-break:break-word;@endif">
                                            Z wyciągu: {{ $row['suggested'] }}
                                        </div>
                                    @endif
                                    @if($status === 'enrich' && isset($proposal['information']))
                                        <div class="mt-1" style="font-size:.68rem;color:#60a5fa;">
                                            opis → {{ \Illuminate\Support\Str::limit($proposal['information'], 120) }}
                                            @if(($row['existing_information'] ?? '') !== '')
                                                <span class="text-muted">(było: {{ \Illuminate\Support\Str::limit($row['existing_information'], 60) }})</span>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    @if($status === 'same')
                                        <span class="badge" style="background:rgba(167,139,250,.15);color:#a78bfa;font-size:.62rem;">Już w systemie</span>
                                    @elseif($status === 'enrich')
                                        <div class="d-flex flex-column gap-1 align-items-start">
                                            <span class="badge" style="background:rgba(96,165,250,.15);color:#60a5fa;font-size:.62rem;">Wzbogacenie</span>
                                            <label class="small text-muted mb-0 d-flex align-items-center gap-1" style="font-size:.68rem;">
                                                <input type="checkbox" class="form-check-input m-0" wire:model="rows.{{ $i }}.apply_enrich">
                                                zastosuj
                                            </label>
                                        </div>
                                    @else
                                        <span class="badge" style="background:rgba(52,211,153,.15);color:#34d399;font-size:.62rem;">Nowa</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach

                        @foreach($manual as $i => $row)
                            <tr wire:key="manual-{{ $row['uid'] }}">
                                <td>
                                    <input type="date" class="form-control form-control-sm" wire:model="manual.{{ $i }}.value_date">
                                </td>
                                @if($severalAccounts)
                                    <td>
                                        <select class="form-select form-select-sm" wire:model="manual.{{ $i }}.account_identification">
                                            @foreach($accounts as $account)
                                                <option value="{{ $account['account_identification'] }}">{{ $account['label'] }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                @endif
                                <td>
                                    <select class="form-select form-select-sm" wire:model="manual.{{ $i }}.debit_credit">
                                        <option value="D">Obciążenie</option>
                                        <option value="C">Uznanie</option>
                                    </select>
                                </td>
                                <td>
                                    <input type="text" class="form-control form-control-sm text-end font-mono" placeholder="0,00" wire:model="manual.{{ $i }}.amount">
                                </td>
                                <td class="small text-muted">ręcznie</td>
                                <td>
                                    <input type="text" class="form-control form-control-sm" maxlength="255" placeholder="Tytuł operacji" wire:model="manual.{{ $i }}.title">
                                </td>
                                <td class="text-nowrap">
                                    <span class="badge" style="background:rgba(96,165,250,.15);color:#60a5fa;font-size:.62rem;">Dopisana</span>
                                    <button type="button" class="btn btn-sm btn-link text-muted p-0 ms-1" wire:click="removeManual({{ $i }})" aria-label="Usuń">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach

                        @if($rows === [] && $manual === [])
                            <tr>
                                <td colspan="{{ $severalAccounts ? 7 : 6 }}" class="text-muted small">Plik nie zawiera operacji.</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-3">
                <button type="button" class="btn btn-primary" wire:click="confirm" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="confirm">{{ $confirmLabel }}</span>
                    <span wire:loading wire:target="confirm">Zapisuję…</span>
                </button>
                <button type="button" class="btn btn-outline-secondary" wire:click="cancel">Anuluj</button>
            </div>
        </x-ui.card>
    @endif
</div>
