@auth
    <x-signed-in-layout :title="$title">
        <x-markdown-document :name="$name" />
    </x-signed-in-layout>
@else
    <x-base-layout :title="$title.' · Undert'">
        <header class="border-b border-rule">
            <div class="container-page flex min-h-16 items-center justify-between gap-4">
                <a href="{{ route('login') }}" class="flex items-center gap-2 font-display text-xl tracking-display sm:text-2xl"><x-logo class="size-6 sm:size-7" />Undert</a>
                <a href="{{ route('login') }}" class="btn">Sign in</a>
            </div>
        </header>

        <main class="container-page flex-1 py-8">
            <x-markdown-document :name="$name" />
        </main>
    </x-base-layout>
@endauth
