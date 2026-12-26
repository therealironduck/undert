<?php

use App\Enums\UserFetchStatus;
use App\Jobs\FetchUserSteamGames;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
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
        $channel = 'echo-private:App.Models.User.'.auth()->id();

        return [
            $channel.',UserLibraryStatusChanged' => '$refresh',
            $channel.',GameConnectionChanged' => '$refresh',
            'game-connection-changed' => '$refresh',
        ];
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

    /**
     * The players connected to the games on this page, keyed by game.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function partners(): Collection
    {
        return GameConnection::query()
            ->with(['requester', 'recipient'])
            ->involving(auth()->user())
            ->accepted()
            ->whereIn('steam_game_id', $this->games->pluck('id'))
            ->get()
            ->toBase()
            ->mapWithKeys(fn (GameConnection $connection): array => [$connection->steam_game_id => $connection->partnerOf(auth()->user())]);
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
        auth()->user()->unfocusGame($gameId);

        unset($this->games, $this->focusCount);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-live-refresh :waiting="$this->fetchStatus->isInProgress()" />

    {{-- Stays ahead of the content that comes and goes, because the browser closes an open dialog when an update moves it. --}}
    <livewire:game-connection-dialog />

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
                        <li wire:key="game-{{ $game->id }}" class="flex min-w-0 flex-col gap-2.5">
                            {{-- The title below is the same link, so assistive technology and the keyboard skip this one. --}}
                            <a href="{{ route('game.show', ['game' => $game, 'filter' => $filter]) }}" tabindex="-1" aria-hidden="true" class="peer block">
                                <x-fallback-image :cover="[$game->coverUrl()]" :contain="[$game->image, asset('images/game-placeholder.svg')]" loading="lazy" class="aspect-[2/3] w-full rounded-image bg-paper-3 [&.object-contain]:p-8" />
                            </a>
                            <div class="flex items-start justify-between gap-1 peer-hover:[&_a]:underline">
                                <h2 class="font-body text-sm leading-snug font-semibold tracking-normal text-wrap"><a href="{{ route('game.show', ['game' => $game, 'filter' => $filter]) }}" class="line-clamp-3 rounded-image hover:underline">{{ $game->name }}</a></h2>
                                @if ($partner = $this->partners->get($game->id))
                                    {{-- The negative margins keep the icon level with the title without its tap area adding height. --}}
                                    <x-connection-button :game="$game" :partner="$partner" icon-only class="-my-2.5 -mr-2.5 shrink-0 pointer-coarse:-my-3 pointer-coarse:-mr-3" />
                                @endif
                            </div>
                            @if ($game->pivot->focused_at !== null)
                                <button type="button" wire:click="removeFromFocus({{ $game->id }})" wire:loading.attr="disabled" aria-label="Remove from focus: {{ $game->name }}" class="btn mt-auto w-full px-1 leading-tight whitespace-normal">Remove from focus</button>
                            @else
                                <button type="button" wire:click="addToFocus({{ $game->id }})" wire:loading.attr="disabled" @disabled($this->focusCount >= User::MAX_FOCUSED_GAMES) aria-label="{{ $this->focusCount >= User::MAX_FOCUSED_GAMES ? 'All places filled' : 'Add to focus' }}: {{ $game->name }}" class="btn mt-auto w-full px-1 leading-tight whitespace-normal disabled:border-rule">{{ $this->focusCount >= User::MAX_FOCUSED_GAMES ? 'All places filled' : 'Add to focus' }}</button>
                            @endif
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
