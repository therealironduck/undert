<?php

use App\Enums\AchievementProgressStatus;
use App\Models\GameConnection;
use App\Models\SteamGame;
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
            $channel.',GameConnectionChanged' => '$refresh',
            'game-connection-changed' => '$refresh',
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
        $user = auth()->user();

        return $user->steamGames()->withAchievementProgress($user)->findOrFail($this->gameId);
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
};
?>

<div class="flex flex-col gap-4">
    <x-live-refresh :waiting="$this->game->pivot->focused_at !== null && $this->game->achievementProgressStatus() === AchievementProgressStatus::Pending" />

    {{-- Stays ahead of the content that comes and goes, because the browser closes an open dialog when an update moves it. --}}
    <livewire:game-connection-dialog />

    <a href="{{ route('library', ['filter' => $filter]) }}" class="flex min-h-10 pointer-coarse:min-h-11 w-fit items-center text-sm text-ink-2 underline hover:text-ink active:text-muted">Back to library</a>

    <section class="relative isolate flex flex-col overflow-hidden rounded-card bg-paper-2 lg:min-h-112">
        <x-fallback-image :cover="[$this->game->landscape_image, $this->game->coverUrl()]" :contain="[$this->game->image, asset('images/game-placeholder.svg')]" @class([
            'game-art lg:absolute lg:inset-y-0 lg:right-0 lg:-z-10 lg:h-full',
            'art-fade aspect-video w-full lg:aspect-auto lg:w-[56%]' => $this->game->landscape_image,
            'mx-5 mt-5 aspect-[2/3] w-44 rounded-image lg:m-0 lg:w-auto lg:rounded-none' => ! $this->game->landscape_image,
        ]) />

        <div class="flex flex-1 flex-col justify-between gap-10 p-5 lg:w-1/2 lg:p-10">
            <h1 class="text-3xl lg:text-display">{{ $this->game->name }}</h1>

            <div class="flex flex-col gap-3">
                <h2 class="font-body text-sm tracking-normal text-muted">Achievements</h2>
                <p class="text-xl font-semibold tabular-nums">
                    @if ($this->game->pivot->focused_at === null)
                        Add to focus to see progress
                    @elseif ($this->game->achievementProgressStatus() === AchievementProgressStatus::Pending)
                        <span role="status" class="flex items-center gap-3">
                            <x-spinner class="size-5" />
                            Loading from Steam…
                        </span>
                    @else
                        {{ match ($this->game->achievementProgressStatus()) {
                            AchievementProgressStatus::Unavailable => 'Progress unavailable',
                            AchievementProgressStatus::Empty => 'No achievements available',
                            AchievementProgressStatus::Available => $this->game->unlocked_achievements_count.' of '.$this->game->player_achievements_count.' unlocked',
                        } }}
                    @endif
                </p>
                <p class="text-ink-2">{{ $this->game->pivot->focused_at === null ? 'Not in focus' : 'In focus' }}</p>
                @if ($this->connection !== null && $this->connection->accepted_at === null)
                    <p class="text-ink-2">{{ $this->connection->requester_id === auth()->id()
                        ? 'Waiting for '.$this->connection->recipient->name.' to answer your request'
                        : $this->connection->requester->name.' wants to play this with you' }}</p>
                @endif
                <x-connection-button :game="$this->game" :partner="$this->connection?->accepted_at === null ? null : $this->connection->partnerOf(auth()->user())" :label="$this->connection === null ? 'Play together' : 'View request'" class="self-start" />
            </div>
        </div>
    </section>
</div>
