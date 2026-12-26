@props(['title'])

@php
    $dedicatedGameLinks = collect(App\Enums\DedicatedGame::cases())
        ->filter(fn (App\Enums\DedicatedGame $game): bool => auth()->user()->ownsDedicatedGame($game))
        ->mapWithKeys(fn (App\Enums\DedicatedGame $game): array => [$game->routeName() => [$game->label(), request()->routeIs($game->routeName())]])
        ->all();
@endphp

<x-base-layout :title="$title.' · Undert'" livewire>
    <header class="border-b border-rule">
        <div class="container-page flex min-h-16 items-center gap-2 sm:gap-8">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2 font-display text-xl sm:text-2xl tracking-display" aria-label="Undert Dashboard"><x-logo class="size-6 sm:size-7" /><span @class(['max-[23rem]:sr-only' => $dedicatedGameLinks === [], 'max-[27rem]:sr-only' => $dedicatedGameLinks !== []])>Undert</span></a>

            <nav aria-label="Main navigation" class="flex items-center sm:gap-1">
                @foreach (['dashboard' => ['Dashboard', request()->routeIs('dashboard')], 'library' => ['Library', request()->routeIs('library', 'game.show')], ...$dedicatedGameLinks] as $routeName => [$label, $isCurrent])
                    <a href="{{ route($routeName) }}" @if (request()->routeIs($routeName)) aria-current="page" @elseif ($isCurrent) aria-current="true" @endif @class(['relative flex min-h-10 pointer-coarse:min-h-11 items-center rounded-control px-1.5 text-sm font-semibold whitespace-nowrap sm:px-3', 'bg-paper-3 text-ink' => $isCurrent, 'text-muted hover:text-ink active:text-ink-2' => ! $isCurrent])>{{ $label }}@if ($routeName === 'dashboard')<livewire:connection-request-count />@endif</a>
                @endforeach
            </nav>

            <div x-data="{ profileOpen: false }" @keydown.escape.window="if (profileOpen) { profileOpen = false; $refs.profileButton.focus() }" @click.outside="profileOpen = false" class="relative ml-auto">
                <button x-ref="profileButton" type="button" @click="profileOpen = !profileOpen; if (profileOpen) $nextTick(() => $refs.profileFirstLink.focus())" :aria-expanded="profileOpen.toString()" aria-controls="profile-menu" class="flex min-h-11 cursor-pointer items-center gap-1 rounded-control text-sm font-semibold sm:gap-2 sm:px-1.5 hover:bg-paper-3 active:bg-paper-2 sm:max-w-56">
                    @if (auth()->user()->avatar)
                        <img src="{{ auth()->user()->avatarUrl() }}" alt="" width="32" height="32" class="size-8 shrink-0 rounded-image bg-paper-3 object-cover">
                    @else
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-image bg-paper-3" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                    @endif
                    <span class="truncate max-sm:sr-only">{{ auth()->user()->name }}</span>
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" class="size-4 shrink-0 text-muted" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                </button>

                <div id="profile-menu" x-show="profileOpen" style="display: none" class="absolute right-0 z-(--z-dropdown) mt-2 w-44 rounded-card border border-edge bg-paper-2 p-1.5">
                    <a x-ref="profileFirstLink" href="{{ route('profile.edit') }}" class="flex min-h-10 pointer-coarse:min-h-11 items-center rounded-image px-3 text-sm hover:bg-paper-3 active:bg-rule">Settings</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex min-h-10 pointer-coarse:min-h-11 w-full cursor-pointer items-center rounded-image px-3 text-left text-sm hover:bg-paper-3 active:bg-rule">Logout</button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    <main class="container-page flex-1 py-8">
        {{ $slot }}
    </main>
</x-base-layout>
