@props(['title'])

<x-base-layout :title="$title.' · Undert'" livewire>
    <div class="min-h-screen">
        <header class="border-b border-neutral-800 bg-neutral-950">
            <div class="mx-auto grid w-full max-w-7xl grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-4 px-5 py-4 sm:px-8 md:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
                <a href="{{ route('dashboard') }}" class="font-heading w-fit rounded-lg text-2xl tracking-tight text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white" aria-label="Undert Dashboard">Undert</a>

                <nav aria-label="Main navigation" class="col-span-2 row-start-2 flex items-center gap-6 text-sm md:col-span-1 md:col-start-2 md:row-start-1">
                    <a href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif class="border-b-2 py-2 font-medium transition-colors focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white motion-reduce:transition-none {{ request()->routeIs('dashboard') ? 'border-white text-white' : 'border-transparent text-neutral-400 hover:text-white' }}">Dashboard</a>
                    <a href="{{ route('library') }}" @if (request()->routeIs('library')) aria-current="page" @endif class="border-b-2 py-2 font-medium transition-colors focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white motion-reduce:transition-none {{ request()->routeIs('library') ? 'border-white text-white' : 'border-transparent text-neutral-400 hover:text-white' }}">Library</a>
                </nav>

                <div x-data="{ profileOpen: false }" @keydown.escape.window="if (profileOpen) { profileOpen = false; $refs.profileButton.focus() }" @click.outside="profileOpen = false" class="relative col-start-2 row-start-1 justify-self-end md:col-start-3">
                    <button x-ref="profileButton" type="button" @click="profileOpen = !profileOpen; if (profileOpen) $nextTick(() => $refs.profileFirstLink.focus())" :aria-expanded="profileOpen.toString()" aria-controls="profile-menu" class="flex max-w-44 items-center gap-2 rounded-lg p-1.5 text-sm font-medium text-neutral-100 hover:bg-neutral-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:max-w-56">
                        @if (auth()->user()->avatar)
                            <img src="{{ auth()->user()->avatar }}" alt="" class="size-8 shrink-0 rounded-full bg-neutral-800 object-cover">
                        @else
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-neutral-800 text-xs text-white" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                        @endif
                        <span class="truncate">{{ auth()->user()->name }}</span>
                        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" class="size-4 shrink-0 text-neutral-400" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                    </button>

                    <div id="profile-menu" x-show="profileOpen" style="display: none" class="absolute right-0 z-30 mt-2 w-44 rounded-xl border border-neutral-800 bg-neutral-900 p-1.5 shadow-xl">
                        <a x-ref="profileFirstLink" href="{{ route('profile.edit') }}" class="block rounded-lg px-3 py-2 text-sm text-neutral-100 hover:bg-neutral-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Settings</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full rounded-lg px-3 py-2 text-left text-sm text-neutral-100 hover:bg-neutral-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Logout</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-7xl px-5 py-8 sm:px-8">
            {{ $slot }}
        </main>
    </div>
</x-base-layout>
