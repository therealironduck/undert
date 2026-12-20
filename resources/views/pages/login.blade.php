<x-base-layout title="Sign in · Undert">
    <main class="mx-auto flex min-h-screen w-full items-center justify-center px-5 py-12 sm:px-8">
        <section class="flex w-full max-w-lg flex-col gap-9 rounded-2xl border border-neutral-800 bg-neutral-900 p-8 sm:p-10" aria-labelledby="login-title">
            <div class="flex flex-col gap-7">
                <p class="font-heading text-2xl tracking-tight text-white">Undert<span class="text-neutral-500">.</span></p>
                <div class="flex flex-col gap-4">
                    <h1 id="login-title" class="font-heading text-4xl leading-tight tracking-tight text-white sm:text-5xl">Find your next win.</h1>
                    <p class="max-w-sm text-base leading-relaxed text-neutral-400">Keep up to three Steam games in focus and choose the achievement you want to unlock next.</p>
                </div>
            </div>

            <a href="{{ route('auth.redirect') }}" class="flex min-h-12 w-full items-center justify-center gap-3 rounded-lg bg-white px-5 py-3 text-sm font-semibold text-neutral-950 transition-colors hover:bg-neutral-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white motion-reduce:transition-none">
                <svg viewBox="0 0 24 24" fill="currentColor" class="size-5 shrink-0" aria-hidden="true">
                    <path d="M11.979 0C5.678 0 .511 4.86.022 11.037l6.432 2.658c.545-.371 1.203-.59 1.912-.59.063 0 .125.004.188.006l2.861-4.142V8.91c0-2.495 2.028-4.524 4.524-4.524 2.494 0 4.524 2.031 4.524 4.527s-2.03 4.525-4.524 4.525h-.105l-4.076 2.911c0 .052.004.105.004.159 0 1.875-1.515 3.396-3.39 3.396-1.635 0-3.016-1.173-3.331-2.727L.436 15.27C1.862 20.307 6.486 24 11.979 24c6.627 0 11.999-5.373 11.999-12S18.605 0 11.979 0zM7.54 18.21l-1.473-.61c.262.543.714.999 1.314 1.25 1.297.539 2.793-.076 3.332-1.375.263-.63.264-1.319.005-1.949s-.75-1.121-1.377-1.383c-.624-.26-1.29-.249-1.878-.03l1.523.63c.956.4 1.409 1.5 1.009 2.455-.397.957-1.497 1.41-2.454 1.012H7.54zm11.415-9.303c0-1.662-1.353-3.015-3.015-3.015-1.665 0-3.015 1.353-3.015 3.015 0 1.665 1.35 3.015 3.015 1.663 0 3.015-1.35 3.015-3.015zm-5.273-.005c0-1.252 1.013-2.266 2.265-2.266 1.249 0 2.266 1.014 2.266 2.266 0 1.251-1.017 2.265-2.266 2.265-1.253 0-2.265-1.014-2.265-2.265z" />
                </svg>
                Sign in with Steam
            </a>
            @env('local')
                <a href="{{ route('auth.local') }}" class="text-center text-sm text-neutral-400 underline underline-offset-4 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Sign in as first user (local only)</a>
            @endenv
        </section>
    </main>
</x-base-layout>
