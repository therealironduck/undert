<?php

use App\Enums\AchievementProgressStatus;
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
        return ['echo-private:App.Models.User.'.auth()->id().',UserAchievementsFetched' => '$refresh'];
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
};
?>

<div class="flex flex-col gap-8">
    <x-live-refresh :waiting="$this->game->pivot->focused_at !== null && $this->game->achievementProgressStatus() === AchievementProgressStatus::Pending" />

    <a href="{{ route('library', ['filter' => $filter]) }}" class="w-fit text-sm text-neutral-400 underline underline-offset-4 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Back to library</a>

    <section class="grid gap-8 md:grid-cols-[minmax(0,18rem)_1fr]">
        <x-fallback-image :cover="[$this->game->coverUrl()]" :contain="[$this->game->image, asset('images/game-placeholder.svg')]" class="aspect-[3/4] w-full max-w-sm rounded-xl bg-neutral-900 grayscale" />
        <div class="flex flex-col gap-6">
            <h1 class="font-heading text-4xl tracking-tight text-white sm:text-6xl">{{ $this->game->name }}</h1>

            <div class="max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-5">
                <h2 class="text-sm text-neutral-400">Achievements</h2>
                <p class="mt-2 text-2xl font-semibold text-white">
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
            </div>

            <p class="text-sm text-neutral-400">{{ $this->game->pivot->focused_at === null ? 'Not in focus' : 'In focus' }}</p>
        </div>
    </section>
</div>
