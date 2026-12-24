<?php

use App\Models\SteamGame;
use Illuminate\Support\Facades\Auth;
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

    /** @return array{total: int, unlocked: int} */
    #[Computed]
    public function achievementProgress(): array
    {
        $achievements = Auth::user()->achievements()
            ->where('achievements.steam_game_id', $this->gameId);

        return [
            'total' => $achievements->count(),
            'unlocked' => $achievements->wherePivot('achieved', true)->count(),
        ];
    }
};
?>

<div class="flex flex-col gap-8">
    <a href="{{ route('library', ['filter' => $filter]) }}" class="w-fit text-sm text-neutral-400 underline underline-offset-4 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Back to library</a>

    <section class="grid gap-8 md:grid-cols-[minmax(0,18rem)_1fr]">
        <img src="{{ $this->game->coverUrl() }}" data-fallback="{{ $this->game->image ?: asset('images/game-placeholder.svg') }}" x-on:error="if ($el.src !== $el.dataset.fallback) { $el.classList.replace('object-cover', 'object-contain'); $el.src = $el.dataset.fallback }" alt="" class="aspect-[3/4] w-full max-w-sm rounded-xl bg-neutral-900 object-cover grayscale">
        <div class="flex flex-col gap-6">
            <h1 class="font-heading text-4xl tracking-tight text-white sm:text-6xl">{{ $this->game->name }}</h1>

            <div class="max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-5" @if ($this->game->pivot->focused_at !== null && $this->game->pivot->achievements_fetched_at === null) wire:poll.10s.visible @endif>
                <h2 class="text-sm text-neutral-400">Achievements</h2>
                <p class="mt-2 text-2xl font-semibold text-white">
                    @if ($this->game->pivot->focused_at === null)
                        Add to focus to see progress
                    @elseif ($this->game->pivot->achievements_fetched_at === null)
                        Progress pending
                    @elseif ($this->achievementProgress['total'] === 0)
                        No achievement progress available
                    @else
                        {{ $this->achievementProgress['unlocked'] }} of {{ $this->achievementProgress['total'] }} unlocked
                    @endif
                </p>
            </div>

            <p class="text-sm text-neutral-400">{{ $this->game->pivot->focused_at === null ? 'Not in focus' : 'In focus' }}</p>
        </div>
    </section>
</div>
