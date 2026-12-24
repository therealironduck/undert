<?php

use App\Enums\AchievementProgressStatus;
use App\Enums\UserFetchStatus;
use App\Models\Achievement;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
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

    /** @return array<int, array{game: SteamGame, status: AchievementProgressStatus, total: int, unlocked: int, percentage: int, target: ?Achievement}> */
    #[Computed]
    public function focusSlots(): array
    {
        $user = auth()->user();
        $games = $user->steamGames()
            ->withAchievementProgress($user)
            ->wherePivotNotNull('focused_at')
            ->orderByPivot('focused_at')
            ->limit(User::MAX_FOCUSED_GAMES)
            ->get();

        $targets = $user->achievements()
            ->whereKey($games->pluck('pivot.focused_achievement_id')->filter())
            ->wherePivot('achieved', false)
            ->get()
            ->keyBy('id');

        return $games->map(function (SteamGame $game) use ($targets): array {
            $total = $game->player_achievements_count;
            $unlocked = $game->unlocked_achievements_count;

            return [
                'game' => $game,
                'status' => $game->achievementProgressStatus(),
                'total' => $total,
                'unlocked' => $unlocked,
                'percentage' => $total > 0 ? (int) round($unlocked / $total * 100) : 0,
                'target' => $targets->get($game->pivot->focused_achievement_id),
            ];
        })->all();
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

    /** Persists a random locked achievement, never the current one again. */
    public function rollAchievement(int $gameId): void
    {
        DB::transaction(function () use ($gameId): void {
            $user = User::query()->lockForUpdate()->findOrFail(auth()->id());
            $game = $user->steamGames()->whereKey($gameId)->wherePivotNotNull('focused_at')->first();

            abort_unless($game, 404);

            $lockedAchievements = $user->achievements()
                ->where('achievements.steam_game_id', $game->id)
                ->wherePivot('achieved', false)
                ->get()
                ->except([$game->pivot->focused_achievement_id]);

            if ($lockedAchievements->isEmpty()) {
                return;
            }

            $user->steamGames()->updateExistingPivot($game->id, [
                'focused_achievement_id' => $lockedAchievements->random()->id,
            ]);
        });

        unset($this->focusSlots);
    }
};
?>

<div x-data x-on:game-selected.window="$refs.gamePicker.close()" class="flex flex-col gap-8">
    <x-live-refresh :waiting="$this->isWaitingForSteam" />

    <div class="flex flex-col gap-2">
        <p class="text-xs uppercase tracking-widest text-neutral-400">Your games in focus</p>
        <h1 class="font-heading text-4xl tracking-tight text-white sm:text-6xl">Dashboard</h1>
    </div>

    <section class="grid gap-5 lg:grid-cols-3" aria-label="Focused games">
        @for ($slot = 0; $slot < User::MAX_FOCUSED_GAMES; $slot++)
            @php($focus = $this->focusSlots[$slot] ?? null)

            @if ($focus === null)
                <div wire:key="focus-slot-{{ $slot }}" class="row-span-3 flex min-h-64 flex-col items-center justify-center gap-4 rounded-2xl border border-dashed border-neutral-700 bg-neutral-900/50 p-8 text-center">
                    <p class="text-sm text-neutral-400">No game in focus</p>
                    <button type="button" x-on:click="$refs.gamePicker.showModal()" wire:click="openGamePicker" aria-haspopup="dialog" class="min-h-10 rounded-lg border border-neutral-600 px-4 text-sm font-medium text-white hover:bg-neutral-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Select game</button>
                </div>
            @else
                <article wire:key="focus-slot-{{ $slot }}" class="relative row-span-3 grid min-w-0 grid-cols-1 grid-rows-subgrid gap-y-0 overflow-hidden rounded-2xl border border-neutral-800 bg-neutral-900">
                    <a href="{{ route('game.show', $focus['game']) }}" class="group block focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                        <x-fallback-image :cover="[$focus['game']->landscape_image, $focus['game']->coverUrl()]" :contain="[$focus['game']->image, asset('images/game-placeholder.svg')]" class="aspect-[3/2] w-full bg-neutral-800 grayscale transition group-hover:grayscale-0 motion-reduce:transition-none" />
                        <h2 class="px-5 pt-5 font-heading text-2xl leading-tight text-white group-hover:underline">{{ $focus['game']->name }}</h2>
                    </a>
                    <button type="button" x-on:click="$refs.gamePicker.showModal()" wire:click="openGamePicker({{ $focus['game']->id }})" aria-haspopup="dialog" aria-label="Swap {{ $focus['game']->name }}" class="absolute top-3 right-3 min-h-10 rounded-lg border border-neutral-600 bg-neutral-950/80 px-4 text-sm font-medium text-white hover:bg-neutral-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Swap</button>

                    <div class="row-span-2 grid grid-cols-1 grid-rows-subgrid gap-y-6 p-5">
                        <div class="flex flex-col gap-2">
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="text-neutral-400">Total unlock progress</span>
                                @if ($focus['status'] === AchievementProgressStatus::Available)
                                    <span class="font-medium text-white">{{ $focus['unlocked'] }}/{{ $focus['total'] }} · {{ $focus['percentage'] }}%</span>
                                @else
                                    <span class="text-neutral-300">{{ match ($focus['status']) {
                                        AchievementProgressStatus::Pending => 'Loading…',
                                        AchievementProgressStatus::Unavailable => 'Progress unavailable',
                                        AchievementProgressStatus::Empty => 'No achievements available',
                                    } }}</span>
                                @endif
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-neutral-700" role="progressbar" aria-label="{{ $focus['game']->name }} achievement progress" aria-valuemin="0" aria-valuemax="100" @if ($focus['status'] !== AchievementProgressStatus::Pending) aria-valuenow="{{ $focus['percentage'] }}" @endif>
                                @if ($focus['status'] === AchievementProgressStatus::Pending)
                                    <div wire:key="progress-loading" class="h-full animate-pulse rounded-full bg-neutral-500 motion-reduce:animate-none"></div>
                                @else
                                    <div wire:key="progress-value" class="h-full rounded-full bg-white" style="width: {{ $focus['percentage'] }}%"></div>
                                @endif
                            </div>
                        </div>

                        <div class="border-t border-neutral-800 pt-5">
                            <div class="flex min-h-6 items-center justify-between gap-3">
                                <h3 class="text-xs uppercase tracking-widest text-neutral-400">Achievement to reach</h3>
                                @if ($focus['status'] !== AchievementProgressStatus::Pending && $focus['target'] !== null && $focus['total'] - $focus['unlocked'] > 1)
                                    <button type="button" wire:click="rollAchievement({{ $focus['game']->id }})" wire:loading.attr="disabled" wire:target="rollAchievement({{ $focus['game']->id }})" aria-label="Reroll achievement in {{ $focus['game']->name }}" class="-my-2 min-h-10 shrink-0 text-sm text-neutral-400 underline underline-offset-4 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:cursor-not-allowed disabled:text-neutral-500">Reroll</button>
                                @endif
                            </div>
                            @if ($focus['status'] === AchievementProgressStatus::Pending)
                                <div role="status" class="mt-3 flex min-h-10 items-center gap-3 text-sm text-neutral-300">
                                    <x-spinner class="size-4" />
                                    <span>Loading achievements from Steam…</span>
                                </div>
                            @elseif ($focus['target'] !== null)
                                <div class="mt-3 flex items-start gap-3">
                                    <x-fallback-image :cover="[$focus['target']->icon_gray, asset('images/achievement-placeholder.svg')]" class="size-12 shrink-0 rounded bg-neutral-800" />
                                    <div class="min-w-0">
                                        <p class="font-medium text-neutral-200">{{ $focus['target']->display_name }}</p>
                                        @if ($focus['target']->description)
                                            <p class="mt-1 text-sm leading-relaxed text-neutral-400">{{ $focus['target']->description }}</p>
                                        @endif
                                    </div>
                                </div>
                            @elseif ($focus['unlocked'] < $focus['total'])
                                <button type="button" wire:click="rollAchievement({{ $focus['game']->id }})" wire:loading.attr="disabled" wire:target="rollAchievement({{ $focus['game']->id }})" aria-label="Roll for achievement in {{ $focus['game']->name }}" class="mt-3 min-h-10 w-full rounded-lg border border-neutral-600 px-4 text-sm font-medium text-white hover:bg-neutral-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:cursor-not-allowed disabled:border-neutral-800 disabled:text-neutral-500">Roll for achievement</button>
                            @else
                                <p class="mt-3 text-sm text-neutral-400">{{ match ($focus['status']) {
                                    AchievementProgressStatus::Unavailable => 'Steam did not share your progress. Check that your game details are public, then reload your library.',
                                    AchievementProgressStatus::Empty => 'No achievements available yet.',
                                    AchievementProgressStatus::Available => 'All achievements unlocked.',
                                } }}</p>
                            @endif
                        </div>
                    </div>
                </article>
            @endif
        @endfor
    </section>

    {{-- The browser owns the dialog's open attribute, so Livewire must not morph it away. --}}
    <dialog x-ref="gamePicker" wire:ignore.self x-on:close="$wire.closeGamePicker()" x-on:click.self="$el.close()" aria-labelledby="game-picker-title" class="m-auto scheme-dark h-[min(40rem,85dvh)] w-[calc(100%-2.5rem)] max-w-lg flex-col overflow-hidden rounded-2xl border border-neutral-800 bg-neutral-900 text-neutral-100 shadow-xl backdrop:bg-black/70 open:flex">
        <div class="flex flex-col gap-4 border-b border-neutral-800 p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 id="game-picker-title" class="min-w-0 truncate font-heading text-2xl text-white">{{ $this->swappedGame ? 'Swap '.$this->swappedGame->name : 'Select a game' }}</h2>
                <button type="button" x-on:click="$refs.gamePicker.close()" class="-my-2 min-h-10 shrink-0 text-sm text-neutral-400 underline underline-offset-4 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Close</button>
            </div>
            <input type="search" autofocus autocomplete="off" wire:model.live.debounce.350ms="search" aria-label="Search games by title" placeholder="Search games by title" class="min-h-12 w-full rounded-lg border border-neutral-700 bg-neutral-950 px-4 text-white placeholder:text-neutral-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
            @error('focus')
                <p role="alert" class="text-sm text-white">{{ $message }}</p>
            @enderror
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-2" wire:loading.class="opacity-60" wire:target="search,selectGame">
            @if (! $isPickingGame)
                <p class="p-3 text-sm text-neutral-400">Loading games…</p>
            @elseif ($this->selectableGames->isEmpty() && trim($search) !== '')
                <p class="p-3 text-sm text-neutral-400">No matching games. Try a different search.</p>
            @elseif ($this->selectableGames->isEmpty() && $this->fetchStatus->isInProgress())
                <div role="status" class="flex items-center gap-3 p-3 text-sm text-neutral-300">
                    <x-spinner class="size-4" />
                    <span>Importing your Steam library…</span>
                </div>
            @elseif ($this->selectableGames->isEmpty())
                <p class="p-3 text-sm text-neutral-400">{{ $this->fetchStatus === UserFetchStatus::Failed ? 'The Steam library import failed. Reload it from your library.' : 'No games available to select.' }}</p>
            @else
                <ul>
                    @foreach ($this->selectableGames->take($pickerLimit) as $game)
                        <li wire:key="selectable-game-{{ $game->id }}">
                            <button type="button" wire:click="selectGame({{ $game->id }})" wire:loading.attr="disabled" wire:target="selectGame" class="flex w-full items-center gap-4 rounded-lg p-3 text-left font-medium text-white hover:bg-neutral-800 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-white disabled:cursor-not-allowed">
                                <x-fallback-image :cover="[$game->coverUrl()]" :contain="[$game->image, asset('images/game-placeholder.svg')]" loading="lazy" class="aspect-[3/4] w-10 shrink-0 rounded bg-neutral-800" />
                                <span class="min-w-0 break-words">{{ $game->name }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
                @if ($this->selectableGames->count() > $pickerLimit)
                    <p wire:key="load-more-{{ $pickerLimit }}" wire:intersect="loadMoreGames" class="p-3 text-sm text-neutral-400">Loading more games…</p>
                @endif
            @endif
        </div>
    </dialog>
</div>
