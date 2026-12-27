<?php

use App\Enums\AchievementProgressStatus;
use App\Models\Achievement;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('components.signed-in-layout', ['title' => 'Game'])] class extends Component
{
    #[Locked]
    public int $gameId;

    #[Url]
    public string $filter = 'all';

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        $channel = 'echo-private:App.Models.User.'.auth()->id();

        return [
            $channel.',UserAchievementsFetched' => '$refresh',
            $channel.',GameLandscapeImageFetched' => '$refresh',
            $channel.',GameConnectionChanged' => '$refresh',
            'game-connection-changed' => '$refresh',
            'focus-swapped' => '$refresh',
        ];
    }

    public function mount(SteamGame $game): void
    {
        $this->gameId = $game->id;
        $this->game();
    }

    #[Computed]
    public function game(): SteamGame
    {
        return auth()->user()->steamGames()->findOrFail($this->gameId);
    }

    /**
     * What the player works towards in this game, or null while it is not in focus.
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function focus(): ?array
    {
        return auth()->user()->focusSlots($this->gameId)[0] ?? null;
    }

    #[Computed]
    public function isFocusFull(): bool
    {
        return auth()->user()->steamGames()->wherePivotNotNull('focused_at')->count() >= User::MAX_FOCUSED_GAMES;
    }

    /**
     * Every achievement with this player's own progress, the latest unlocks first.
     *
     * @return Collection<int, Achievement>
     */
    #[Computed]
    public function achievements(): Collection
    {
        if ($this->focus === null || $this->focus['progress']['status'] !== AchievementProgressStatus::Available) {
            return new Collection;
        }

        return auth()->user()->achievements()
            ->where('achievements.steam_game_id', $this->gameId)
            ->orderByPivot('unlock_time', 'desc')
            ->orderBy('achievements.display_name')
            ->orderBy('achievements.id')
            ->get();
    }

    /**
     * Which achievements only the connected partner, only this player, both or neither of them has unlocked.
     * Null until both have the game in focus with progress that Steam has shared.
     *
     * @return array{partner: Collection<int, Achievement>, player: Collection<int, Achievement>, both: Collection<int, Achievement>, neither: Collection<int, Achievement>}|null
     */
    #[Computed]
    public function comparison(): ?array
    {
        $focus = $this->focus;

        if ($focus === null || $focus['partner'] === null || $focus['isWaitingForPartner'] || $focus['status'] !== AchievementProgressStatus::Available) {
            return null;
        }

        [$playerUnlocks, $playerLocked] = $this->achievements
            ->keyBy('id')
            ->partition(fn (Achievement $achievement): bool => (bool) $achievement->pivot->achieved);
        $partnerUnlocks = $focus['partner']->achievements()
            ->where('achievements.steam_game_id', $this->gameId)
            ->wherePivot('achieved', true)
            ->orderByPivot('unlock_time', 'desc')
            ->orderBy('achievements.display_name')
            ->orderBy('achievements.id')
            ->get()
            ->keyBy('id');

        return [
            'partner' => $partnerUnlocks->diffKeys($playerUnlocks),
            'player' => $playerUnlocks->diffKeys($partnerUnlocks),
            'both' => $playerUnlocks->intersectByKeys($partnerUnlocks),
            'neither' => $playerLocked->diffKeys($partnerUnlocks),
        ];
    }

    /** The accepted connection when there is one, or else an open request. */
    #[Computed]
    public function connection(): ?GameConnection
    {
        return GameConnection::query()
            ->with(['requester', 'recipient'])
            ->involving(auth()->user())
            ->where('steam_game_id', $this->gameId)
            ->orderByRaw('accepted_at is null')
            ->oldest('id')
            ->first();
    }

    public function addToFocus(int $gameId): void
    {
        $this->resetErrorBag('focus');

        if (! auth()->user()->focusGame($gameId)) {
            $this->addError('focus', 'All focus slots are filled. Swap this game with another one.');
        }

        $this->refreshFocus();
    }

    public function removeFromFocus(int $gameId): void
    {
        $this->resetErrorBag('focus');
        auth()->user()->unfocusGame($gameId);
        $this->refreshFocus();
    }

    public function rollAchievement(int $gameId, ?int $seenAchievementId = null): void
    {
        auth()->user()->rollAchievement($gameId, $seenAchievementId);
        $this->refreshFocus();
    }

    private function refreshFocus(): void
    {
        unset($this->game, $this->focus, $this->isFocusFull, $this->achievements, $this->comparison);
    }
};
?>

@php($dedicatedGame = $this->game->dedicatedGame())

<div class="flex flex-col gap-4">
    <x-live-refresh :waiting="$this->focus !== null && $this->focus['status'] === AchievementProgressStatus::Pending" />

    {{-- Stays ahead of the content that comes and goes, because the browser closes an open dialog when an update moves it. --}}
    <livewire:game-connection-dialog />
    <livewire:focus-swap-dialog />

    <a href="{{ route('library', ['filter' => $filter]) }}" class="flex min-h-10 pointer-coarse:min-h-11 w-fit items-center text-sm text-ink-2 underline hover:text-ink active:text-muted">Back to library</a>

    <section class="relative isolate flex flex-col overflow-hidden rounded-card bg-paper-2 lg:min-h-112">
        <x-fallback-image :cover="[$this->game->landscapeUrl(), $this->game->coverUrl()]" :contain="[$this->game->iconUrl(), asset('images/game-placeholder.svg')]" @class([
            'game-art lg:absolute lg:inset-y-0 lg:right-0 lg:-z-10 lg:h-full',
            'art-fade aspect-video w-full lg:aspect-auto lg:w-[56%]' => $this->game->landscape_image,
            'mx-5 mt-5 aspect-[2/3] w-44 rounded-image lg:m-0 lg:w-auto lg:rounded-none' => ! $this->game->landscape_image,
        ]) />

        <div class="flex flex-1 flex-col justify-between gap-10 p-5 lg:w-1/2 lg:p-10">
            <h1 class="text-3xl lg:text-display">{{ $this->game->name }}</h1>

            <div class="flex flex-col gap-6">
                <h2 class="sr-only">Focus</h2>
                @if ($dedicatedGame !== null)
                    <x-dedicated-game-notice :game="$this->game" />
                @elseif ($this->focus === null)
                    <div class="flex flex-col gap-1">
                        <p class="text-xl font-semibold">Not in focus</p>
                        <p class="text-ink-2">Add to focus to see progress</p>
                    </div>
                @else
                    <div wire:key="focus-goal">
                        <x-focus-goal :focus="$this->focus" />
                    </div>
                    <div wire:key="focus-progress" class="flex">
                        <x-focus-progress :focus="$this->focus" />
                    </div>
                @endif

                @if ($this->connection !== null && $this->connection->accepted_at === null)
                    <p class="text-ink-2">{{ $this->connection->requester_id === auth()->id()
                        ? 'Waiting for '.$this->connection->recipient->name.' to answer your request'
                        : $this->connection->requester->name.' wants to play this with you' }}</p>
                @endif
                @error('focus')
                    <p role="alert" class="text-sm text-error">{{ $message }}</p>
                @enderror

                <div class="flex flex-wrap items-center gap-2">
                    @if ($dedicatedGame !== null)
                        <a href="{{ route($dedicatedGame->routeName()) }}" class="btn btn-primary">Open {{ $dedicatedGame->label() }} page</a>
                    @elseif ($this->focus !== null)
                        <x-reroll-button wire:key="reroll" :focus="$this->focus" />
                    @endif
                    @if ($dedicatedGame === null || $this->focus !== null)
                        <x-focus-button wire:key="focus-button" :game="$this->game" :is-full="$this->isFocusFull" @class(['btn-primary' => $this->focus === null]) />
                    @endif
                    @if ($dedicatedGame === null || $this->connection !== null)
                        <x-connection-button wire:key="connection-button" :game="$this->game" :partner="$this->connection?->accepted_at === null ? null : $this->connection->partnerOf(auth()->user())" :label="$this->connection === null ? 'Play together' : 'View request'" />
                    @endif
                </div>
            </div>
        </div>
    </section>

    @if ($this->comparison !== null)
        <x-achievement-comparison wire:key="comparison" :partner="$this->focus['partner']" :comparison="$this->comparison" :always-colored="$dedicatedGame !== null" />
    @endif

    @if ($this->achievements->isNotEmpty())
        @php([$unlocked, $locked] = $this->achievements->partition(fn (Achievement $achievement): bool => (bool) $achievement->pivot->achieved))
        <section class="flex flex-col gap-8 pt-6" aria-labelledby="achievements-title">
            <div class="flex flex-wrap items-baseline justify-between gap-x-8 gap-y-1">
                <h2 id="achievements-title" class="text-2xl">Achievements</h2>
                <p class="text-sm font-semibold tabular-nums">{{ $unlocked->count() }} of {{ $this->achievements->count() }} unlocked</p>
            </div>
            @if ($this->focus['game']->pivot->achievements_fetch_failed)
                <p role="status" class="text-sm text-error">Steam could not be reached. Your last known progress is shown.</p>
            @endif
            @if ($locked->isNotEmpty())
                <x-achievement-list title="Still to unlock" :achievements="$locked" :always-colored="$dedicatedGame !== null" />
            @endif
            @if ($unlocked->isNotEmpty())
                <x-achievement-list title="Unlocked" :achievements="$unlocked" />
            @endif
        </section>
    @endif
</div>
