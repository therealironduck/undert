<?php

use App\Jobs\FetchUserSteamGameAchievements;
use App\Jobs\FetchUserSteamGames;
use App\Models\SteamGame;
use App\Models\User;
use App\Models\UserFetchStatus;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('components.signed-in-layout', ['title' => 'Library'])] class extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(history: true)]
    public string $filter = 'all';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setFilter(string $filter): void
    {
        if (! in_array($filter, ['all', 'available', 'focused'], true)) {
            return;
        }

        $this->filter = $filter;
        $this->resetPage();
    }

    public function reloadLibrary(): void
    {
        $user = auth()->user();

        $queued = User::query()
            ->whereKey($user->id)
            ->whereIn('fetch_status', [UserFetchStatus::Done->value, UserFetchStatus::Failed->value])
            ->update(['fetch_status' => UserFetchStatus::Pending]);

        if ($queued === 0) {
            return;
        }

        FetchUserSteamGames::dispatch($user, true);

        unset($this->fetchStatus);
    }

    #[Computed]
    public function focusCount(): int
    {
        return auth()->user()->steamGames()->wherePivotNotNull('focused_at')->count();
    }

    #[Computed]
    public function libraryCount(): int
    {
        return auth()->user()->steamGames()->count();
    }

    #[Computed]
    public function fetchStatus(): UserFetchStatus
    {
        return auth()->user()->fresh()->fetch_status;
    }

    /** @return LengthAwarePaginator<int, SteamGame> */
    #[Computed]
    public function games(): LengthAwarePaginator
    {
        $games = auth()->user()->steamGames();

        if (trim($this->search) !== '') {
            $search = addcslashes(mb_substr(trim($this->search), 0, 100), '\\%_');
            $games->where('steam_games.name', 'like', '%'.$search.'%');
        }

        match ($this->filter) {
            'available' => $games->wherePivotNull('focused_at'),
            'focused' => $games->wherePivotNotNull('focused_at'),
            default => null,
        };

        $games->orderBy('steam_games.name');

        return $games->paginate(20);
    }

    public function addToFocus(int $gameId): void
    {
        $this->resetErrorBag('focus');

        $focusedUserId = DB::transaction(function () use ($gameId): ?int {
            $user = User::query()->lockForUpdate()->findOrFail(auth()->id());
            $game = $user->steamGames()->whereKey($gameId)->first();

            abort_unless($game, 404);

            if ($game->pivot->focused_at !== null) {
                return null;
            }

            if ($user->steamGames()->wherePivotNotNull('focused_at')->count() >= 3) {
                $this->addError('focus', 'All three focus slots are filled. Remove a game first.');

                return null;
            }

            $user->steamGames()->updateExistingPivot($gameId, [
                'focused_at' => now(),
                'achievement_total' => null,
                'achievement_unlocked' => null,
                'achievements_fetched_at' => null,
            ]);

            return $user->id;
        });

        if ($focusedUserId !== null) {
            FetchUserSteamGameAchievements::dispatch($focusedUserId, $gameId);
        }

        unset($this->games, $this->focusCount);
    }

    public function removeFromFocus(int $gameId): void
    {
        DB::transaction(function () use ($gameId): void {
            $user = User::query()->lockForUpdate()->findOrFail(auth()->id());

            abort_unless($user->steamGames()->whereKey($gameId)->exists(), 404);

            $user->steamGames()->updateExistingPivot($gameId, [
                'focused_at' => null,
                'achievement_total' => null,
                'achievement_unlocked' => null,
                'achievements_fetched_at' => null,
            ]);
        });

        unset($this->games, $this->focusCount);
    }
};
?>

<div class="flex flex-col gap-8">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="font-heading text-4xl tracking-tight text-white sm:text-6xl">Library</h1>
            <p class="mt-2 text-sm text-neutral-400">Find your next game to focus on from your Steam collection.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3 sm:justify-end">
            <p class="text-sm text-neutral-300">{{ $this->focusCount }} of 3 games in focus</p>
            <button type="button" wire:click="reloadLibrary" wire:loading.attr="disabled" wire:target="reloadLibrary" @disabled(in_array($this->fetchStatus, [UserFetchStatus::Pending, UserFetchStatus::Fetching], true)) class="min-h-10 rounded-lg border border-neutral-600 px-4 text-sm font-medium text-white hover:bg-neutral-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:cursor-not-allowed disabled:border-neutral-800 disabled:text-neutral-500">Reload library</button>
        </div>
    </div>

    @if (in_array($this->fetchStatus, [UserFetchStatus::Pending, UserFetchStatus::Fetching], true))
        <div wire:poll.5s role="status" class="flex items-center gap-3 text-sm text-neutral-300">
            <svg class="size-4 shrink-0 animate-spin motion-reduce:animate-none" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-30" cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3"/><path d="M12 3a9 9 0 0 1 9 9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            <span>{{ $this->fetchStatus === UserFetchStatus::Pending ? 'Steam library import queued…' : 'Importing your Steam library…' }}</span>
        </div>
    @elseif ($this->fetchStatus === UserFetchStatus::Failed)
        <p role="status" class="text-sm text-neutral-300">The Steam library import failed. You can reload it here.</p>
    @endif

    @if ($this->libraryCount === 0)
        <section class="rounded-2xl border border-neutral-800 bg-neutral-900 p-8 sm:p-12" aria-label="Empty library">
            <h2 class="font-heading text-2xl text-white">Your library is empty</h2>
            <p class="mt-2 text-sm leading-relaxed text-neutral-400">No games in your library yet. Your Steam games will appear here once they have been fetched.</p>
            @if (in_array($this->fetchStatus, [UserFetchStatus::Pending, UserFetchStatus::Fetching], true))
                <p class="mt-3 text-sm text-neutral-300">Your Steam games are being imported. Check back shortly.</p>
            @elseif ($this->fetchStatus === UserFetchStatus::Failed)
                <p class="mt-3 text-sm text-neutral-300">The import failed. Use Reload library to try again.</p>
            @endif
        </section>
    @else
        <section aria-label="Steam games" class="flex flex-col gap-6">
            <div class="flex flex-col gap-4">
                <label class="flex flex-col gap-2 text-sm text-neutral-300" for="library-search">
                    <span class="sr-only">Search games by title</span>
                    <input id="library-search" type="search" wire:model.live.debounce.350ms="search" placeholder="Search {{ number_format($this->libraryCount) }} games by title" class="min-h-12 w-full rounded-lg border border-neutral-700 bg-neutral-900 px-4 text-white placeholder:text-neutral-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                </label>

                <div class="flex flex-wrap items-center gap-2" aria-label="Filter games">
                    @foreach (['all' => 'All games', 'available' => 'Not in focus', 'focused' => 'In focus'] as $value => $label)
                        <button type="button" wire:click="setFilter('{{ $value }}')" aria-pressed="{{ $filter === $value ? 'true' : 'false' }}" class="min-h-10 rounded-full border px-4 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white {{ $filter === $value ? 'border-white bg-white text-neutral-950' : 'border-neutral-700 bg-neutral-900 text-neutral-300 hover:border-neutral-500 hover:text-white' }}">{{ $label }}</button>
                    @endforeach
                    <span class="ml-auto text-sm text-neutral-400">{{ $this->games->total() }} {{ Str::plural('game', $this->games->total()) }}</span>
                </div>
            </div>

            @error('focus')
                <p role="alert" class="rounded-lg border border-neutral-600 bg-neutral-900 px-4 py-3 text-sm text-white">{{ $message }}</p>
            @enderror

            @if ($this->games->isEmpty())
                <div class="rounded-2xl border border-neutral-800 bg-neutral-900 p-8 sm:p-12">
                    <h2 class="font-heading text-2xl text-white">No matching games</h2>
                    <p class="mt-2 text-sm text-neutral-400">Try a different search or filter.</p>
                </div>
            @else
                <ul class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5" wire:loading.class="opacity-60" wire:target="search,setFilter">
                    @foreach ($this->games as $game)
                        <li wire:key="game-{{ $game->id }}" class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-neutral-800 bg-neutral-900">
                            <a href="{{ route('game.show', ['game' => $game, 'filter' => $filter]) }}" class="group block focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                                <img src="{{ $game->coverUrl() }}" data-fallback="{{ $game->image ?: asset('images/game-placeholder.svg') }}" x-on:error="if ($el.src !== $el.dataset.fallback) { $el.classList.replace('object-cover', 'object-contain'); $el.src = $el.dataset.fallback }" alt="" loading="lazy" class="aspect-[3/4] w-full bg-neutral-800 object-cover grayscale transition group-hover:grayscale-0 motion-reduce:transition-none">
                                <div class="px-4 pt-4">
                                    <h2 class="line-clamp-2 min-h-12 font-semibold leading-snug text-white group-hover:underline">{{ $game->name }}</h2>
                                </div>
                            </a>
                            <div class="mt-auto flex flex-col gap-3 p-4 pt-2">
                                @if ($game->pivot->focused_at !== null)
                                    <button type="button" wire:click="removeFromFocus({{ $game->id }})" wire:loading.attr="disabled" class="min-h-10 rounded-lg border border-neutral-600 px-3 text-sm font-medium text-white hover:bg-neutral-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Remove from focus</button>
                                @else
                                    <button type="button" wire:click="addToFocus({{ $game->id }})" wire:loading.attr="disabled" @disabled($this->focusCount >= 3) class="min-h-10 rounded-lg border border-neutral-600 px-3 text-sm font-medium text-white hover:bg-neutral-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:cursor-not-allowed disabled:border-neutral-800 disabled:text-neutral-500">{{ $this->focusCount >= 3 ? 'All places filled' : 'Add to focus' }}</button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>

                <div class="flex flex-col gap-4 border-t border-neutral-800 pt-5 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-neutral-400">Showing {{ $this->games->firstItem() }}–{{ $this->games->lastItem() }} of {{ $this->games->total() }} games</p>
                    {{ $this->games->links() }}
                </div>
            @endif
        </section>
    @endif
</div>
