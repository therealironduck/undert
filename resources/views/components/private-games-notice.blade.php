@if (auth()->user()->has_private_games)
    <section role="status" class="flex flex-col items-start gap-4 rounded-card border border-edge bg-paper-2 p-5 sm:flex-row sm:items-center sm:justify-between sm:gap-8">
        <div class="flex flex-col gap-1">
            <h2 class="font-body text-md font-semibold tracking-normal">Your Steam profile might be private</h2>
            <p class="max-w-prose text-ink-2">Steam did not share your games and achievements. Set your profile and your game details to public on Steam, then reload your library.</p>
        </div>
        <x-steam-privacy-link class="btn shrink-0" />
    </section>
@endif
