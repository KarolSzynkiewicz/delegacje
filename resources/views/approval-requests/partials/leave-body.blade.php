@php
    $leaveRequest->loadMissing(['user', 'approvals.decidedBy']);
    $path = $leaveRequest->approvalPath();
    $statusLabel = match ($leaveRequest->status) {
        \App\Enums\OfficeLeaveRequestStatus::Approved => 'Zatwierdzone',
        \App\Enums\OfficeLeaveRequestStatus::Rejected => 'Odrzucone',
        default => 'Oczekuje',
    };
    $statusTone = match ($leaveRequest->status) {
        \App\Enums\OfficeLeaveRequestStatus::Approved => 'ok',
        \App\Enums\OfficeLeaveRequestStatus::Rejected => 'no',
        default => 'wait',
    };
@endphp

<style>
    .ol-card { border: 1px solid var(--glass-border); border-radius: 20px; background: rgba(10, 14, 26, 0.72); overflow: hidden; margin-bottom: 1rem; }
    .ol-card__bar { height: 3px; background: linear-gradient(90deg, var(--primary), var(--accent)); }
    .ol-card__body { padding: 1.15rem 1.2rem 1.2rem; }
    .ol-card__head { display: flex; align-items: flex-start; justify-content: space-between; gap: .85rem; margin-bottom: 1.15rem; }
    .ol-card__who { display: flex; align-items: center; gap: .75rem; min-width: 0; }
    .ol-card__avatar { width: 2.6rem; height: 2.6rem; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; background: rgba(99, 102, 241, 0.28); color: #e0e7ff; font-weight: 700; flex-shrink: 0; }
    .ol-card__title { font-size: 1.05rem; font-weight: 650; margin: 0; line-height: 1.25; }
    .ol-card__meta { color: var(--text-muted); font-size: .78rem; margin: .15rem 0 0; }
    .ol-card__status { display: inline-flex; align-items: center; gap: .4rem; border-radius: 999px; padding: .28rem .65rem; font-size: .78rem; font-weight: 600; white-space: nowrap; }
    .ol-card__status--wait { background: rgba(245, 158, 11, 0.14); color: #fbbf24; }
    .ol-card__status--ok { background: rgba(16, 185, 129, 0.14); color: #34d399; }
    .ol-card__status--no { background: rgba(248, 113, 113, 0.14); color: #f87171; }
    .ol-card__status i { font-size: .55rem; }
    .ol-card__facts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; margin-bottom: 1rem; }
    .ol-card__fact span { display: block; color: var(--text-muted); font-size: .74rem; margin-bottom: .2rem; }
    .ol-card__fact strong { font-size: .95rem; font-weight: 650; }
    .ol-card__note { border-left: 3px solid #6366f1; padding: .15rem 0 .15rem .8rem; margin: 0 0 1.15rem; }
    .ol-card__note span { display: block; color: var(--text-muted); font-size: .74rem; margin-bottom: .15rem; }
    .ol-card__note p { margin: 0; }
    .ol-path__label, .ol-decide__label { color: var(--text-muted); font-size: .7rem; letter-spacing: .08em; text-transform: uppercase; margin: 0 0 .75rem; }
    .ol-path { list-style: none; margin: 0; padding: 0; }
    .ol-path li { display: grid; grid-template-columns: 1.55rem 1fr; gap: .8rem; position: relative; padding-bottom: .75rem; }
    .ol-path li:last-child { padding-bottom: 0; }
    .ol-path li:not(:last-child)::before { content: ''; position: absolute; left: .72rem; top: 1.7rem; bottom: 0; width: 1px; background: rgba(148, 163, 184, 0.22); }
    .ol-path__mark { width: 1.45rem; height: 1.45rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: .74rem; margin-top: .55rem; }
    .ol-path__mark--done { background: rgba(16, 185, 129, 0.18); color: #34d399; }
    .ol-path__mark--current { background: rgba(245, 158, 11, 0.18); color: #fbbf24; }
    .ol-path__mark--todo { background: rgba(148, 163, 184, 0.12); color: #94a3b8; }
    .ol-path__mark--rejected { background: rgba(248, 113, 113, 0.16); color: #f87171; }
    .ol-path__card { border: 1px solid rgba(148, 163, 184, 0.12); border-radius: 14px; padding: .7rem .8rem; background: rgba(15, 23, 42, 0.42); }
    .ol-path__card--current { border-color: rgba(245, 158, 11, 0.28); background: rgba(245, 158, 11, 0.06); }
    .ol-path__card--rejected { border-color: rgba(248, 113, 113, 0.28); }
    .ol-path__row { display: flex; align-items: flex-start; justify-content: space-between; gap: .75rem; }
    .ol-path__who { min-width: 0; }
    .ol-path__title { font-weight: 650; font-size: .94rem; line-height: 1.3; }
    .ol-path__detail { color: var(--text-muted); font-size: .74rem; white-space: nowrap; padding-top: .12rem; }
    .ol-path__as { display: flex; align-items: center; gap: .4rem; flex-wrap: wrap; margin-top: .35rem; }
    .ol-path__as-label { color: var(--text-muted); font-size: .72rem; }
    .ol-path__people { display: flex; flex-direction: column; gap: .45rem; margin-top: .55rem; }
    .ol-path__person { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; }
    .ol-path__person--decided .ol-path__name { color: #e2e8f0; }
    .ol-path__avatar { width: 1.45rem; height: 1.45rem; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; background: rgba(99, 102, 241, 0.22); color: #e0e7ff; font-size: .62rem; font-weight: 700; flex-shrink: 0; }
    .ol-path__name { font-size: .84rem; font-weight: 600; }
    .ol-path__role { display: inline-flex; align-items: center; gap: .3rem; border-radius: 999px; padding: .14rem .52rem; font-size: .7rem; font-weight: 650; }
    .ol-path__role--blue { background: rgba(59, 130, 246, 0.16); color: #93c5fd; }
    .ol-path__role--violet { background: rgba(168, 85, 247, 0.16); color: #d8b4fe; }
    .ol-path__role--gold { background: rgba(245, 158, 11, 0.16); color: #fbbf24; }
    .ol-path__or { color: var(--text-muted); font-size: .68rem; font-weight: 700; letter-spacing: .08em; padding-left: 1.95rem; }
    .ol-decide textarea { min-height: 5.2rem; resize: vertical; }
    .ol-decide__row { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; }
    .ol-decide__hint { margin-left: auto; color: var(--text-muted); font-size: .78rem; }
    @media (max-width: 575.98px) {
        .ol-card__facts { grid-template-columns: 1fr; }
        .ol-path__row { flex-direction: column; gap: .25rem; }
        .ol-path__detail { white-space: normal; }
        .ol-decide__hint { margin-left: 0; width: 100%; }
    }
</style>

<article class="ol-card cl-reveal">
    <div class="ol-card__bar"></div>
    <div class="ol-card__body">
        <div class="ol-card__head">
            <div class="ol-card__who">
                <div class="ol-card__avatar">{{ $leaveRequest->requesterInitials() }}</div>
                <div>
                    <h3 class="ol-card__title">{{ $leaveRequest->cardTitle() }}</h3>
                    <p class="ol-card__meta">Kategoria: Urlop · {{ $leaveRequest->status->label() }}</p>
                </div>
            </div>
            <span class="ol-card__status ol-card__status--{{ $statusTone }}">
                <i class="bi bi-circle-fill"></i>
                {{ $statusLabel }}
            </span>
        </div>

        <div class="ol-card__facts">
            <div class="ol-card__fact">
                <span>Termin</span>
                <strong class="font-mono">{{ $leaveRequest->cardRangeLabel() }}</strong>
            </div>
            <div class="ol-card__fact">
                <span>Dni robocze</span>
                <strong>{{ $leaveRequest->daysLabel() }}</strong>
            </div>
            <div class="ol-card__fact">
                <span>Typ</span>
                <strong>{{ $leaveRequest->type->label() }}</strong>
            </div>
        </div>

        @if(filled($leaveRequest->notes))
            <div class="ol-card__note">
                <span>Uwagi wnioskodawcy</span>
                <p>{{ $leaveRequest->notes }}</p>
            </div>
        @endif

        <h4 class="ol-path__label">Ścieżka zatwierdzenia</h4>
        <ol class="ol-path">
            @foreach($path as $node)
                <li>
                    <span class="ol-path__mark ol-path__mark--{{ $node['state'] }}">
                        @if($node['state'] === 'done')
                            <i class="bi bi-check-lg"></i>
                        @elseif($node['state'] === 'current')
                            <i class="bi bi-hourglass-split"></i>
                        @elseif($node['state'] === 'rejected')
                            <i class="bi bi-x-lg"></i>
                        @else
                            <i class="bi bi-check-lg"></i>
                        @endif
                    </span>
                    @php
                        $people = $node['people'] ?? [];
                        $singlePerson = count($people) === 1 ? $people[0] : null;
                    @endphp
                    <div class="ol-path__card ol-path__card--{{ $node['state'] }}">
                        <div class="ol-path__row">
                            <div class="ol-path__who">
                                <div class="ol-path__title">{{ $node['title'] }}</div>
                                @if($singlePerson && $singlePerson['role'])
                                    <div class="ol-path__as">
                                        <span class="ol-path__as-label">jako</span>
                                        <span class="ol-path__role ol-path__role--{{ $singlePerson['tone'] }}">
                                            @if($singlePerson['code'] && $singlePerson['code'] !== $singlePerson['role']){{ $singlePerson['code'] }} · @endif{{ $singlePerson['role'] }}
                                        </span>
                                    </div>
                                @endif
                            </div>
                            <div class="ol-path__detail">{{ $node['detail'] }}</div>
                        </div>
                        @if(count($people) > 1)
                            <div class="ol-path__people">
                                @foreach($people as $personIndex => $person)
                                    @if($personIndex > 0)
                                        <div class="ol-path__or">LUB</div>
                                    @endif
                                    <div class="ol-path__person {{ ! empty($person['decided']) ? 'ol-path__person--decided' : '' }}">
                                        <span class="ol-path__avatar">{{ mb_strtoupper(mb_substr($person['name'], 0, 1)) }}</span>
                                        <span class="ol-path__name">{{ $person['name'] }}</span>
                                        @if($person['role'])
                                            <span class="ol-path__as-label">jako</span>
                                            <span class="ol-path__role ol-path__role--{{ $person['tone'] }}">
                                                @if($person['code'] && $person['code'] !== $person['role']){{ $person['code'] }} · @endif{{ $person['role'] }}
                                            </span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</article>

@if($approval->attachments->isNotEmpty())
    <x-ui.card class="mb-4">
        <h3 class="fs-6 fw-semibold text-uppercase text-muted mb-3" style="letter-spacing:.05em;">Załącznik</h3>
        <x-attachment-list :attachments="$approval->attachments" />
    </x-ui.card>
@endif

@if($canDecide && ! $approval->isDecided())
    <section class="ol-card ol-decide cl-reveal">
        <div class="ol-card__body">
            <h4 class="ol-decide__label">Decyzja</h4>
            @if($embedded)
                <textarea id="plan-approval-comment"
                          class="form-control mb-3"
                          rows="3"
                          maxlength="5000"
                          wire:model="approvalComment"
                          placeholder="Uzasadnienie (opcjonalnie) · dlaczego zatwierdzasz albo odrzucasz?"></textarea>
                @error('approvalComment')
                    <div class="invalid-feedback d-block mb-2">{{ $message }}</div>
                @enderror
                <div class="ol-decide__row">
                    <x-ui.button variant="success" type="button" wire:click="decideOpenApproval('approved')">
                        <i class="bi bi-check-lg me-1"></i>Zatwierdź
                    </x-ui.button>
                    <x-ui.button variant="danger" type="button" wire:click="decideOpenApproval('rejected')">
                        <i class="bi bi-x-lg me-1"></i>Odrzuć
                    </x-ui.button>
                    <span class="ol-decide__hint">Wnioskodawca dostanie powiadomienie</span>
                </div>
            @else
                <form action="{{ route('approval-requests.decide', $approval) }}" method="POST">
                    @csrf
                    <textarea id="approval-comment"
                              name="comment"
                              class="form-control mb-3"
                              rows="3"
                              placeholder="Uzasadnienie (opcjonalnie) · dlaczego zatwierdzasz albo odrzucasz?">{{ old('comment') }}</textarea>
                    @error('comment')
                        <div class="invalid-feedback d-block mb-2">{{ $message }}</div>
                    @enderror
                    <div class="ol-decide__row">
                        <x-ui.button variant="success" type="submit" name="decision" value="approved">
                            <i class="bi bi-check-lg me-1"></i>Zatwierdź
                        </x-ui.button>
                        <x-ui.button variant="danger" type="submit" name="decision" value="rejected">
                            <i class="bi bi-x-lg me-1"></i>Odrzuć
                        </x-ui.button>
                        <span class="ol-decide__hint">Wnioskodawca dostanie powiadomienie</span>
                    </div>
                </form>
            @endif
        </div>
    </section>
@endif

@if($showComments)
    <x-comments :commentable="$approval" :embedded="$embedded" />
@endif
