<?php

use App\Enums\AchievementProgressStatus;
use App\Enums\UserFetchStatus;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

new #[Layout('components.signed-in-layout', ['title' => 'Dashboard'])] class extends Component
{
    private const int PICKER_PAGE_SIZE = 30;

    #[Locked]
    public bool $isPickingGame = false;

    #[Locked]
    public ?int $swappedGameId = null;

    #[Locked]
    public int $pickerLimit = self::PICKER_PAGE_SIZE;

    public string $search = '';

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        $channel = 'echo-private:App.Models.User.'.auth()->id();

        return [
            $channel.',UserAchievementsFetched' => '$refresh',
            $channel.',UserLibraryStatusChanged' => '$refresh',
            $channel.',GameLandscapeImageFetched' => '$refresh',
            $channel.',GameConnectionChanged' => '$refresh',
            'game-connection-changed' => '$refresh',
            'focus-swapped' => '$refresh',
        ];
    }

    #[Computed]
    public function fetchStatus(): UserFetchStatus
    {
        return auth()->user()->fresh()->fetch_status;
    }

    #[Computed]
    public function isWaitingForSteam(): bool
    {
        return $this->fetchStatus->isInProgress()
            || collect($this->focusSlots)->contains('status', AchievementProgressStatus::Pending);
    }

    /** @return array<int, array<string, mixed>> */
    #[Computed]
    public function focusSlots(): array
    {
        return auth()->user()->focusSlots();
    }

    /** A failed refetch keeps the earlier progress on screen, so the player has to be told that it is outdated. */
    #[Computed]
    public function hasOutdatedProgress(): bool
    {
        return collect($this->focusSlots)->contains(
            fn (array $focus): bool => $focus['progress']['status'] === AchievementProgressStatus::Available && $focus['game']->pivot->achievements_fetch_failed,
        );
    }

    /**
     * Games that can still be focused, with one extra record when there are more to load.
     *
     * @return Collection<int, SteamGame>
     */
    #[Computed]
    public function selectableGames(): Collection
    {
        return auth()->user()->steamGames()
            ->searchName($this->search)
            ->wherePivotNull('focused_at')
            ->orderBy('steam_games.name')
            ->orderBy('steam_games.id')
            ->limit($this->pickerLimit + 1)
            ->get();
    }

    /** The focused game the picker replaces, or null when it fills an empty slot. */
    #[Computed]
    public function swappedGame(): ?SteamGame
    {
        return collect($this->focusSlots)->pluck('game')->firstWhere('id', $this->swappedGameId);
    }

    public function openGamePicker(?int $swappedGameId = null): void
    {
        $this->swappedGameId = $swappedGameId;
        $this->isPickingGame = true;
    }

    public function closeGamePicker(): void
    {
        $this->reset('isPickingGame', 'swappedGameId', 'pickerLimit', 'search');
        $this->resetErrorBag('focus');
    }

    public function updatedSearch(): void
    {
        $this->reset('pickerLimit');
    }

    public function loadMoreGames(): void
    {
        $this->pickerLimit += self::PICKER_PAGE_SIZE;
    }

    public function selectGame(int $gameId): void
    {
        $this->resetErrorBag('focus');

        if (auth()->user()->focusGame($gameId, $this->swappedGameId)) {
            $this->dispatch('game-selected');
        } else {
            $this->addError('focus', 'All focus slots are filled. Remove a game first.');
        }

        unset($this->focusSlots, $this->selectableGames, $this->swappedGame);
    }

    /** @return Collection<int, GameConnection> */
    #[Computed]
    public function receivedRequests(): Collection
    {
        return GameConnection::query()
            ->with(['requester', 'steamGame'])
            ->pending()
            ->where('recipient_id', auth()->id())
            ->oldest('id')
            ->get();
    }

    public function acceptRequest(int $connectionId): void
    {
        $this->resetErrorBag('requests');
        $gameId = $this->receivedRequests->find($connectionId)?->steam_game_id;

        if ($gameId === null || ! auth()->user()->acceptGameConnection($connectionId)) {
            $this->addError('requests', 'This request is no longer open.');
        } elseif (! auth()->user()->focusGame($gameId)) {
            $this->dispatch('open-focus-swap', gameId: $gameId);
        }

        $this->refreshRequests();
    }

    public function declineRequest(int $connectionId): void
    {
        $this->resetErrorBag('requests');
        auth()->user()->removeGameConnection($connectionId);
        $this->refreshRequests();
    }

    private function refreshRequests(): void
    {
        unset($this->receivedRequests, $this->focusSlots);
        $this->dispatch('game-connection-changed')->to('connection-request-count');
    }

    /** Queues a new achievement fetch for every focused game that is not already waiting for one, and for the partners who play along. */
    public function refetchAchievements(): void
    {
        foreach ($this->focusSlots as $focus) {
            auth()->user()->refetchAchievements($focus['game']->id);

            $focus['partner']?->refetchAchievements($focus['game']->id);
        }

        unset($this->focusSlots, $this->isWaitingForSteam, $this->hasOutdatedProgress);
    }

    public function removeFromFocus(int $gameId): void
    {
        auth()->user()->unfocusGame($gameId);

        unset($this->focusSlots, $this->isWaitingForSteam, $this->hasOutdatedProgress);
    }

    public function rollAchievement(int $gameId, ?int $seenAchievementId = null): void
    {
        auth()->user()->rollAchievement($gameId, $seenAchievementId);

        unset($this->focusSlots);
    }
};
?>

<div x-data x-on:game-selected.window="$refs.gamePicker.close()" class="flex flex-col gap-6">
    <x-live-refresh :waiting="$this->isWaitingForSteam" />

    {{-- Stays ahead of the content that comes and goes, because the browser closes an open dialog when an update moves it. --}}
    <livewire:game-connection-dialog />
    <livewire:focus-swap-dialog />

    <x-private-games-notice />

    @error('requests')
        <p role="alert" class="text-sm text-error">{{ $message }}</p>
    @enderror

    @if ($this->receivedRequests->isNotEmpty())
        <section class="flex flex-col gap-3" aria-labelledby="requests-title">
            <h2 id="requests-title">Requests to play together</h2>
            <ul class="flex flex-col divide-y divide-rule border-y border-rule">
                @foreach ($this->receivedRequests as $request)
                    <li wire:key="request-{{ $request->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-3 py-4">
                        <x-avatar :user="$request->requester" />
                        <p class="min-w-0 flex-1 basis-48 break-words text-ink-2"><span class="font-semibold text-ink">{{ $request->requester->name }}</span> wants to play <span class="font-semibold text-ink">{{ $request->steamGame->name }}</span> with you</p>
                        <div class="flex gap-2">
                            <button type="button" wire:click="declineRequest({{ $request->id }})" wire:loading.attr="disabled" wire:target="declineRequest({{ $request->id }}), acceptRequest({{ $request->id }})" aria-label="Decline {{ $request->requester->name }} for {{ $request->steamGame->name }}" class="btn">Decline</button>
                            @if ($request->steamGame->dedicatedGame() === null)
                                <button type="button" wire:click="acceptRequest({{ $request->id }})" wire:loading.attr="disabled" wire:target="declineRequest({{ $request->id }}), acceptRequest({{ $request->id }})" aria-label="Accept {{ $request->requester->name }} for {{ $request->steamGame->name }}" class="btn btn-primary">Accept</button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="flex flex-col gap-2">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
            <h1>Your games in focus</h1>
            @if ($this->focusSlots !== [])
                <button type="button" wire:click="refetchAchievements" wire:loading.attr="disabled" wire:target="refetchAchievements" @disabled(collect($this->focusSlots)->every('progress.status', AchievementProgressStatus::Pending)) class="btn">Refetch achievements</button>
            @endif
        </div>
        @if ($this->hasOutdatedProgress)
            <p role="status" class="text-sm text-error">Steam could not be reached for every game. Your last known progress is shown.</p>
        @endif
    </div>

    <section class="flex flex-col gap-4" aria-label="Focused games">
        @for ($slot = 0; $slot < User::MAX_FOCUSED_GAMES; $slot++)
            @php($focus = $this->focusSlots[$slot] ?? null)
            @php($dedicatedGame = $focus === null ? null : $focus['game']->dedicatedGame())

            @if ($focus === null)
                <div wire:key="focus-slot-{{ $slot }}" class="flex min-h-40 flex-col items-start justify-center gap-4 rounded-card border border-rule p-5 sm:flex-row sm:items-center sm:justify-between lg:px-8">
                    <p class="text-lg text-muted">No game in focus</p>
                    <button type="button" x-on:click="$refs.gamePicker.showModal()" wire:click="openGamePicker" aria-haspopup="dialog" class="btn">Select game</button>
                </div>
            @else
                <article wire:key="focus-slot-{{ $slot }}" class="relative isolate flex min-w-0 flex-col overflow-hidden rounded-card bg-paper-2 lg:min-h-58">
                    {{-- The title below is the same link, so assistive technology and the keyboard skip this one. --}}
                    <a href="{{ route('game.show', $focus['game']) }}" tabindex="-1" aria-hidden="true" class="peer block">
                        <x-fallback-image :cover="[$focus['game']->landscapeUrl(), $focus['game']->coverUrl()]" :contain="[$focus['game']->iconUrl(), asset('images/game-placeholder.svg')]" class="game-art art-fade aspect-video w-full lg:absolute lg:inset-y-0 lg:right-0 lg:-z-10 lg:aspect-auto lg:h-full lg:w-[54%] object-[50%_20%]" />
                    </a>
                    <div class="mx-5 mt-2 flex items-start justify-between gap-3 peer-hover:[&_a]:underline lg:mt-3 lg:mr-0 lg:ml-8 lg:w-[calc(49%-2rem)]">
                        <h2 class="py-2 font-body text-lg font-semibold tracking-normal text-ink-2"><a href="{{ route('game.show', $focus['game']) }}" class="hover:underline">{{ $focus['game']->name }}</a></h2>
                        @if ($dedicatedGame === null)
                            <div class="-mr-2.5 flex shrink-0 pointer-coarse:-mr-3">
                                @if ($focus['hasOpenRequest'])
                                    <x-connection-button :game="$focus['game']" label="View request" class="btn-text mx-0" />
                                @else
                                    <x-connection-button :game="$focus['game']" :partner="$focus['partner']" icon-only />
                                @endif
                                @unless ($focus['isCompleted'])
                                    <button type="button" x-on:click="$refs.gamePicker.showModal()" wire:click="openGamePicker({{ $focus['game']->id }})" aria-haspopup="dialog" aria-label="Swap {{ $focus['game']->name }}" title="Swap game" class="btn btn-text btn-icon"><x-swap class="size-5" /></button>
                                @endunless
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-1 flex-col justify-between gap-5 px-5 pt-2 pb-5 lg:gap-4 lg:pt-1 lg:w-[49%] lg:pr-0 lg:pb-5 lg:pl-8">
                        @if ($dedicatedGame !== null)
                            <x-dedicated-game-notice :game="$focus['game']" />
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route($dedicatedGame->routeName()) }}" class="btn btn-primary">Open {{ $dedicatedGame->label() }} page</a>
                                <x-focus-button :game="$focus['game']" :is-full="false" />
                            </div>
                        @else
                            <div>
                                <x-focus-goal :focus="$focus" show-latest-unlocks />
                            </div>

                            <div class="flex flex-wrap items-end gap-x-8 gap-y-4">
                                <x-focus-progress :focus="$focus" />

                                <div class="flex min-w-0 flex-wrap items-center gap-2">
                                    <x-reroll-button :focus="$focus" />
                                    @if ($focus['isCompleted'])
                                        <button type="button" x-on:click="$refs.gamePicker.showModal()" wire:click="openGamePicker({{ $focus['game']->id }})" aria-haspopup="dialog" aria-label="Swap {{ $focus['game']->name }}" class="btn btn-primary">Swap</button>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </article>
            @endif
        @endfor
    </section>

    {{-- The browser owns the dialog's open attribute, so Livewire must not morph it away. --}}
    <dialog x-ref="gamePicker" wire:ignore.self x-on:close="$wire.closeGamePicker()" x-on:click.self="$el.close()" aria-labelledby="game-picker-title" class="m-auto h-[min(40rem,85dvh)] w-[calc(100%-2.5rem)] max-w-lg flex-col overflow-hidden rounded-card border border-edge bg-paper-2 text-ink backdrop:bg-paper/80 open:flex">
        <div class="flex flex-col gap-4 border-b border-rule p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 id="game-picker-title" class="truncate text-2xl">{{ $this->swappedGame ? 'Swap '.$this->swappedGame->name : 'Select a game' }}</h2>
                <button type="button" x-on:click="$refs.gamePicker.close()" class="btn btn-text shrink-0">Close</button>
            </div>
            @if ($this->swappedGame)
                <button type="button" x-on:click="$refs.gamePicker.close()" wire:click="removeFromFocus({{ $this->swappedGame->id }})" aria-label="Remove from focus: {{ $this->swappedGame->name }}" class="btn w-full">Remove from focus</button>
            @endif
            <input type="search" autofocus autocomplete="off" wire:model.live.debounce.350ms="search" aria-label="Search games by title" placeholder="Search games by title" class="field">
            @error('focus')
                <p role="alert" class="text-sm text-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-2" wire:loading.class="opacity-60" wire:target="search,selectGame">
            @if (! $isPickingGame)
                <p class="p-3 text-sm text-muted">Loading games…</p>
            @elseif ($this->selectableGames->isEmpty() && trim($search) !== '')
                <p class="p-3 text-sm text-muted">No matching games. Try a different search.</p>
            @elseif ($this->selectableGames->isEmpty() && $this->fetchStatus->isInProgress())
                <div role="status" class="flex items-center gap-3 p-3 text-sm text-ink-2">
                    <x-spinner class="size-4" />
                    <span>Importing your Steam library…</span>
                </div>
            @elseif ($this->selectableGames->isEmpty())
                <p class="p-3 text-sm text-muted">{{ $this->fetchStatus === UserFetchStatus::Failed ? 'The Steam library import failed. Reload it from your library.' : 'No games available to select.' }}</p>
            @else
                <ul>
                    @foreach ($this->selectableGames->take($pickerLimit) as $game)
                        <li wire:key="selectable-game-{{ $game->id }}">
                            <button type="button" wire:click="selectGame({{ $game->id }})" wire:loading.attr="disabled" wire:target="selectGame" class="flex w-full cursor-pointer items-center gap-4 rounded-control p-2 text-left font-semibold hover:bg-paper-3 focus-visible:-outline-offset-2 active:bg-rule disabled:cursor-not-allowed disabled:opacity-55">
                                <x-fallback-image :cover="[$game->coverUrl()]" :contain="[$game->iconUrl(), asset('images/game-placeholder.svg')]" loading="lazy" class="aspect-[2/3] w-12 shrink-0 rounded-image bg-paper-3" />
                                <span class="min-w-0 break-words">{{ $game->name }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
                @if ($this->selectableGames->count() > $pickerLimit)
                    <p wire:key="load-more-{{ $pickerLimit }}" wire:intersect="loadMoreGames" class="p-3 text-sm text-muted">Loading more games…</p>
                @endif
            @endif
        </div>
    </dialog>
</div>
