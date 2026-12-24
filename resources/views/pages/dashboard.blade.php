<?php

use App\Models\Achievement;
use App\Models\SteamGame;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('components.signed-in-layout', ['title' => 'Dashboard'])] class extends Component
{
    /** @return array<int, array{game: SteamGame, total: int, unlocked: int, percentage: int, target: ?Achievement}> */
    #[Computed]
    public function focusSlots(): array
    {
        $user = auth()->user();
        $games = $user->steamGames()
            ->wherePivotNotNull('focused_at')
            ->orderByPivot('focused_at')
            ->limit(3)
            ->get();

        $achievementsByGame = $user->achievements()
            ->whereIn('achievements.steam_game_id', $games->modelKeys())
            ->get()
            ->groupBy('steam_game_id');

        return $games->map(function (SteamGame $game) use ($achievementsByGame): array {
            $achievements = $achievementsByGame->get($game->id, collect());
            $unachieved = $achievements->filter(fn (Achievement $achievement): bool => ! $achievement->pivot->achieved);
            $total = $achievements->count();
            $unlocked = $total - $unachieved->count();

            return [
                'game' => $game,
                'total' => $total,
                'unlocked' => $unlocked,
                'percentage' => $total > 0 ? (int) round($unlocked / $total * 100) : 0,
                'target' => $unachieved->shuffle()->first(),
            ];
        })->all();
    }
};
?>

<div class="flex flex-col gap-8">
    <div class="flex flex-col gap-2">
        <p class="text-xs uppercase tracking-widest text-neutral-400">Your games in focus</p>
        <h1 class="font-heading text-4xl tracking-tight text-white sm:text-6xl">Dashboard</h1>
    </div>

    <section class="grid gap-5 lg:grid-cols-3" aria-label="Focused games">
        @for ($slot = 0; $slot < 3; $slot++)
            @php($focus = $this->focusSlots[$slot] ?? null)

            @if ($focus === null)
                <div wire:key="focus-slot-{{ $slot }}" class="flex min-h-64 items-center justify-center rounded-2xl border border-dashed border-neutral-700 bg-neutral-900/50 p-8 text-center">
                    <p class="text-sm text-neutral-400">No game in focus</p>
                </div>
            @else
                <article wire:key="focus-slot-{{ $slot }}" class="flex min-w-0 flex-col overflow-hidden rounded-2xl border border-neutral-800 bg-neutral-900" @if ($focus['game']->pivot->achievements_fetched_at === null) wire:poll.10s.visible @endif>
                    <a href="{{ route('game.show', $focus['game']) }}" class="group block focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                        <img src="{{ $focus['game']->landscape_image ?: $focus['game']->coverUrl() }}" data-cover="{{ $focus['game']->coverUrl() }}" data-icon="{{ $focus['game']->image }}" data-placeholder="{{ asset('images/game-placeholder.svg') }}" x-on:error="if ($el.src !== $el.dataset.cover) { $el.src = $el.dataset.cover } else if ($el.dataset.icon && $el.src !== $el.dataset.icon) { $el.classList.replace('object-cover', 'object-contain'); $el.src = $el.dataset.icon } else if ($el.src !== $el.dataset.placeholder) { $el.classList.replace('object-cover', 'object-contain'); $el.src = $el.dataset.placeholder }" alt="" class="aspect-[3/2] w-full bg-neutral-800 object-cover grayscale transition group-hover:grayscale-0 motion-reduce:transition-none">
                        <h2 class="px-5 pt-5 font-heading text-2xl leading-tight text-white group-hover:underline">{{ $focus['game']->name }}</h2>
                    </a>

                    <div class="flex flex-1 flex-col gap-6 p-5">
                        <div class="flex flex-col gap-2">
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="text-neutral-400">Total unlock progress</span>
                                @if ($focus['game']->pivot->achievements_fetched_at === null)
                                    <span class="text-neutral-300">Progress pending</span>
                                @elseif ($focus['total'] === 0)
                                    <span class="text-neutral-300">No achievements available</span>
                                @else
                                    <span class="font-medium text-white">{{ $focus['unlocked'] }}/{{ $focus['total'] }} · {{ $focus['percentage'] }}%</span>
                                @endif
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-neutral-700" role="progressbar" aria-label="{{ $focus['game']->name }} achievement progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $focus['percentage'] }}">
                                <div class="h-full rounded-full bg-white" style="width: {{ $focus['percentage'] }}%"></div>
                            </div>
                        </div>

                        <div class="mt-auto border-t border-neutral-800 pt-5">
                            <h3 class="text-xs uppercase tracking-widest text-neutral-400">Achievement to reach</h3>
                            @if ($focus['target'] !== null)
                                <div class="mt-3 flex items-start gap-3">
                                    <img src="{{ $focus['target']->icon_gray ?: asset('images/achievement-placeholder.svg') }}" data-fallback="{{ asset('images/achievement-placeholder.svg') }}" x-on:error="if ($el.src !== $el.dataset.fallback) $el.src = $el.dataset.fallback" alt="" class="size-12 shrink-0 rounded bg-neutral-800 object-cover">
                                    <div class="min-w-0">
                                        <p class="font-medium text-neutral-200">{{ $focus['target']->display_name }}</p>
                                        @if ($focus['target']->description)
                                            <p class="mt-1 text-sm leading-relaxed text-neutral-400">{{ $focus['target']->description }}</p>
                                        @endif
                                    </div>
                                </div>
                            @else
                                <p class="mt-3 text-sm text-neutral-400">{{ $focus['game']->pivot->achievements_fetched_at === null ? 'Finding your achievements…' : ($focus['total'] === 0 ? 'No achievements available yet.' : 'All achievements unlocked.') }}</p>
                            @endif
                        </div>
                    </div>
                </article>
            @endif
        @endfor
    </section>
</div>
