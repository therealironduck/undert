<x-signed-in-layout title="Settings">
    <div class="mx-auto flex max-w-3xl flex-col gap-8">
        <div class="flex flex-col gap-2">
            <p class="font-mono text-xs uppercase tracking-widest text-neutral-400">Your account</p>
            <h1 class="text-4xl font-bold tracking-tight text-white sm:text-6xl">Settings</h1>
        </div>

        @if (session('status'))
            <p role="status" class="rounded-lg border border-emerald-800 bg-emerald-950 px-4 py-3 text-sm text-emerald-200">{{ session('status') }}</p>
        @endif

        @if (session('error'))
            <p role="alert" class="rounded-lg border border-red-800 bg-red-950 px-4 py-3 text-sm text-red-200">{{ session('error') }}</p>
        @endif

        <section aria-labelledby="steam-account-title" class="flex flex-col gap-6 rounded-2xl border border-neutral-800 bg-neutral-900 p-6 sm:p-8">
            <div class="flex flex-col gap-1">
                <h2 id="steam-account-title" class="text-xl font-semibold text-white">Attached Steam account</h2>
                <p class="text-sm text-neutral-400">Your Undert profile is linked to this Steam account.</p>
            </div>

            <div class="flex flex-wrap items-center gap-4">
                @if (auth()->user()->avatar)
                    <img src="{{ auth()->user()->avatar }}" alt="" class="size-14 rounded-full bg-neutral-800 object-cover">
                @endif
                <div class="min-w-0">
                    <p class="truncate font-medium text-white">{{ auth()->user()->name }}</p>
                    <p class="font-mono text-xs text-neutral-400">Steam ID: {{ auth()->user()->steam_id }}</p>
                </div>
                <a href="{{ auth()->user()->profile_url }}" target="_blank" rel="noopener noreferrer" class="text-sm font-medium text-white underline underline-offset-4 hover:text-neutral-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">View on Steam</a>
            </div>

            <form method="POST" action="{{ route('profile.steam.redirect') }}">
                @csrf
                <button type="submit" class="rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-neutral-950 transition-colors hover:bg-neutral-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white motion-reduce:transition-none">Refetch Steam data</button>
            </form>
        </section>

        <section aria-labelledby="delete-account-title" class="flex flex-col gap-4 rounded-2xl border border-red-950 bg-neutral-900 p-6 sm:p-8" x-data>
            <div class="flex flex-col gap-1">
                <h2 id="delete-account-title" class="text-xl font-semibold text-white">Delete account</h2>
                <p class="text-sm text-neutral-400">This permanently removes your Undert account and its data.</p>
            </div>

            <div>
                <button type="button" @click="$refs.deleteDialog.showModal()" class="rounded-lg border border-red-700 px-4 py-2.5 text-sm font-semibold text-red-300 transition-colors hover:bg-red-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white motion-reduce:transition-none">Delete account</button>
            </div>

            <dialog x-ref="deleteDialog" aria-labelledby="confirm-delete-title" aria-describedby="confirm-delete-description" class="fixed inset-0 m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-md overflow-y-auto rounded-2xl border border-neutral-700 bg-neutral-900 p-6 text-neutral-100 shadow-2xl backdrop:bg-black/75 sm:p-8">
                <div class="flex flex-col gap-5">
                    <div class="flex flex-col gap-2">
                        <h3 id="confirm-delete-title" class="text-xl font-semibold text-white">Delete your account?</h3>
                        <p id="confirm-delete-description" class="text-sm leading-relaxed text-neutral-400">Your account and its data will be permanently deleted. This cannot be undone.</p>
                    </div>
                    <div class="flex flex-wrap justify-end gap-3">
                        <button type="button" @click="$refs.deleteDialog.close()" class="rounded-lg border border-neutral-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-neutral-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Cancel</button>
                        <form method="POST" action="{{ route('profile.destroy') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-lg bg-red-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Delete account</button>
                        </form>
                    </div>
                </div>
            </dialog>
        </section>
    </div>
</x-signed-in-layout>
