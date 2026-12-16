<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'ChronoLogic') }}</title>

        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
        <link rel="alternate icon" href="{{ asset('favicon.svg') }}">
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        @auth
            @if (config('webpush.vapid.public_key'))
                <meta name="vapid-public-key" content="{{ config('webpush.vapid.public_key') }}">
            @endif
        @endauth

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Space+Grotesk:wght@300..700&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    @php
        $edgeToEdge = $edgeToEdge ?? false;
        $fullWidth = $fullWidth ?? false;
        $embed = request()->boolean('embed');
    @endphp
    <body @class(['min-vh-100', 'app-embed' => $embed])>
        <div class="min-vh-100 d-flex flex-column position-relative">
            @unless($embed)
                @include('layouts.navigation')
            @endunless

            <div class="flex-grow-1 position-relative app-content-wrapper">
                @if (isset($header))
                    <header class="app-header">
                        <div @class([
                            'py-3',
                            'py-2' => $embed,
                            'w-100 px-2 px-md-3' => $edgeToEdge || $embed,
                            'container-fluid px-2 px-md-3' => ! $edgeToEdge && ! $embed && $fullWidth,
                            'container-xxl px-3 px-md-4 px-lg-5' => ! $edgeToEdge && ! $embed && ! $fullWidth,
                        ])>
                            {{ $header }}
                        </div>
                    </header>
                @endif

                <!-- Page Content -->
                <main @class([
                    'flex-grow-1',
                    'py-4' => ! $embed,
                    'py-2' => $embed,
                    'w-100 px-2 px-md-3' => $edgeToEdge || $embed,
                    'container-fluid px-2 px-md-3' => ! $edgeToEdge && ! $embed && $fullWidth,
                    'container-xxl px-3 px-md-4 px-lg-5' => ! $edgeToEdge && ! $embed && ! $fullWidth,
                ])>
                    <div class="app-page-shell">
                        @unless($embed)
                            <x-work-item-list-nav />
                            <x-vehicle-list-nav />
                        @endunless
                        @yield('content')
                        @isset($slot)
                            {{ $slot }}
                        @endisset
                    </div>
                </main>
            </div>
        </div>
        @unless($embed)
            @if (session('cl_boot'))
                <x-boot-screen auto />
            @endif
        @endunless
        @livewireScripts
        @stack('scripts')
        @if($embed)
            <style>
                body.app-embed { background: #0d1322; }
                body.app-embed .app-content-wrapper::before { opacity: .35; }
                body.app-embed .ui-page-header__left { display: none !important; }
                body.app-embed .ui-page-header__actions { gap: .4rem; }
                body.app-embed .cl-cursor-glow { display: none !important; }
            </style>
        @endif
    </body>
</html>
