<x-app-layout>
    <x-slot name="header">
        <div class="forum-head">
            <h2 class="forum-head__title mb-0">Tablica</h2>
            <x-ui.button variant="primary" href="{{ route('dashboard.posts.create') }}" action="create" class="forum-head__cta">
                Nowy wątek
            </x-ui.button>
        </div>
    </x-slot>

    <div class="forum-board" x-data>
        @if(session('success'))
            <x-ui.alert variant="success" dismissible class="mb-4">{{ session('success') }}</x-ui.alert>
        @endif

        <form method="GET" action="{{ route('dashboard') }}" class="forum-toolbar">
            <label class="forum-search">
                <i class="bi bi-search"></i>
                <input
                    type="search"
                    name="q"
                    value="{{ $q }}"
                    placeholder="Szukaj po tytule, treści albo #tagu"
                    aria-label="Szukaj wątków"
                >
            </label>
            @if($tagSlug)
                <input type="hidden" name="tag" value="{{ $tagSlug }}">
            @endif
        </form>

        @if($tags->isNotEmpty())
            <div class="forum-tag-cloud" aria-label="Tagi">
                <a
                    href="{{ route('dashboard', array_filter(['q' => $q ?: null])) }}"
                    class="forum-tag {{ $tagSlug === '' ? 'is-active' : '' }}"
                >Wszystkie</a>
                @foreach($tags as $tag)
                    <a
                        href="{{ route('dashboard', array_filter(['q' => $q ?: null, 'tag' => $tag->slug])) }}"
                        class="forum-tag {{ $tagSlug === $tag->slug ? 'is-active' : '' }}"
                    >
                        #{{ $tag->name }}
                        <span class="forum-tag__count">{{ $tag->posts_count }}</span>
                    </a>
                @endforeach
            </div>
        @endif

        @if($q !== '' || $tagSlug !== '')
            @php
                $shown = $posts->total();
                $mod10 = $shown % 10;
                $mod100 = $shown % 100;
                $threadWord = 'wątków';
                if ($shown === 1) {
                    $threadWord = 'wątek';
                } elseif ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
                    $threadWord = 'wątki';
                }
            @endphp
            <p class="forum-filter-note">
                Pokazuję {{ $shown }} {{ $threadWord }}
                @if($tagSlug !== '')
                    z tagiem <strong>#{{ $activeTag?->name ?? $tagSlug }}</strong>
                @endif
                @if($q !== '')
                    dla „{{ $q }}”
                @endif
                ·
                <a href="{{ route('dashboard') }}">wyczyść</a>
            </p>
        @endif

        @if($posts->isEmpty())
            <x-ui.card>
                <x-ui.empty-state
                    icon="chat-square-text"
                    :message="$q !== '' || $tagSlug !== '' ? 'Brak wątków dla tego filtra' : 'Tablica jest pusta — napisz pierwszy wątek'"
                    :has-filters="$q !== '' || $tagSlug !== ''"
                    :clear-filters-action="$q !== '' || $tagSlug !== '' ? route('dashboard') : null"
                >
                    @if($q === '' && $tagSlug === '')
                        <x-ui.button variant="primary" href="{{ route('dashboard.posts.create') }}" action="create" class="mt-2">
                            Nowy wątek
                        </x-ui.button>
                    @endif
                </x-ui.empty-state>
            </x-ui.card>
        @else
            <div class="forum-board__list">
                @foreach($posts as $post)
                    @include('dashboard.posts._card', ['post' => $post])
                @endforeach
            </div>
            <div class="mt-4">
                {{ $posts->links('pagination::bootstrap-5') }}
            </div>
        @endif

        @include('dashboard.posts._lightbox')
    </div>
</x-app-layout>
