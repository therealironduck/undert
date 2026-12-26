<?php

use App\Enums\UserFetchStatus;
use App\Jobs\FetchUserSteamGames;
use App\Models\SteamGame;
use App\Models\User;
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

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return ['echo-private:App.Models.User.'.auth()->id().',UserLibraryStatusChanged' => '$refresh'];
    }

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
        $games = auth()->user()->steamGames()->searchName($this->search);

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

        if (! auth()->user()->focusGame($gameId)) {
            $this->addError('focus', 'All focus slots are filled. Remove a game first.');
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
                'achievements_fetched_at' => null,
            ]);
        });

        unset($this->games, $this->focusCount);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-live-refresh :waiting="$this->fetchStatus->isInProgress()" />

    <div class="flex flex-col gap-2">
        <div class="flex items-center justify-between gap-4">
            <h1>Library</h1>
            <button type="button" wire:click="reloadLibrary" wire:loading.attr="disabled" wire:target="reloadLibrary" @disabled($this->fetchStatus->isInProgress()) class="btn">Reload library</button>
        </div>
        <div class="flex flex-wrap items-baseline justify-between gap-x-8 gap-y-1">
            <p class="text-muted">Find your next game to focus on from your Steam collection.</p>
            <p class="text-sm font-semibold">{{ $this->focusCount }} of {{ User::MAX_FOCUSED_GAMES }} games in focus</p>
        </div>
        <p class="max-w-prose text-sm text-muted">Missing a game from your Steam family? Play it at least once, then reload your library.</p>
    </div>

    @if ($this->fetchStatus->isInProgress())
        <div role="status" class="flex items-center gap-3 text-sm text-ink-2">
            <x-spinner class="size-4" />
            <span>{{ $this->fetchStatus === UserFetchStatus::Pending ? 'Steam library import queued…' : 'Importing your Steam library…' }}</span>
        </div>
    @elseif ($this->fetchStatus === UserFetchStatus::Failed)
        <p role="status" class="text-sm text-error">The Steam library import failed. You can reload it here.</p>
    @endif

    @if ($this->libraryCount === 0)
        <section class="flex flex-col gap-3 border-t border-rule py-12" aria-label="Empty library">
            <h2 class="text-2xl">Your library is empty</h2>
            <p class="max-w-prose text-muted">No games in your library yet. Your Steam games will appear here once they have been fetched.</p>
            @if ($this->fetchStatus->isInProgress())
                <p class="max-w-prose text-ink-2">Your Steam games are being imported. They will appear here automatically.</p>
            @elseif ($this->fetchStatus === UserFetchStatus::Failed)
                <p class="max-w-prose text-ink-2">The import failed. Use Reload library to try again.</p>
            @endif
        </section>
    @else
        <section aria-label="Steam games" class="flex flex-col gap-6">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:gap-5">
                <label class="lg:w-96" for="library-search">
                    <span class="sr-only">Search games by title</span>
                    <input id="library-search" type="search" wire:model.live.debounce.350ms="search" placeholder="Search {{ number_format($this->libraryCount) }} games by title" class="field">
                </label>

                <div class="flex flex-1 flex-wrap items-center gap-1" aria-label="Filter games">
                    @foreach (['all' => 'All games', 'available' => 'Not in focus', 'focused' => 'In focus'] as $value => $label)
                        <button type="button" wire:click="setFilter('{{ $value }}')" aria-pressed="{{ $filter === $value ? 'true' : 'false' }}" @class(['min-h-10 pointer-coarse:min-h-11 cursor-pointer rounded-control px-2.5 text-sm font-semibold whitespace-nowrap sm:px-3', 'bg-paper-3 text-ink' => $filter === $value, 'text-muted hover:text-ink active:text-ink-2' => $filter !== $value])>{{ $label }}</button>
                    @endforeach
                    <span class="ml-auto text-sm whitespace-nowrap text-muted tabular-nums">{{ $this->games->total() }} {{ Str::plural('game', $this->games->total()) }}</span>
                </div>
            </div>

            @error('focus')
                <p role="alert" class="text-sm text-error">{{ $message }}</p>
            @enderror

            @if ($this->games->isEmpty())
                <div class="flex flex-col gap-3 border-t border-rule py-12">
                    <h2 class="text-2xl">No matching games</h2>
                    <p class="text-muted">Try a different search or filter.</p>
                </div>
            @else
                <ul class="grid grid-cols-2 gap-x-4 gap-y-7 sm:grid-cols-4 lg:grid-cols-5 xl:grid-cols-7" wire:loading.class="opacity-60" wire:target="search,setFilter">
                    @foreach ($this->games as $game)
                        <li wire:key="game-{{ $game->id }}" class="flex min-w-0 flex-col gap-1">
                            <a href="{{ route('game.show', ['game' => $game, 'filter' => $filter]) }}" class="group flex flex-col gap-2.5 rounded-image">
                                <x-fallback-image :cover="[$game->coverUrl()]" :contain="[$game->image, asset('images/game-placeholder.svg')]" loading="lazy" class="aspect-[2/3] w-full rounded-image bg-paper-3 [&.object-contain]:p-8" />
                                <h2 class="line-clamp-3 font-body text-sm leading-snug font-semibold tracking-normal text-wrap group-hover:underline">{{ $game->name }}</h2>
                            </a>
                            <div class="mt-auto">
                                @if ($game->pivot->focused_at !== null)
                                    <button type="button" wire:click="removeFromFocus({{ $game->id }})" wire:loading.attr="disabled" aria-label="Remove from focus: {{ $game->name }}" class="btn btn-text mx-0 px-0">Remove from focus</button>
                                @else
                                    <button type="button" wire:click="addToFocus({{ $game->id }})" wire:loading.attr="disabled" @disabled($this->focusCount >= User::MAX_FOCUSED_GAMES) aria-label="{{ $this->focusCount >= User::MAX_FOCUSED_GAMES ? 'All places filled' : 'Add to focus' }}: {{ $game->name }}" class="btn btn-text mx-0 px-0">{{ $this->focusCount >= User::MAX_FOCUSED_GAMES ? 'All places filled' : 'Add to focus' }}</button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>

                <div class="flex flex-col gap-4 border-t border-rule pt-5 lg:flex-row lg:items-center lg:justify-between">
                    <p class="text-sm text-muted tabular-nums">Showing {{ $this->games->firstItem() }}–{{ $this->games->lastItem() }} of {{ $this->games->total() }} games</p>
                    {{ $this->games->links('components.pagination') }}
                </div>
            @endif
        </section>
    @endif
</div>
