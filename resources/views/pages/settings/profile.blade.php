<x-signed-in-layout title="Settings">
    <div class="flex flex-col gap-8">
        <h1>Your account settings</h1>

        @if (session('status'))
            <p role="status" class="rounded-control bg-paper-2 px-4 py-3 text-success">{{ session('status') }}</p>
        @endif

        @if (session('error'))
            <p role="alert" class="rounded-control bg-paper-2 px-4 py-3 text-error">{{ session('error') }}</p>
        @endif

        <section aria-labelledby="steam-account-title" class="grid gap-6 border-t border-rule pt-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] lg:gap-12">
            <div class="flex flex-col gap-2">
                <h2 id="steam-account-title" class="text-xl">Attached Steam account</h2>
                <p class="text-muted">Your Undert profile is linked to this Steam account.</p>
            </div>

            <div class="flex flex-col gap-6">
                <div class="flex items-center gap-4">
                    @if (auth()->user()->avatar)
                        <img src="{{ auth()->user()->avatarUrl() }}" alt="" width="64" height="64" class="size-16 shrink-0 rounded-image bg-paper-3 object-cover">
                    @endif
                    <div class="min-w-0">
                        <p class="truncate text-lg font-semibold">{{ auth()->user()->name }}</p>
                        <p class="text-sm text-muted tabular-nums">Steam ID: {{ auth()->user()->steam_id }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
                    <form method="POST" action="{{ route('profile.steam.redirect') }}">
                        @csrf
                        <button type="submit" class="btn btn-primary">Refetch Steam data</button>
                    </form>
                    <a href="{{ auth()->user()->profile_url }}" target="_blank" rel="noopener noreferrer" class="flex min-h-10 pointer-coarse:min-h-11 items-center text-sm font-semibold underline hover:text-ink-2 active:text-muted">View on Steam</a>
                </div>
            </div>
        </section>

        <section aria-labelledby="delete-account-title" class="grid gap-6 border-t border-rule pt-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] lg:gap-12" x-data>
            <div class="flex flex-col gap-2">
                <h2 id="delete-account-title" class="text-xl">Delete account</h2>
                <p class="text-muted">This permanently removes your Undert account and its data.</p>
            </div>

            <div>
                <button type="button" @click="$refs.deleteDialog.showModal()" class="btn btn-danger">Delete account</button>
            </div>

            <dialog x-ref="deleteDialog" aria-labelledby="confirm-delete-title" aria-describedby="confirm-delete-description" class="fixed inset-0 m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-md overflow-y-auto rounded-card border border-edge bg-paper-2 p-6 text-ink backdrop:bg-paper/80 sm:p-8">
                <div class="flex flex-col gap-6">
                    <div class="flex flex-col gap-2">
                        <h3 id="confirm-delete-title" class="text-2xl">Delete your account?</h3>
                        <p id="confirm-delete-description" class="text-ink-2">Your account and its data will be permanently deleted. This cannot be undone.</p>
                    </div>
                    <div class="flex flex-wrap justify-end gap-3">
                        <button type="button" @click="$refs.deleteDialog.close()" class="btn">Cancel</button>
                        <form method="POST" action="{{ route('profile.destroy') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger-fill">Delete account</button>
                        </form>
                    </div>
                </div>
            </dialog>
        </section>
    </div>
</x-signed-in-layout>
