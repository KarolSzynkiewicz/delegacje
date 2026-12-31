@php
    $nameParts = preg_split('/\s+/', trim($user->name)) ?: [];
    $initials = count($nameParts) >= 2
        ? strtoupper(substr($nameParts[0], 0, 1).substr($nameParts[1], 0, 1))
        : strtoupper(substr($user->name, 0, 1));
    $imageUrl = $user->image_path ? $user->image_url : null;
    $managed = $user->managedProjects;
    $organization = $organization ?? ['is_ceo' => false, 'seats' => [], 'reports_to' => [], 'works_with' => collect()];
    $passwordOpen = $errors->updatePassword->isNotEmpty() || session('status') === 'password-updated';
    $otherSessions = collect($sessions)->contains(fn (array $session) => ! $session['current'] && $session['id']);
    $roleHints = [
        'administrator' => 'Pełny dostęp do całego systemu',
        'pracownik-biurowy' => 'Własne zadania, godziny i urlopy biurowe',
    ];
@endphp

<x-app-layout>
    <style>
        .profile-hero { display: flex; align-items: flex-start; gap: 1.15rem; }
        .profile-hero__photo {
            position: relative; width: 92px; height: 92px; flex-shrink: 0; border-radius: 999px;
            display: inline-flex; align-items: center; justify-content: center;
            cursor: pointer; background: rgba(15, 23, 42, 0.45);
        }
        .profile-hero__photo-media {
            width: 100%; height: 100%; border-radius: inherit; overflow: hidden;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .profile-hero__photo img { width: 100%; height: 100%; object-fit: cover; }
        .profile-hero__photo.is-empty .profile-hero__photo-media {
            flex-direction: column; gap: 0.15rem; border: 1.5px dashed rgba(148, 163, 184, 0.55);
            color: var(--text-muted); text-align: center; padding: 0.45rem;
        }
        .profile-hero__photo.is-empty:hover .profile-hero__photo-media,
        .profile-hero__photo.is-over .profile-hero__photo-media {
            border-color: var(--primary); color: #e2e8f0; background: rgba(59, 130, 246, 0.08);
        }
        .profile-hero__photo.is-empty i { font-size: 1.15rem; }
        .profile-hero__photo.is-empty span { font-size: 0.62rem; line-height: 1.15; }
        .profile-hero__cam {
            position: absolute; right: -2px; bottom: -2px; width: 28px; height: 28px;
            display: inline-flex; align-items: center; justify-content: center; border-radius: 999px;
            background: #121826; border: 1px solid var(--glass-border); color: var(--text-main);
        }
        .profile-hero__photo:hover .profile-hero__cam { border-color: var(--primary); color: #fff; }
        .profile-hero__identity { flex: 1; min-width: 0; }
        .profile-hero__top {
            display: flex; align-items: flex-start; justify-content: space-between; gap: 0.85rem;
        }
        .profile-hero__name-row { display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap; min-width: 0; }
        .profile-hero__name-field {
            display: inline-flex; align-items: center; gap: 0.35rem; min-width: 0; max-width: 100%;
            border-bottom: 1px solid rgba(148, 163, 184, 0.28);
        }
        .profile-hero__name-field:focus-within { border-bottom-color: var(--primary); }
        .profile-hero__name-field i { color: var(--text-muted); font-size: 0.85rem; }
        .profile-hero__name-input {
            background: transparent; border: 0; color: var(--text-main); font-size: 1.45rem;
            font-weight: 650; line-height: 1.15; padding: 0.05rem 0; min-width: 7rem; max-width: 18rem;
            field-sizing: content; width: auto;
        }
        .profile-hero__name-input:focus { outline: none; }
        .profile-hero__email { display: flex; }
        .profile-hero__hint {
            display: flex; align-items: flex-start; gap: 0.4rem;
            color: var(--text-muted); font-size: 0.78rem; margin: 0.45rem 0 0;
        }
        .profile-hero__hint i { color: #93c5fd; margin-top: 0.1rem; }
        .profile-hero__save { display: flex; justify-content: flex-end; align-items: center; gap: 0.75rem; margin-top: 0.85rem; }
        .profile-card__head { display: flex; align-items: flex-start; justify-content: space-between; gap: 0.85rem; margin-bottom: 1rem; }
        .profile-card__head .profile-card__title { margin-bottom: 0.2rem; }
        .profile-card__sub { color: var(--text-muted); font-size: 0.82rem; margin: 0; }
        .profile-pass { margin-top: 1.1rem; padding-top: 1.1rem; border-top: 1px solid rgba(255,255,255,0.08); }
        .profile-context { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.85rem; }
        .profile-context__block {
            border: 1px solid rgba(148, 163, 184, 0.14); border-radius: 14px; padding: 0.85rem 0.9rem;
            background: rgba(8, 12, 22, 0.28); min-width: 0;
        }
        .profile-context__kicker {
            color: var(--text-muted); font-size: 0.68rem; letter-spacing: 0.07em; text-transform: uppercase; margin: 0 0 0.2rem;
        }
        .profile-context__title { font-size: 0.95rem; font-weight: 650; margin: 0 0 0.55rem; }
        .profile-context__copy { color: var(--text-muted); font-size: 0.8rem; margin: 0.45rem 0 0; }
        .profile-chip {
            display: inline-flex; align-items: center; gap: 0.3rem; border-radius: 999px;
            padding: 0.18rem 0.55rem; font-size: 0.76rem; font-weight: 600;
            background: rgba(59, 130, 246, 0.14); color: #bfdbfe;
        }
        .profile-seat { display: flex; flex-direction: column; gap: 0.55rem; }
        .profile-seat__row { display: flex; flex-direction: column; gap: 0.2rem; }
        .profile-seat__name { font-weight: 650; }
        .profile-seat__meta { color: var(--text-muted); font-size: 0.78rem; }
        @media (max-width: 991.98px) {
            .profile-context { grid-template-columns: 1fr; }
        }
        @media (max-width: 640px) {
            .profile-hero { align-items: flex-start; flex-direction: column; }
            .profile-hero__top, .profile-card__head { flex-direction: column; }
            .profile-hero__name-input { max-width: 100%; }
        }
    </style>

    <div
        class="profile-page d-flex flex-column gap-3"
        x-data="{
            fileName: '',
            preview: @js($imageUrl),
            over: false,
            passwordOpen: @js($passwordOpen),
            pick(files) {
                if (! files || ! files.length) return;
                const input = this.$refs.file;
                input.files = files;
                this.fileName = files[0]?.name || '';
                this.preview = URL.createObjectURL(files[0]);
            }
        }"
    >
        <x-ui.card class="cl-reveal">
            <form
                method="post"
                action="{{ route('profile.update') }}"
                enctype="multipart/form-data"
                class="profile-card"
            >
                @csrf
                @method('patch')
                <input type="hidden" name="email" value="{{ $user->email }}">
                <input
                    x-ref="file"
                    id="profile-image"
                    name="image"
                    type="file"
                    class="visually-hidden"
                    accept="image/jpeg,image/png,image/gif,image/webp"
                    @change="pick($event.target.files)"
                >

                <div class="profile-hero">
                    <label
                        for="profile-image"
                        class="profile-hero__photo"
                        :class="{ 'is-empty': ! preview, 'is-over': over }"
                        @dragover.prevent="over = true"
                        @dragleave.prevent="over = false"
                        @drop.prevent="over = false; pick($event.dataTransfer.files)"
                        title="{{ $imageUrl ? 'Zmień zdjęcie' : 'Dodaj zdjęcie' }}"
                    >
                        <span class="profile-hero__photo-media">
                            <template x-if="preview">
                                <img :src="preview" alt="{{ $user->name }}">
                            </template>
                            <template x-if="! preview">
                                <i class="bi bi-camera"></i>
                            </template>
                            <template x-if="! preview">
                                <span>Dodaj zdjęcie</span>
                            </template>
                        </span>
                        <span class="profile-hero__cam" aria-hidden="true"><i class="bi bi-camera"></i></span>
                    </label>
                    <div class="profile-hero__identity">
                        <div class="profile-hero__top">
                            <div class="profile-hero__name-row">
                                <label class="profile-hero__name-field" for="profile-name">
                                    <i class="bi bi-pencil" aria-hidden="true"></i>
                                    <input
                                        id="profile-name"
                                        name="name"
                                        type="text"
                                        class="profile-hero__name-input"
                                        value="{{ old('name', $user->name) }}"
                                        aria-label="Nazwa użytkownika"
                                        required
                                    >
                                </label>
                                @foreach($user->roles as $role)
                                    <x-ui.badge variant="info">{{ $role->name }}</x-ui.badge>
                                @endforeach
                                @if($organization['is_ceo'])
                                    <x-ui.badge variant="accent">CEO</x-ui.badge>
                                @endif
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="passwordOpen = ! passwordOpen">
                                <i class="bi bi-lock me-1"></i>
                                <span x-text="passwordOpen ? 'Ukryj hasło' : 'Zmień hasło'">Zmień hasło</span>
                            </button>
                        </div>
                        <div class="profile-hero__email">
                            <i class="bi bi-envelope"></i>
                            <span>{{ $user->email }}</span>
                        </div>
                        <p class="profile-hero__hint">
                            <i class="bi bi-camera" aria-hidden="true"></i>
                            <span x-text="fileName ? ('Wybrane: ' + fileName + ' · zapisz zmiany') : 'Kliknij awatar z aparatem albo upuść zdjęcie · maks. 2 MB · JPEG, PNG, GIF, WEBP'">Kliknij awatar z aparatem albo upuść zdjęcie · maks. 2 MB · JPEG, PNG, GIF, WEBP</span>
                        </p>
                        <x-input-error class="mt-2" :messages="$errors->get('image')" />
                        <x-input-error class="mt-2" :messages="$errors->get('name')" />
                        <div class="profile-hero__save">
                            @if (session('status') === 'profile-updated')
                                <span class="text-success small">Zapisano</span>
                            @endif
                            <button type="submit" class="btn btn-primary">Zapisz zmiany</button>
                        </div>
                    </div>
                </div>
            </form>

            <form
                method="post"
                action="{{ route('password.update') }}"
                class="profile-pass"
                x-show="passwordOpen"
                x-cloak
            >
                @csrf
                @method('put')

                <h3 class="profile-card__title">Zmień hasło</h3>

                <div class="mb-3">
                    <label class="form-label" for="update_password_current_password">Obecne hasło</label>
                    <div class="profile-secret" x-data="{ show: false }">
                        <input
                            id="update_password_current_password"
                            name="current_password"
                            :type="show ? 'text' : 'password'"
                            class="form-control"
                            autocomplete="current-password"
                        >
                        <button type="button" class="profile-secret__eye" @click="show = !show" :aria-label="show ? 'Ukryj hasło' : 'Pokaż hasło'">
                            <i class="bi" :class="show ? 'bi-eye-slash' : 'bi-eye'"></i>
                        </button>
                    </div>
                    <x-input-error :messages="$errors->updatePassword->get('current_password')" class="mt-2" />
                </div>

                <div class="mb-3">
                    <label class="form-label" for="update_password_password">Nowe hasło</label>
                    <div class="profile-secret" x-data="{ show: false }">
                        <input
                            id="update_password_password"
                            name="password"
                            :type="show ? 'text' : 'password'"
                            class="form-control"
                            autocomplete="new-password"
                        >
                        <button type="button" class="profile-secret__eye" @click="show = !show" :aria-label="show ? 'Ukryj hasło' : 'Pokaż hasło'">
                            <i class="bi" :class="show ? 'bi-eye-slash' : 'bi-eye'"></i>
                        </button>
                    </div>
                    <x-input-error :messages="$errors->updatePassword->get('password')" class="mt-2" />
                </div>

                <div class="mb-3">
                    <label class="form-label" for="update_password_password_confirmation">Potwierdź hasło</label>
                    <div class="profile-secret" x-data="{ show: false }">
                        <input
                            id="update_password_password_confirmation"
                            name="password_confirmation"
                            :type="show ? 'text' : 'password'"
                            class="form-control"
                            autocomplete="new-password"
                        >
                        <button type="button" class="profile-secret__eye" @click="show = !show" :aria-label="show ? 'Ukryj hasło' : 'Pokaż hasło'">
                            <i class="bi" :class="show ? 'bi-eye-slash' : 'bi-eye'"></i>
                        </button>
                    </div>
                    <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
                </div>

                <div class="profile-card__actions">
                    @if (session('status') === 'password-updated')
                        <span class="text-success small">Zapisano</span>
                    @endif
                    <button type="submit" class="btn btn-primary">Zapisz hasło</button>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card class="cl-reveal">
            <div class="profile-card">
                <div class="profile-card__head">
                    <div>
                        <h3 class="profile-card__title">Uprawnienia i miejsce</h3>
                        <p class="profile-card__sub">Nadawane przez administratora · tylko do odczytu</p>
                    </div>
                </div>

                <div class="profile-context">
                    <section class="profile-context__block">
                        <p class="profile-context__kicker">Rola</p>
                        <h4 class="profile-context__title">Co możesz w systemie</h4>
                        @if($user->roles->isEmpty())
                            <p class="profile-context__copy mb-0">Brak przypisanej roli.</p>
                        @else
                            <div class="d-flex flex-wrap gap-2">
                                @foreach($user->roles as $role)
                                    <span class="profile-chip">{{ $role->name }}</span>
                                @endforeach
                            </div>
                            <p class="profile-context__copy mb-0">
                                {{ $roleHints[$user->roles->first()->name] ?? 'Rola określa, do których części systemu masz dostęp.' }}
                            </p>
                        @endif
                    </section>

                    <section class="profile-context__block">
                        <p class="profile-context__kicker">Kierownik</p>
                        <h4 class="profile-context__title">Dostęp do projektów</h4>
                        @if($managed->isEmpty())
                            <p class="profile-context__copy mb-0">Nie zarządzasz żadnym projektem.</p>
                        @else
                            <div class="d-flex flex-wrap gap-2">
                                @foreach($managed as $project)
                                    <span class="profile-chip"># {{ $project->name }}</span>
                                @endforeach
                            </div>
                            <p class="profile-context__copy mb-0">
                                Jako kierownik widzisz i prowadzisz {{ $managed->count() === 1 ? 'ten projekt' : 'te projekty' }}.
                            </p>
                        @endif
                    </section>

                    <section class="profile-context__block">
                        <p class="profile-context__kicker">Dział</p>
                        <h4 class="profile-context__title">Gdzie pracujesz i pod kim</h4>
                        <div class="profile-seat">
                            @if($organization['is_ceo'])
                                <div class="profile-seat__row">
                                    <div class="profile-seat__name">CEO</div>
                                    <div class="profile-seat__meta">Szczyt struktury · działy raportują tutaj</div>
                                </div>
                            @endif

                            @forelse($organization['reports_to'] as $line)
                                @php
                                    $seat = collect($organization['seats'])->firstWhere('name', $line['department']);
                                @endphp
                                <div class="profile-seat__row">
                                    <div class="profile-seat__name">{{ $line['department'] }}</div>
                                    <div class="profile-seat__meta">{{ $seat['role'] ?? 'W dziale' }}</div>
                                    @if($line['manager'])
                                        <div class="mt-1">
                                            <x-ui.person :user="$line['manager']" :show-email="false" avatar-size="28px" />
                                        </div>
                                        <div class="profile-seat__meta">Raportujesz do tej osoby</div>
                                    @elseif($organization['is_ceo'])
                                        <div class="profile-seat__meta">Prowadzisz ten dział</div>
                                    @else
                                        <div class="profile-seat__meta">Brak wskazanego przełożonego</div>
                                    @endif
                                </div>
                            @empty
                                @unless($organization['is_ceo'])
                                    <p class="profile-context__copy mb-0">Nie jesteś przypisany do działu.</p>
                                @endunless
                            @endforelse
                        </div>
                    </section>
                </div>
            </div>
        </x-ui.card>

        @include('profile.partials.leave-balance')

        @include('profile.partials.delete-user-form')

        <x-ui.card>
            <div class="profile-card">
                <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                    <div>
                        <h3 class="profile-card__title mb-1">Sesje i urządzenia</h3>
                        <p class="text-muted small mb-0">Gdzie jesteś zalogowany i które przeglądarki dostają push.</p>
                    </div>
                    @if($otherSessions)
                        <form method="post" action="{{ route('profile.sessions.destroy-others') }}">
                            @csrf
                            @method('delete')
                            <button type="submit" class="btn btn-sm btn-outline-secondary">Wyloguj pozostałe</button>
                        </form>
                    @endif
                </div>

                <div class="profile-list-label">Sesje</div>
                <div class="profile-list">
                    @foreach($sessions as $session)
                        <div class="profile-list__row">
                            <i class="bi {{ $session['icon'] }} profile-list__icon"></i>
                            <div class="profile-list__body">
                                <div class="profile-list__title">
                                    {{ $session['label'] }}
                                    @if($session['current'])
                                        <span class="profile-list__badge">ta sesja</span>
                                    @endif
                                </div>
                                <div class="profile-list__meta">{{ $session['ip'] }} · {{ $session['seen'] }}</div>
                            </div>
                            @if($session['id'] && ! $session['current'])
                                <form method="post" action="{{ route('profile.sessions.destroy', $session['id']) }}">
                                    @csrf
                                    @method('delete')
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Wyloguj</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="profile-list-label">Push</div>
                @if($pushDevices === [])
                    <p class="text-muted small mb-0">Żadna przeglądarka nie dostaje jeszcze push.</p>
                @else
                    <div class="profile-list">
                        @foreach($pushDevices as $device)
                            <div class="profile-list__row">
                                <i class="bi {{ $device['icon'] }} profile-list__icon"></i>
                                <div class="profile-list__body">
                                    <div class="profile-list__title">{{ $device['label'] }}</div>
                                    @if($device['seen'] !== '')
                                        <div class="profile-list__meta">{{ $device['seen'] }}</div>
                                    @endif
                                </div>
                                <form method="post" action="{{ route('profile.devices.destroy', $device['id']) }}">
                                    @csrf
                                    @method('delete')
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Odłącz</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </x-ui.card>

        <livewire:notification-preferences />
    </div>
</x-app-layout>
