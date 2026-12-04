@php
    $money = fn (float $v): string => number_format($v, 2, ',', ' ');
    $plural = function (int $n, string $one, string $few, string $many): string {
        if ($n === 1) {
            return $one;
        }
        $mod10 = $n % 10;
        $mod100 = $n % 100;

        return ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) ? $few : $many;
    };
    $reasonIcons = [
        'amount' => 'bi-bullseye',
        'amount-near' => 'bi-arrows-collapse',
        'name' => 'bi-fonts',
        'category' => 'bi-tags',
        'person' => 'bi-person-check',
        'iban' => 'bi-credit-card-2-front',
        'date' => 'bi-calendar-check',
    ];
    $proposalCount = count($proposals);
@endphp

<div class="cms"
     x-data="{
        phase: @js($scanned ? 'done' : 'idle'),
        async run() {
            const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            this.phase = 'scan';
            await Promise.all([$wire.scan(), new Promise((r) => setTimeout(r, still ? 0 : 3200))]);
            this.phase = 'done';
        },
     }"
     :class="'is-' + phase">

    <div class="cms-nav mb-3">
        <button type="button" class="cms-nav__btn" wire:click="previousMonth" @click="phase = 'idle'" title="Poprzedni miesiąc" aria-label="Poprzedni miesiąc">
            <i class="bi bi-chevron-left"></i>
        </button>
        <div class="cms-nav__label">
            <span class="cms-nav__hint">Obciążenia z miesiąca</span>
            <span class="cms-nav__value">{{ $periodLabel }}</span>
        </div>
        @if(! $isCurrentPeriod)
            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="goToCurrentMonth" @click="phase = 'idle'">Bieżący</button>
        @endif
        <button type="button" class="cms-nav__btn" wire:click="nextMonth" @click="phase = 'idle'" title="Następny miesiąc" aria-label="Następny miesiąc">
            <i class="bi bi-chevron-right"></i>
        </button>
    </div>

    {{-- Scena --}}
    <section class="cms-theater" wire:key="cms-theater-{{ $period }}">
        <div class="cms-theater__glow cms-theater__glow--a" aria-hidden="true"></div>
        <div class="cms-theater__glow cms-theater__glow--b" aria-hidden="true"></div>
        <div class="cms-theater__grid-bg" aria-hidden="true"></div>

        <div class="cms-theater__grid">
            <div class="cms-col cms-col--bank">
                <div class="cms-col__head">
                    <span class="cms-col__icon"><i class="bi bi-bank"></i></span>
                    <span>Wyciąg bankowy</span>
                    <span class="cms-col__count font-mono">{{ $openCount }}</span>
                </div>
                <div class="cms-col__hint">obciążeń bez kosztu z systemu</div>
                <ul class="cms-ghosts">
                    @forelse($ghostBank as $i => $row)
                        <li class="cms-ghost" style="--i: {{ $i }}">
                            <span class="cms-ghost__label">{{ $row['label'] }}</span>
                            <span class="cms-ghost__amount font-mono">{{ $money($row['amount']) }} {{ $row['currency'] }}</span>
                        </li>
                    @empty
                        <li class="cms-ghost cms-ghost--empty">Wszystkie obciążenia mają koszt</li>
                    @endforelse
                </ul>
                <span class="cms-sweep" aria-hidden="true"></span>
            </div>

            <div class="cms-core">
                <div class="cms-bots">
                    <div class="cms-bot cms-bot--impek">
                        <x-ask-chrono-bot variant="orb" :size="92" x-bind:class="phase === 'scan' ? 'ac-bot--thinking' : (phase === 'done' ? 'ac-bot--done' : '')" />
                        <span class="cms-bot__name">Impek</span>
                        <span class="cms-bot__role">przywozi koszty</span>
                    </div>
                    <div class="cms-bots__spark" aria-hidden="true"><i class="bi bi-arrow-left-right"></i></div>
                    <div class="cms-bot cms-bot--edi">
                        <x-ask-chrono-bot variant="visor" :size="92" x-bind:class="phase === 'scan' ? 'ac-bot--thinking' : (phase === 'done' ? 'ac-bot--done' : '')" />
                        <span class="cms-bot__name">Edi</span>
                        <span class="cms-bot__role">dobiera pary</span>
                    </div>
                </div>

                <div class="cms-copy" x-show="phase === 'idle'" x-transition.opacity>
                    <div class="cms-eyebrow"><span class="cms-eyebrow__dot"></span>Human in the loop</div>
                    <div class="cms-headline">Wyciąg spotyka koszty z systemu</div>
                    <p class="cms-lead">
                        Impek przywozi koszty z rejestru, Edi dobiera je do przelewów i mówi, dlaczego pasują.
                        Każdą parę zatwierdzasz Ty, a operacja od razu dostaje kategorię i to, czego dotyczy.
                    </p>
                    <button type="button" class="cms-cta" @click="run()" @disabled($openCount === 0)>
                        <span class="cms-cta__shine" aria-hidden="true"></span>
                        <i class="bi bi-stars"></i> Uruchom dopasowanie
                    </button>
                    @if($costCount === 0)
                        <div class="cms-warn"><i class="bi bi-info-circle"></i> W systemie nie ma wolnych kosztów z okresu {{ $periodLabel }} ±1 miesiąc.</div>
                    @endif
                </div>

                <ol class="cms-steps" x-show="phase === 'scan'" x-cloak aria-live="polite">
                    <li style="--d: 0s"><i class="bi bi-box-seam"></i><span><b>Impek</b> wczytuje {{ $costCount }} {{ $plural($costCount, 'koszt', 'koszty', 'kosztów') }} z rejestru</span></li>
                    <li style="--d: .7s"><i class="bi bi-bullseye"></i><span><b>Edi</b> porównuje kwoty, waluty i daty</span></li>
                    <li style="--d: 1.4s"><i class="bi bi-person-check"></i><span><b>Edi</b> szuka nazwisk i rachunków pracowników</span></li>
                    <li style="--d: 2.1s"><i class="bi bi-diagram-3"></i><span><b>Silnik</b> dopisuje kategorie i to, czego koszt dotyczy</span></li>
                </ol>

                <div class="cms-done" x-show="phase === 'done'" x-cloak>
                    <div class="cms-done__big font-mono">{{ $proposalCount }}</div>
                    <div class="cms-done__text">
                        {{ $plural($proposalCount, 'propozycja', 'propozycje', 'propozycji') }} z {{ $scannedCount }} {{ $plural($scannedCount, 'operacji', 'operacji', 'operacji') }}
                    </div>
                    <button type="button" class="cms-rescan" @click="run()"><i class="bi bi-arrow-repeat"></i> Skanuj ponownie</button>
                </div>
            </div>

            <div class="cms-col cms-col--costs">
                <div class="cms-col__head">
                    <span class="cms-col__icon"><i class="bi bi-box-seam"></i></span>
                    <span>Koszty w systemie</span>
                    <span class="cms-col__count font-mono">{{ $costCount }}</span>
                </div>
                <div class="cms-col__hint">wolnych, z miesiąca ±1</div>
                <ul class="cms-ghosts">
                    @forelse($ghostCosts as $i => $row)
                        <li class="cms-ghost" style="--i: {{ $i }}">
                            <span class="cms-ghost__label">{{ $row['label'] }}</span>
                            <span class="cms-ghost__amount font-mono">{{ $money($row['amount']) }} {{ $row['currency'] }}</span>
                        </li>
                    @empty
                        <li class="cms-ghost cms-ghost--empty">Brak wolnych kosztów</li>
                    @endforelse
                </ul>
                <span class="cms-sweep" aria-hidden="true"></span>
            </div>
        </div>
        <span class="cms-beam cms-beam--l" aria-hidden="true"></span>
        <span class="cms-beam cms-beam--r" aria-hidden="true"></span>
    </section>

    {{-- Propozycje --}}
    @if($scanned)
        <div class="cms-results" x-show="phase === 'done'" x-cloak>
            <div class="cms-bar">
                <div class="cms-bar__stats">
                    <span class="cms-stat"><span class="cms-stat__dot is-pending"></span><b class="font-mono">{{ $pendingCount }}</b> do decyzji</span>
                    <span class="cms-stat"><span class="cms-stat__dot is-ok"></span><b class="font-mono">{{ $acceptedCount }}</b> zatwierdzone</span>
                    <span class="cms-stat"><span class="cms-stat__dot is-bad"></span><b class="font-mono">{{ $rejectedCount }}</b> odrzucone</span>
                </div>
                @if($canUpdate && $confidentCount > 0)
                    <button type="button" class="cms-bulk" wire:click="acceptConfident" wire:loading.attr="disabled" wire:target="acceptConfident">
                        <i class="bi bi-check2-all"></i> Zatwierdź pewne ≥{{ \App\Livewire\CostMatchStudio::CONFIDENT }}% <span class="font-mono">({{ $confidentCount }})</span>
                    </button>
                @endif
            </div>

            @if($proposalCount === 0)
                <div class="cms-empty">
                    <x-ask-chrono-bot variant="visor" :size="64" />
                    <div>
                        <div class="cms-empty__title">Edi nie znalazł pewnych par w tym miesiącu</div>
                        <div class="cms-empty__text">Szuka kosztów z tą samą walutą, kwotą w granicy 5% i okresem ±1 miesiąc. Dodaj koszty w rejestrze albo powiąż ręcznie w dopasowaniach.</div>
                    </div>
                </div>
            @endif

            <div class="cms-pairs">
                @foreach($proposals as $n => $proposal)
                    @php
                        $tx = $proposal['tx'];
                        $txId = $tx['id'];
                        $pick = $picks[$txId] ?? 0;
                        $c = $proposal['candidates'][$pick];
                        $decision = $decisions[$txId] ?? null;
                        $left = count($proposal['candidates']) - $pick - 1;
                        $diff = round($c['amount'] - $tx['amount'], 2);
                        $tone = $c['confidence'] >= 85 ? 'high' : ($c['confidence'] >= 65 ? 'mid' : 'low');
                    @endphp
                    <article wire:key="pair-{{ $txId }}-{{ $pick }}-{{ $decision ?? 'open' }}"
                             @class(['cms-pair', 'is-accepted' => $decision === 'accepted', 'is-rejected' => $decision === 'rejected'])
                             style="--i: {{ min($n, 12) }}">
                        <div class="cms-pair__grid">
                            <div class="cms-side cms-side--bank">
                                <span class="cms-side__tag"><i class="bi bi-bank"></i> Wyciąg · {{ $tx['company'] }}</span>
                                <div class="cms-side__title">{{ $tx['counterparty'] ?: $tx['title'] }}</div>
                                @if($tx['counterparty'])
                                    <div class="cms-side__meta">{{ $tx['title'] }}</div>
                                @endif
                                <div class="cms-side__foot">
                                    <span class="cms-side__date"><i class="bi bi-calendar3"></i> {{ $tx['date'] }}</span>
                                    <span class="cms-side__amount font-mono">−{{ $money($tx['amount']) }} <small>{{ $tx['currency'] }}</small></span>
                                </div>
                            </div>

                            <div class="cms-link is-{{ $tone }}">
                                <span class="cms-link__wire" aria-hidden="true"></span>
                                <div class="cms-link__ring" style="--p: {{ $c['confidence'] }}">
                                    <svg viewBox="0 0 64 64" aria-hidden="true">
                                        <circle class="cms-link__track" cx="32" cy="32" r="27" pathLength="100" />
                                        <circle class="cms-link__bar" cx="32" cy="32" r="27" pathLength="100" />
                                    </svg>
                                    <span class="cms-link__pct font-mono">{{ $c['confidence'] }}<small>%</small></span>
                                </div>
                                <span class="cms-link__by"><x-ask-chrono-bot variant="visor" :size="22" /> Edi</span>
                            </div>

                            <div class="cms-side cms-side--cost">
                                <span class="cms-side__tag"><i class="bi bi-box-seam"></i> System · {{ $c['source'] }}</span>
                                <div class="cms-side__title">{{ $c['name'] }}</div>
                                @if($c['inherit']['concernable']['label'])
                                    <div class="cms-side__meta">{{ $c['inherit']['concernable']['type'] ? $c['inherit']['concernable']['type'].': ' : '' }}{{ $c['inherit']['concernable']['label'] }}</div>
                                @endif
                                <div class="cms-side__foot">
                                    <span class="cms-side__date"><i class="bi bi-calendar3"></i> {{ $c['date'] ?? '—' }}</span>
                                    <span class="cms-side__amount font-mono">{{ $money($c['amount']) }} <small>{{ $c['currency'] }}</small></span>
                                </div>
                                @if(abs($diff) >= 0.01)
                                    <span class="cms-side__diff font-mono">{{ $diff > 0 ? '+' : '' }}{{ $money($diff) }} różnicy</span>
                                @endif
                            </div>
                        </div>

                        <ul class="cms-why">
                            @foreach($c['reasons'] as $r => $reason)
                                <li class="cms-why__chip is-{{ $reason['key'] }}" style="--j: {{ $r }}">
                                    <i class="bi {{ $reasonIcons[$reason['key']] ?? 'bi-check2' }}"></i>{{ $reason['label'] }}
                                </li>
                            @endforeach
                        </ul>

                        <div class="cms-inherit">
                            <span class="cms-inherit__label">Po zatwierdzeniu operacja dostanie</span>
                            <div class="cms-inherit__flow">
                                <span class="cms-node cms-node--rule"><i class="bi {{ $c['rule']['icon'] }}"></i>{{ $c['rule']['source_label'] }} · {{ $c['rule']['when'] }}</span>
                                <span class="cms-arrow" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
                                <span class="cms-node cms-node--cat is-{{ $c['inherit']['category']['state'] }}">
                                    <span class="cms-node__k">Kategoria</span>
                                    @if($c['inherit']['category']['group'])
                                        <span class="cms-node__g">{{ $c['inherit']['category']['group'] }}</span><i class="bi bi-chevron-right cms-node__sep"></i>
                                    @endif
                                    <span class="cms-node__v">{{ $c['inherit']['category']['label'] }}</span>
                                    @if($c['inherit']['category']['state'] === 'kept')
                                        <span class="cms-node__note">zostaje: {{ $c['inherit']['category']['kept'] }}</span>
                                    @elseif($c['inherit']['category']['state'] === 'same')
                                        <span class="cms-node__note">już ustawiona</span>
                                    @endif
                                </span>
                                <span class="cms-arrow" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
                                <span class="cms-node cms-node--about is-{{ $c['inherit']['concernable']['state'] }}">
                                    <span class="cms-node__k">Dotyczy</span>
                                    <span class="cms-node__v">{{ $c['inherit']['concernable']['label'] ?: 'Całej firmy' }}</span>
                                    @if($c['inherit']['concernable']['state'] === 'kept')
                                        <span class="cms-node__note">zostaje obecne</span>
                                    @endif
                                </span>
                            </div>
                        </div>

                        <div class="cms-pair__actions">
                            @if($decision === 'accepted')
                                <span class="cms-stamp"><i class="bi bi-check2-circle"></i> Zmapowano</span>
                                <span class="cms-result">
                                    {{ $results[$txId]['category'] ?? '' }}
                                    @if(! empty($results[$txId]['concernable']))
                                        · {{ $results[$txId]['concernable'] }}
                                    @endif
                                </span>
                            @elseif($decision === 'rejected')
                                <span class="cms-stamp is-off"><i class="bi bi-x-circle"></i> Odrzucone</span>
                                <button type="button" class="cms-btn cms-btn--ghost" wire:click="restore({{ $txId }})">Przywróć</button>
                            @elseif($canUpdate)
                                @if(! empty($failures[$txId]))
                                    <span class="cms-fail"><i class="bi bi-exclamation-triangle"></i> {{ $failures[$txId] }}</span>
                                @endif
                                <button type="button" class="cms-btn cms-btn--ghost" wire:click="reject({{ $txId }})">
                                    @if($left > 0)
                                        <i class="bi bi-shuffle"></i> Inna propozycja <span class="font-mono">({{ $left }})</span>
                                    @else
                                        <i class="bi bi-x-lg"></i> Odrzuć
                                    @endif
                                </button>
                                <button type="button" class="cms-btn cms-btn--go" wire:click="accept({{ $txId }})" wire:loading.attr="disabled" wire:target="accept({{ $txId }})">
                                    <i class="bi bi-check2"></i> Zatwierdź parę
                                </button>
                            @else
                                <span class="cms-result">Podgląd. Zatwierdzanie wymaga uprawnienia do dopasowań.</span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Silnik zależności --}}
    <section class="cms-engine">
        <div class="cms-section">
            <span class="cms-section__index font-mono">{{ $scanned ? '03' : '02' }}</span>
            <span class="cms-section__title">Silnik zależności</span>
            <span class="cms-section__line"></span>
        </div>
        <p class="cms-engine__lead">
            Źródło kosztu wyznacza kategorię, podkategorię i to, czego koszt dotyczy.
            Po zatwierdzeniu pary operacja z wyciągu przejmuje te pola, chyba że ktoś ustawił je ręcznie.
        </p>
        <div class="cms-legend" aria-hidden="true">
            <span class="cms-legend__node"><i class="bi bi-box-seam"></i> Źródło kosztu</span>
            <span class="cms-legend__wire"></span>
            <span class="cms-legend__node"><i class="bi bi-tags"></i> Kategoria › podkategoria</span>
            <span class="cms-legend__wire"></span>
            <span class="cms-legend__node"><i class="bi bi-crosshair"></i> Dotyczy</span>
            <span class="cms-legend__wire"></span>
            <span class="cms-legend__node is-end"><i class="bi bi-bank"></i> Operacja z wyciągu</span>
        </div>
        <div class="cms-rules">
            @foreach($engine as $g => $group)
                <article class="cms-rule" style="--i: {{ $g }}">
                    <header class="cms-rule__head">
                        <span class="cms-rule__icon"><i class="bi {{ $group['icon'] }}"></i></span>
                        <span class="cms-rule__title">{{ $group['source_label'] }}</span>
                        <span @class(['cms-rule__count', 'font-mono', 'is-live' => $group['total'] > 0]) title="Kosztów z tego źródła w miesiącu">{{ $group['total'] }}</span>
                    </header>
                    <ul class="cms-rule__list">
                        @foreach($group['rules'] as $rule)
                            <li @class(['cms-rule__row', 'is-live' => $rule['count'] > 0])>
                                <span class="cms-rule__when">{{ $rule['when'] }}</span>
                                <span class="cms-rule__to">
                                    <i class="bi bi-arrow-return-right" aria-hidden="true"></i>
                                    @if($group['source'] !== '')
                                        <span class="cms-rule__group">{{ $rule['group'] }} ›</span>
                                    @endif
                                    <span class="cms-rule__leaf">{{ $rule['label'] }}</span>
                                    @if($rule['count'] > 0)
                                        <span class="cms-rule__hits font-mono">{{ $rule['count'] }}</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    <footer class="cms-rule__foot"><i class="bi bi-crosshair"></i> Dotyczy: <b>{{ $group['concernable'] ?? 'całej firmy' }}</b></footer>
                </article>
            @endforeach
        </div>
    </section>

    <style>
        [x-cloak] { display: none !important; }
        .cms { --ok: #34d399; --warn: #fbbf24; --bad: #f87171; --soft: #cbd5e1; --muted: #94a3b8; color: #f1f5f9; display: flex; flex-direction: column; gap: 1rem; }

        .cms-nav { display: flex; align-items: center; gap: .55rem; padding: .55rem .75rem; border: 1px solid var(--glass-border); border-radius: 16px; background: rgba(13, 18, 30, .45); }
        .cms-nav__btn { width: 2rem; height: 2rem; border-radius: 10px; border: 1px solid var(--glass-border); background: rgba(255, 255, 255, .03); color: #f1f5f9; display: inline-flex; align-items: center; justify-content: center; }
        .cms-nav__btn:hover { border-color: rgba(96, 165, 250, .45); background: rgba(59, 130, 246, .12); }
        .cms-nav__label { display: flex; flex-direction: column; align-items: center; flex: 1; text-align: center; }
        .cms-nav__hint { font-size: .62rem; font-weight: 650; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
        .cms-nav__value { font-size: 1.05rem; font-weight: 650; color: #fff; }

        /* ── Scena ─────────────────────────────────────── */
        .cms-theater {
            position: relative; overflow: hidden; isolation: isolate;
            border-radius: 24px; padding: 2rem 1.75rem;
            border: 1px solid rgba(148, 163, 184, .18);
            background: radial-gradient(120% 140% at 50% 0%, rgba(30, 41, 59, .7), rgba(2, 6, 23, .55));
            transition: padding .6s ease;
        }
        .cms-theater::before { content: ""; position: absolute; inset: 0 0 auto; height: 2px; background: linear-gradient(135deg, var(--primary), var(--accent)); }
        .cms-theater__glow { position: absolute; z-index: -1; border-radius: 50%; filter: blur(70px); opacity: .32; pointer-events: none; }
        .cms-theater__glow--a { width: 420px; height: 420px; left: 30%; top: -220px; background: var(--primary); animation: cms-drift 16s ease-in-out infinite alternate; }
        .cms-theater__glow--b { width: 380px; height: 380px; right: 18%; bottom: -240px; background: var(--accent); animation: cms-drift 20s ease-in-out infinite alternate-reverse; }
        @keyframes cms-drift { to { transform: translate(-80px, 40px) scale(1.2); } }
        .cms-theater__grid-bg {
            position: absolute; inset: 0; z-index: -1; opacity: .35; pointer-events: none;
            background-image: linear-gradient(rgba(148, 163, 184, .07) 1px, transparent 1px), linear-gradient(90deg, rgba(148, 163, 184, .07) 1px, transparent 1px);
            background-size: 36px 36px;
            mask-image: radial-gradient(70% 80% at 50% 40%, #000, transparent);
        }
        .cms-theater__grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr) minmax(0, 1fr); gap: 1.75rem; align-items: center; }

        .cms-col { position: relative; overflow: hidden; padding: 1rem; border-radius: 18px; border: 1px solid rgba(148, 163, 184, .14); background: rgba(15, 23, 42, .45); transition: opacity .5s ease, transform .5s ease; }
        .cms-col__head { display: flex; align-items: center; gap: .55rem; font-weight: 650; color: #fff; }
        .cms-col__icon { width: 1.9rem; height: 1.9rem; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; background: rgba(99, 102, 241, .16); border: 1px solid rgba(129, 140, 248, .3); }
        .cms-col__count { margin-left: auto; font-size: 1.35rem; font-weight: 700; color: #fff; }
        .cms-col__hint { font-size: .74rem; color: var(--muted); margin: .15rem 0 .75rem; }
        .cms-ghosts { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .4rem; }
        .cms-ghost {
            display: flex; justify-content: space-between; gap: .5rem; font-size: .8rem; padding: .45rem .6rem; border-radius: 10px;
            background: rgba(148, 163, 184, .06); border: 1px solid rgba(148, 163, 184, .08);
            animation: cms-ghost-in .6s cubic-bezier(.2, .8, .2, 1) both; animation-delay: calc(var(--i) * 80ms + .2s);
        }
        .cms-ghost__label { color: #e2e8f0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
        .cms-ghost__amount { color: #fff; white-space: nowrap; }
        .cms-ghost--empty { color: var(--muted); justify-content: center; }
        @keyframes cms-ghost-in { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        .cms-sweep { position: absolute; left: 0; right: 0; top: -30%; height: 30%; opacity: 0; pointer-events: none; background: linear-gradient(180deg, transparent, rgba(139, 92, 246, .28), rgba(96, 165, 250, .45), transparent); }
        .cms.is-scan .cms-sweep { opacity: 1; animation: cms-sweep 1.4s ease-in-out infinite; }
        .cms.is-scan .cms-col--costs .cms-sweep { animation-delay: .7s; }
        @keyframes cms-sweep { from { top: -30%; } to { top: 100%; } }
        .cms.is-scan .cms-ghost { animation: cms-ghost-pulse 1.4s ease-in-out infinite; animation-delay: calc(var(--i) * 120ms); }
        @keyframes cms-ghost-pulse { 50% { border-color: rgba(139, 92, 246, .55); background: rgba(139, 92, 246, .14); } }

        .cms-beam { position: absolute; top: 50%; height: 2px; width: 12%; opacity: 0; pointer-events: none; background: linear-gradient(90deg, transparent, var(--primary), var(--accent), transparent); background-size: 200% 100%; }
        .cms-beam--l { left: 30%; }
        .cms-beam--r { right: 30%; transform: scaleX(-1); }
        .cms.is-scan .cms-beam { opacity: 1; animation: cms-beam .9s linear infinite; }
        @keyframes cms-beam { from { background-position: 200% 0; } to { background-position: -200% 0; } }

        .cms-core { display: flex; flex-direction: column; align-items: center; text-align: center; gap: 1.1rem; min-width: 0; }
        .cms-bots { display: flex; align-items: center; gap: 1rem; }
        .cms-bot { display: flex; flex-direction: column; align-items: center; gap: .15rem; transition: transform .8s cubic-bezier(.2, .8, .2, 1); }
        .cms-bot__name { font-weight: 700; color: #fff; margin-top: .3rem; }
        .cms-bot__role { font-size: .72rem; color: var(--muted); }
        .cms.is-scan .cms-bot--impek { transform: translateX(-10px) rotate(-4deg); }
        .cms.is-scan .cms-bot--edi { transform: translateX(10px) rotate(4deg); }
        .cms-bots__spark { width: 2.4rem; height: 2.4rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; color: #fff; border: 1px solid rgba(129, 140, 248, .35); background: rgba(99, 102, 241, .14); }
        .cms.is-scan .cms-bots__spark { animation: cms-spin 1.2s linear infinite; box-shadow: 0 0 24px rgba(139, 92, 246, .6); }
        @keyframes cms-spin { to { transform: rotate(360deg); } }

        .cms-eyebrow { display: inline-flex; align-items: center; gap: .5rem; font-size: .7rem; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; color: var(--soft); }
        .cms-eyebrow__dot { width: .5rem; height: .5rem; border-radius: 50%; background: var(--ok); animation: cms-pulse 2.4s ease-out infinite; }
        @keyframes cms-pulse { 0% { box-shadow: 0 0 0 0 rgba(52, 211, 153, .55); } 70%, 100% { box-shadow: 0 0 0 10px rgba(52, 211, 153, 0); } }
        .cms-headline { margin-top: .35rem; font-size: clamp(1.7rem, 3.2vw, 2.6rem); font-weight: 700; line-height: 1.05; letter-spacing: -.03em; color: #fff; }
        .cms-lead { margin: .7rem auto 0; max-width: 34rem; color: var(--soft); font-size: .98rem; }
        .cms-cta {
            position: relative; overflow: hidden; margin-top: 1.1rem;
            display: inline-flex; align-items: center; gap: .55rem;
            padding: .85rem 1.6rem; border: 0; border-radius: 14px;
            font-weight: 700; font-size: 1rem; color: #fff;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            box-shadow: 0 14px 40px -14px rgba(139, 92, 246, .8);
            transition: transform .2s ease, box-shadow .2s ease;
        }
        .cms-cta:hover { transform: translateY(-2px); box-shadow: 0 18px 46px -12px rgba(139, 92, 246, .95); }
        .cms-cta:disabled { opacity: .5; transform: none; }
        .cms-cta__shine { position: absolute; inset: 0; background: linear-gradient(110deg, transparent 30%, rgba(255, 255, 255, .35) 50%, transparent 70%); transform: translateX(-120%); animation: cms-shine 3.2s ease-in-out infinite; }
        @keyframes cms-shine { 60%, 100% { transform: translateX(120%); } }
        .cms-warn { margin-top: .75rem; font-size: .82rem; color: var(--warn); }

        .cms-steps { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .55rem; text-align: left; width: 100%; max-width: 26rem; }
        .cms-steps li {
            display: flex; align-items: center; gap: .65rem; padding: .55rem .75rem; border-radius: 12px; font-size: .9rem; color: #e2e8f0;
            border: 1px solid rgba(148, 163, 184, .14); background: rgba(15, 23, 42, .5);
            opacity: 0; animation: cms-step .5s ease forwards; animation-delay: var(--d);
        }
        .cms-steps li i { color: #a5b4fc; }
        .cms-steps li b { color: #fff; }
        .cms-steps li::after { content: "✓"; font-weight: 700; margin-left: auto; color: var(--ok); opacity: 0; animation: cms-step .3s ease forwards; animation-delay: calc(var(--d) + .6s); }
        @keyframes cms-step { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }

        .cms-done { display: flex; flex-direction: column; align-items: center; gap: .25rem; animation: cms-step .6s ease both; }
        .cms-done__big { font-size: 4rem; font-weight: 700; line-height: 1; color: #fff; letter-spacing: -.05em; text-shadow: 0 0 40px rgba(139, 92, 246, .55); }
        .cms-done__text { color: var(--soft); }
        .cms-rescan { margin-top: .5rem; border: 1px solid rgba(148, 163, 184, .25); background: rgba(255, 255, 255, .04); color: #e2e8f0; border-radius: 10px; padding: .35rem .8rem; font-size: .82rem; font-weight: 600; }
        .cms-rescan:hover { color: #fff; border-color: rgba(139, 92, 246, .5); }
        .cms.is-done .cms-theater { padding: 1.25rem 1.5rem; }

        /* ── Wyniki ────────────────────────────────────── */
        .cms-results { display: flex; flex-direction: column; gap: .9rem; }
        .cms-bar { position: sticky; top: .5rem; z-index: 5; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding: .65rem .9rem; border-radius: 16px; border: 1px solid rgba(148, 163, 184, .18); background: rgba(13, 18, 30, .88); box-shadow: 0 10px 30px -18px rgba(0, 0, 0, .8); }
        .cms-bar__stats { display: flex; flex-wrap: wrap; gap: 1.1rem; }
        .cms-stat { display: inline-flex; align-items: center; gap: .4rem; color: var(--soft); font-size: .88rem; }
        .cms-stat b { color: #fff; font-size: 1.05rem; }
        .cms-stat__dot { width: .55rem; height: .55rem; border-radius: 50%; }
        .cms-stat__dot.is-pending { background: #818cf8; } .cms-stat__dot.is-ok { background: var(--ok); } .cms-stat__dot.is-bad { background: var(--bad); }
        .cms-bulk { border: 1px solid rgba(52, 211, 153, .45); background: rgba(52, 211, 153, .14); color: #d1fae5; border-radius: 11px; padding: .45rem .9rem; font-weight: 650; font-size: .86rem; }
        .cms-bulk:hover { background: rgba(52, 211, 153, .24); color: #fff; }

        .cms-empty { display: flex; align-items: center; gap: 1rem; padding: 1.25rem 1.5rem; border-radius: 18px; border: 1px dashed rgba(148, 163, 184, .3); }
        .cms-empty__title { font-weight: 650; color: #fff; }
        .cms-empty__text { font-size: .86rem; color: var(--soft); }

        .cms-pairs { display: flex; flex-direction: column; gap: .9rem; }
        .cms-pair {
            position: relative; padding: 1.1rem 1.2rem; border-radius: 20px;
            border: 1px solid rgba(148, 163, 184, .16);
            background: linear-gradient(160deg, rgba(30, 41, 59, .5), rgba(15, 23, 42, .35));
            animation: cms-pair-in .7s cubic-bezier(.2, .8, .2, 1) both; animation-delay: calc(var(--i) * 90ms);
            transition: border-color .3s ease, box-shadow .3s ease, opacity .3s ease;
        }
        .cms-pair:hover { border-color: rgba(139, 92, 246, .38); box-shadow: 0 20px 44px -24px rgba(139, 92, 246, .6); }
        @keyframes cms-pair-in { from { opacity: 0; transform: translateY(18px) scale(.985); } to { opacity: 1; transform: none; } }
        .cms-pair.is-accepted { border-color: rgba(52, 211, 153, .5); box-shadow: 0 0 0 1px rgba(52, 211, 153, .25), 0 22px 50px -26px rgba(52, 211, 153, .6); animation: cms-lock .7s cubic-bezier(.2, .8, .2, 1) both; }
        @keyframes cms-lock { 0% { transform: scale(.98); } 50% { transform: scale(1.01); } 100% { transform: none; } }
        .cms-pair.is-rejected { opacity: .55; animation: none; }

        .cms-pair__grid { display: grid; grid-template-columns: minmax(0, 1fr) 8.5rem minmax(0, 1fr); align-items: stretch; gap: .5rem; }
        .cms-side { position: relative; display: flex; flex-direction: column; gap: .2rem; padding: .85rem 1rem; border-radius: 14px; border: 1px solid rgba(148, 163, 184, .12); background: rgba(15, 23, 42, .45); min-width: 0; }
        .cms-side--bank { animation: cms-from-left .7s cubic-bezier(.2, .8, .2, 1) both; animation-delay: calc(var(--i) * 90ms + .1s); }
        .cms-side--cost { animation: cms-from-right .7s cubic-bezier(.2, .8, .2, 1) both; animation-delay: calc(var(--i) * 90ms + .1s); }
        @keyframes cms-from-left { from { opacity: 0; transform: translateX(-24px); } to { opacity: 1; transform: none; } }
        @keyframes cms-from-right { from { opacity: 0; transform: translateX(24px); } to { opacity: 1; transform: none; } }
        .cms-side__tag { font-size: .7rem; font-weight: 650; letter-spacing: .04em; color: var(--muted); text-transform: uppercase; }
        .cms-side__title { font-weight: 650; color: #fff; font-size: 1rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cms-side__meta { font-size: .82rem; color: var(--soft); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cms-side__foot { margin-top: auto; padding-top: .45rem; display: flex; align-items: baseline; justify-content: space-between; gap: .5rem; }
        .cms-side__date { font-size: .78rem; color: var(--muted); }
        .cms-side__amount { font-size: 1.3rem; font-weight: 700; color: #fff; white-space: nowrap; }
        .cms-side__amount small { font-size: .62em; color: var(--soft); }
        .cms-side__diff { align-self: flex-end; font-size: .72rem; color: var(--warn); }

        .cms-link { position: relative; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .35rem; }
        .cms-link__wire { position: absolute; left: -.5rem; right: -.5rem; top: 50%; height: 2px; transform: translateY(-50%); z-index: 0; background: linear-gradient(90deg, rgba(96, 165, 250, .2), var(--primary), var(--accent), rgba(168, 85, 247, .2)); background-size: 200% 100%; animation: cms-beam 2.4s linear infinite; }
        .cms-link__ring { position: relative; z-index: 1; width: 4.3rem; height: 4.3rem; border-radius: 50%; background: #0b1222; box-shadow: 0 0 0 6px rgba(11, 18, 34, .9); }
        .cms-link__ring svg { width: 100%; height: 100%; transform: rotate(-90deg); }
        .cms-link__track { fill: none; stroke: rgba(148, 163, 184, .16); stroke-width: 6; }
        .cms-link__bar { fill: none; stroke-width: 6; stroke-linecap: round; stroke: #818cf8; stroke-dasharray: 100; stroke-dashoffset: calc(100 - var(--p)); animation: cms-ring 1.3s cubic-bezier(.22, 1, .36, 1) both; animation-delay: calc(var(--i) * 90ms + .3s); }
        @keyframes cms-ring { from { stroke-dashoffset: 100; } }
        .cms-link.is-high .cms-link__bar { stroke: var(--ok); filter: drop-shadow(0 0 5px rgba(52, 211, 153, .7)); }
        .cms-link.is-mid .cms-link__bar { stroke: #818cf8; }
        .cms-link.is-low .cms-link__bar { stroke: var(--warn); }
        .cms-link__pct { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: 1.15rem; font-weight: 700; color: #fff; }
        .cms-link__pct small { font-size: .6em; color: var(--soft); }
        .cms-link__by { position: relative; z-index: 1; display: inline-flex; align-items: center; gap: .3rem; font-size: .72rem; font-weight: 650; color: #e2e8f0; padding: .15rem .5rem .15rem .25rem; border-radius: 999px; background: #0b1222; border: 1px solid rgba(148, 163, 184, .2); }

        .cms-why { list-style: none; margin: .8rem 0 0; padding: 0; display: flex; flex-wrap: wrap; gap: .4rem; }
        .cms-why__chip { display: inline-flex; align-items: center; gap: .35rem; font-size: .78rem; font-weight: 600; color: #e2e8f0; padding: .28rem .65rem; border-radius: 999px; border: 1px solid rgba(129, 140, 248, .3); background: rgba(99, 102, 241, .12); animation: cms-step .4s ease both; animation-delay: calc(var(--i) * 90ms + .5s + var(--j) * 80ms); }
        .cms-why__chip i { color: #a5b4fc; }
        .cms-why__chip.is-amount, .cms-why__chip.is-iban, .cms-why__chip.is-person { border-color: rgba(52, 211, 153, .35); background: rgba(52, 211, 153, .1); }
        .cms-why__chip.is-amount i, .cms-why__chip.is-iban i, .cms-why__chip.is-person i { color: var(--ok); }
        .cms-why__chip.is-amount-near { border-color: rgba(251, 191, 36, .35); background: rgba(251, 191, 36, .08); }
        .cms-why__chip.is-amount-near i { color: var(--warn); }

        .cms-inherit { margin-top: .8rem; padding: .7rem .85rem; border-radius: 14px; border: 1px dashed rgba(148, 163, 184, .22); background: rgba(2, 6, 23, .3); }
        .cms-inherit__label { display: block; font-size: .68rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); margin-bottom: .45rem; }
        .cms-inherit__flow { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
        .cms-arrow { color: var(--muted); font-size: .8rem; }
        .cms-node { display: inline-flex; flex-wrap: wrap; align-items: center; gap: .35rem; padding: .35rem .7rem; border-radius: 10px; font-size: .84rem; color: #e2e8f0; border: 1px solid rgba(148, 163, 184, .2); background: rgba(15, 23, 42, .6); }
        .cms-node i { color: #a5b4fc; }
        .cms-node__k { font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); }
        .cms-node__g { color: var(--soft); }
        .cms-node__sep { font-size: .65rem; color: var(--muted) !important; }
        .cms-node__v { font-weight: 650; color: #fff; }
        .cms-node__note { font-size: .74rem; color: var(--warn); }
        .cms-node.is-set { border-color: rgba(52, 211, 153, .45); box-shadow: inset 0 0 0 1px rgba(52, 211, 153, .12); }
        .cms-node.is-set .cms-node__v::after { content: "nowe"; margin-left: .45rem; font-size: .62rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: #052e1f; background: var(--ok); padding: .05rem .35rem; border-radius: 6px; vertical-align: middle; }
        .cms-node.is-kept { border-color: rgba(251, 191, 36, .35); }

        .cms-pair__actions { margin-top: .85rem; display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: .5rem; }
        .cms-btn { display: inline-flex; align-items: center; gap: .4rem; border-radius: 11px; padding: .5rem 1rem; font-weight: 650; font-size: .88rem; transition: transform .15s ease, background .2s ease, border-color .2s ease; }
        .cms-btn:hover { transform: translateY(-1px); }
        .cms-btn--ghost { border: 1px solid rgba(148, 163, 184, .28); background: rgba(255, 255, 255, .03); color: #e2e8f0; }
        .cms-btn--ghost:hover { color: #fff; border-color: rgba(148, 163, 184, .5); }
        .cms-btn--go { border: 1px solid rgba(52, 211, 153, .55); background: rgba(52, 211, 153, .18); color: #ecfdf5; }
        .cms-btn--go:hover { background: rgba(52, 211, 153, .3); color: #fff; }
        .cms-stamp { display: inline-flex; align-items: center; gap: .4rem; font-weight: 700; color: var(--ok); padding: .35rem .75rem; border-radius: 10px; border: 1px solid rgba(52, 211, 153, .45); background: rgba(52, 211, 153, .12); animation: cms-stamp .5s cubic-bezier(.2, 1.6, .4, 1) both; }
        .cms-stamp.is-off { color: var(--bad); border-color: rgba(248, 113, 113, .4); background: rgba(248, 113, 113, .1); }
        @keyframes cms-stamp { from { opacity: 0; transform: scale(1.6) rotate(-6deg); } to { opacity: 1; transform: none; } }
        .cms-result { margin-right: auto; order: -1; font-size: .86rem; color: var(--soft); }
        .cms-pair.is-accepted .cms-result { color: #fff; font-weight: 600; }
        .cms-fail { margin-right: auto; font-size: .84rem; color: var(--bad); }

        /* ── Silnik ────────────────────────────────────── */
        .cms-engine { display: flex; flex-direction: column; gap: .85rem; margin-top: .5rem; }
        .cms-section { display: flex; align-items: center; gap: .75rem; }
        .cms-section__index { font-size: .75rem; color: var(--muted); }
        .cms-section__title { font-size: 1.05rem; font-weight: 650; color: #fff; white-space: nowrap; }
        .cms-section__line { flex: 1; height: 1px; background: linear-gradient(90deg, rgba(148, 163, 184, .3), transparent); }
        .cms-engine__lead { margin: 0; color: var(--soft); max-width: 52rem; }
        .cms-legend { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .cms-legend__node { display: inline-flex; align-items: center; gap: .4rem; padding: .4rem .75rem; border-radius: 999px; font-size: .82rem; font-weight: 600; color: #e2e8f0; border: 1px solid rgba(148, 163, 184, .22); background: rgba(15, 23, 42, .5); }
        .cms-legend__node.is-end { border-color: rgba(52, 211, 153, .45); }
        .cms-legend__wire { width: 2.5rem; height: 2px; background: linear-gradient(90deg, var(--primary), var(--accent)); background-size: 200% 100%; animation: cms-beam 2s linear infinite; border-radius: 2px; }
        .cms-rules { display: grid; grid-template-columns: repeat(auto-fill, minmax(17rem, 1fr)); gap: .85rem; align-items: start; }
        .cms-rule { display: flex; flex-direction: column; gap: .6rem; padding: 1rem 1.05rem; border-radius: 18px; border: 1px solid rgba(148, 163, 184, .16); background: linear-gradient(160deg, rgba(30, 41, 59, .45), rgba(15, 23, 42, .3)); animation: cms-pair-in .6s ease both; animation-delay: calc(var(--i) * 70ms); }
        .cms-rule__head { display: flex; align-items: center; gap: .55rem; }
        .cms-rule__icon { width: 2.1rem; height: 2.1rem; border-radius: 11px; display: inline-flex; align-items: center; justify-content: center; color: #fff; background: rgba(99, 102, 241, .16); border: 1px solid rgba(129, 140, 248, .3); }
        .cms-rule__title { font-weight: 650; color: #fff; }
        .cms-rule__count { margin-left: auto; min-width: 1.9rem; text-align: center; font-size: .8rem; padding: .1rem .45rem; border-radius: 999px; color: var(--muted); background: rgba(148, 163, 184, .1); }
        .cms-rule__count.is-live { color: #052e1f; background: var(--ok); font-weight: 700; }
        .cms-rule__list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .3rem; }
        .cms-rule__row { display: flex; flex-direction: column; gap: .1rem; padding: .4rem .55rem; border-radius: 10px; font-size: .8rem; border: 1px solid transparent; transition: background .2s ease, border-color .2s ease; }
        .cms-rule__row:hover { background: rgba(148, 163, 184, .06); }
        .cms-rule__row.is-live { border-color: rgba(52, 211, 153, .3); background: rgba(52, 211, 153, .06); }
        .cms-rule__when { color: var(--soft); }
        .cms-rule__to { display: flex; flex-wrap: wrap; align-items: baseline; gap: .3rem; padding-left: .2rem; }
        .cms-rule__to > i { color: #818cf8; font-size: .75rem; }
        .cms-rule__row.is-live .cms-rule__to > i { color: var(--ok); }
        .cms-rule__leaf { color: #fff; font-weight: 650; }
        .cms-rule__group { color: var(--muted); font-weight: 500; }
        .cms-rule__hits { margin-left: auto; font-size: .72rem; font-weight: 700; color: #052e1f; background: var(--ok); padding: 0 .4rem; border-radius: 6px; }
        .cms-rule__foot { margin-top: auto; padding-top: .5rem; border-top: 1px solid rgba(148, 163, 184, .1); font-size: .8rem; color: var(--soft); }
        .cms-rule__foot b { color: #fff; }
        .cms-rule__foot i { color: #a5b4fc; }

        @media (max-width: 1199.98px) {
            .cms-theater__grid { grid-template-columns: 1fr 1fr; }
            .cms-core { grid-column: 1 / -1; order: -1; }
            .cms-beam { display: none; }
        }
        @media (max-width: 767.98px) {
            .cms-theater { padding: 1.35rem 1rem; }
            .cms-theater__grid { grid-template-columns: 1fr; }
            .cms.is-done .cms-col { display: none; }
            .cms-pair__grid { grid-template-columns: 1fr; }
            .cms-link { flex-direction: row; padding: .25rem 0; }
            .cms-link__wire { left: 50%; right: auto; top: -.5rem; bottom: -.5rem; width: 2px; height: auto; transform: translateX(-50%); }
            .cms-pair__actions { justify-content: stretch; }
            .cms-pair__actions .cms-btn { flex: 1; justify-content: center; }
        }
        @media (prefers-reduced-motion: reduce) {
            .cms *, .cms *::before, .cms *::after { animation: none !important; transition: none !important; }
            .cms-steps li, .cms-steps li::after { opacity: 1; }
        }
    </style>
</div>
