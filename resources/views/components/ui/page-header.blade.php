@props([
    'title' => '',
    'phone' => false,
    'mobile' => 'menu', // menu = hamburger na telefonie, inline = akcja zawsze widoczna
])

@php
    $hasSlot = isset($slot) && trim($slot);
    $hasLeft = isset($left);
    $hasRight = isset($right) || $hasSlot;
    $hasActions = $hasLeft || $hasRight;
@endphp

{{--
  Desktop: tytuł na górze, akcje pod spodem.
  Mobile / phone: tytuł + hamburger po prawej; opcje z przycisków
  rozwijają się pod spodem (drugie menu, obok hamburgera navbaru).
--}}
<div
    @class([
        'ui-page-header',
        'ui-page-header--has-left' => $hasLeft,
        'ui-page-header--has-right' => $hasRight,
        'ui-page-header--phone' => $phone,
        'ui-page-header--inline' => $mobile === 'inline',
    ])
    @if($hasActions)
        x-data="{ optsOpen: false }"
        @keydown.escape.window="optsOpen = false"
        @click.outside="optsOpen = false"
    @endif
>
    <div class="ui-page-header__bar">
        <div class="ui-page-header__title" x-data="{ heading: @js($title) }" @task-title-updated.window="heading = $event.detail.name ?? $event.detail[0] ?? heading">
            <h2 class="ui-page-header__heading mb-0" x-text="heading">{{ $title }}</h2>
        </div>

        @if($hasActions && $mobile !== 'inline')
            <button
                type="button"
                class="ui-page-header__menu-btn"
                @click="optsOpen = !optsOpen"
                :aria-expanded="optsOpen"
                aria-label="Opcje strony"
            >
                <span class="navbar-toggler-icon"></span>
            </button>
        @endif
    </div>

    @if($hasActions)
        <div
            class="ui-page-header__actions"
            :class="{ 'is-open': optsOpen }"
        >
            @isset($left)
                <div class="ui-page-header__left">{{ $left }}</div>
            @endisset

            @if($hasRight)
                <div class="ui-page-header__right">
                    @isset($right)
                        {{ $right }}
                    @endisset
                    @if($hasSlot)
                        {{ $slot }}
                    @endif
                </div>
            @endif
        </div>
    @endif
</div>

{{-- Vite bywa wyłączony — hamburger i panel muszą działać bez rebuildu. --}}
<style>
    .ui-page-header__menu-btn { display: none; }
    .ui-page-header--phone .ui-page-header__menu-btn { display: inline-flex; }
    .ui-page-header--phone .ui-page-header__actions { display: none; }
    .ui-page-header--phone .ui-page-header__actions.is-open { display: flex; }
    .ui-page-header--inline .ui-page-header__menu-btn { display: none !important; }
    @media (max-width: 767.98px) {
        .ui-page-header__menu-btn { display: inline-flex; }
        .ui-page-header__actions { display: none; }
        .ui-page-header__actions.is-open { display: flex; }
        .ui-page-header--inline .ui-page-header__menu-btn { display: none !important; }
        .ui-page-header--inline .ui-page-header__actions {
            display: flex !important;
            padding: 0 !important;
            border: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
        }
        .ui-page-header--inline .ui-page-header__right .btn-primary {
            width: 100% !important;
            justify-content: center !important;
            text-align: center !important;
            min-height: 2.75rem !important;
            padding: 0.65rem 1rem !important;
            border-radius: 12px !important;
            background: linear-gradient(135deg, var(--primary), var(--accent)) !important;
            color: #fff !important;
            -webkit-text-fill-color: #fff !important;
            font-weight: 600 !important;
            box-shadow: 0 4px 15px rgba(59, 130, 246, 0.35) !important;
        }
    }
</style>
