<?php

use App\Enums\AchievementProgressStatus;
use App\Enums\UserFetchStatus;
use App\Jobs\FetchUserSteamGameAchievements;
use App\Models\Achievement;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

new #[Layout('components.signed-in-layout', ['title' => 'Dashboard'])] class extends Component
{
    private const int PICKER_PAGE_SIZE = 30;

    /** Enough icons to fill one row of the widest lane. */
    private const int UNLOCK_SHELF_SIZE = 24;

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

    /**
     * The status covers both players of a connected game, while each progress belongs to one player.
     *
     * @return array<int, array{game: SteamGame, status: AchievementProgressStatus, progress: array{status: AchievementProgressStatus, total: int, unlocked: int, percentage: int}, partner: ?User, partnerProgress: ?array{status: AchievementProgressStatus, total: int, unlocked: int, percentage: int}, hasOpenRequest: bool, isWaitingForPartner: bool, stillNeededBy: ?string, remaining: int, target: ?Achievement, isTargetAchieved: bool, isCompleted: bool, latestUnlocks: Collection<int, Achievement>, finalUnlock: ?Achievement, finishedOn: ?string}>
     */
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

        $connections = GameConnection::query()
            ->with(['requester', 'recipient', 'focusedAchievement'])
            ->involving($user)
            ->whereIn('steam_game_id', $games->modelKeys())
            ->get();
        $requestedGameIds = $connections->whereNull('accepted_at')->pluck('steam_game_id');
        $connections = $connections->whereNotNull('accepted_at')->keyBy('steam_game_id');

        $targets = $user->achievements()
            ->whereKey($games->pluck('pivot.focused_achievement_id')->filter())
            ->get()
            ->keyBy('id');

        return $games->map(function (SteamGame $game) use ($user, $connections, $requestedGameIds, $targets): array {
            $progress = $this->progress($game);
            $connection = $connections->get($game->id);

            if ($connection !== null) {
                $goal = $this->sharedGoal($user, $game, $connection);
            } else {
                $target = $targets->get($game->pivot->focused_achievement_id);
                $goal = [
                    'status' => $progress['status'],
                    'partner' => null,
                    'partnerProgress' => null,
                    'isWaitingForPartner' => false,
                    'stillNeededBy' => null,
                    'remaining' => $progress['total'] - $progress['unlocked'],
                    'target' => $target,
                    'isTargetAchieved' => (bool) $target?->pivot->achieved,
                ];
            }

            $isCompleted = ! $goal['isWaitingForPartner'] && $goal['status'] === AchievementProgressStatus::Available && $goal['remaining'] === 0;
            $latestUnlocks = $isCompleted ? $this->latestUnlocks($user, $game) : new Collection;
            $latestUnlock = $latestUnlocks->first();
            $isUnlockDated = $latestUnlock?->pivot->unlock_time > 0;

            return [
                'game' => $game,
                'progress' => $progress,
                ...$goal,
                'hasOpenRequest' => $requestedGameIds->contains($game->id),
                'isCompleted' => $isCompleted,
                'latestUnlocks' => $latestUnlocks,
                'finalUnlock' => match (true) {
                    $isUnlockDated => $latestUnlock,
                    $isCompleted && $goal['isTargetAchieved'] => $goal['target'],
                    default => null,
                },
                'finishedOn' => $isUnlockDated ? Date::createFromTimestamp($latestUnlock->pivot->unlock_time)->format('j F Y') : null,
            ];
        })->all();
    }

    /** @return array{status: AchievementProgressStatus, total: int, unlocked: int, percentage: int} */
    private function progress(SteamGame $game): array
    {
        $total = $game->player_achievements_count;
        $unlocked = $game->unlocked_achievements_count;

        return [
            'status' => $game->achievementProgressStatus(),
            'total' => $total,
            'unlocked' => $unlocked,
            'percentage' => $total > 0 ? (int) round($unlocked / $total * 100) : 0,
        ];
    }

    /**
     * What both connected players work towards, which counts as reached only when both have it.
     *
     * @return array{status: AchievementProgressStatus, partner: User, partnerProgress: array{status: AchievementProgressStatus, total: int, unlocked: int, percentage: int}, isWaitingForPartner: bool, stillNeededBy: ?string, remaining: int, target: ?Achievement, isTargetAchieved: bool}
     */
    private function sharedGoal(User $user, SteamGame $game, GameConnection $connection): array
    {
        $partner = $connection->partnerOf($user);
        $partnerGame = $partner->steamGames()->withAchievementProgress($partner)->findOrFail($game->id);
        $partnerProgress = $this->progress($partnerGame);
        $isWaitingForPartner = $partnerGame->pivot->focused_at === null;
        $statuses = [$game->achievementProgressStatus(), $partnerProgress['status']];

        $target = $connection->focusedAchievement;
        $achievedBy = $target?->users()
            ->whereKey($connection->playerIds())
            ->wherePivot('achieved', true)
            ->pluck('users.id') ?? collect();

        return [
            'status' => match (true) {
                $isWaitingForPartner => $statuses[0],
                in_array(AchievementProgressStatus::Pending, $statuses, true) => AchievementProgressStatus::Pending,
                in_array(AchievementProgressStatus::Unavailable, $statuses, true) => AchievementProgressStatus::Unavailable,
                in_array(AchievementProgressStatus::Empty, $statuses, true) => AchievementProgressStatus::Empty,
                default => AchievementProgressStatus::Available,
            },
            'partner' => $partner,
            'partnerProgress' => $partnerProgress,
            'isWaitingForPartner' => $isWaitingForPartner,
            'stillNeededBy' => match (true) {
                $achievedBy->isEmpty() => 'You both still need this',
                $achievedBy->contains($user->id) => 'Only '.$partner->name.' still needs this',
                default => 'Only you still need this',
            },
            'remaining' => $connection->remainingAchievements()->count(),
            'target' => $target,
            'isTargetAchieved' => $achievedBy->count() === 2,
        ];
    }

    /**
     * Steam reports no time for some old unlocks, which sort last.
     *
     * @return Collection<int, Achievement>
     */
    private function latestUnlocks(User $user, SteamGame $game): Collection
    {
        return $user->achievements()
            ->where('achievements.steam_game_id', $game->id)
            ->wherePivot('achieved', true)
            ->orderByPivot('unlock_time', 'desc')
            ->orderByDesc('achievements.id')
            ->limit(self::UNLOCK_SHELF_SIZE)
            ->get();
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

        if (! auth()->user()->acceptGameConnection($connectionId)) {
            $this->addError('requests', 'This request is no longer open.');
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
            $this->refetch(auth()->user(), $focus['game']->id);

            if ($focus['partner'] !== null) {
                $this->refetch($focus['partner'], $focus['game']->id);
            }
        }

        unset($this->focusSlots, $this->isWaitingForSteam, $this->hasOutdatedProgress);
    }

    private function refetch(User $player, int $gameId): void
    {
        $isRefetchable = $player->steamGames()
            ->whereKey($gameId)
            ->wherePivotNotNull('focused_at')
            ->wherePivotNotNull('achievements_fetched_at')
            ->exists();

        if (! $isRefetchable) {
            return;
        }

        $player->steamGames()->updateExistingPivot($gameId, [
            'achievements_fetched_at' => null,
            'achievements_fetch_failed' => false,
        ]);

        FetchUserSteamGameAchievements::dispatch($player->id, $gameId);
    }

    /**
     * Persists a random locked achievement, never the current one again.
     * A connected game rolls for both players, unless the partner has already replaced the achievement seen here.
     */
    public function rollAchievement(int $gameId, ?int $seenAchievementId = null): void
    {
        $connection = GameConnection::query()
            ->involving(auth()->user())
            ->accepted()
            ->firstWhere('steam_game_id', $gameId);

        if ($connection !== null) {
            $connection->roll($seenAchievementId);
            unset($this->focusSlots);

            return;
        }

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

<div x-data x-on:game-selected.window="$refs.gamePicker.close()" class="flex flex-col gap-6">
    <x-live-refresh :waiting="$this->isWaitingForSteam" />

    {{-- Stays ahead of the content that comes and goes, because the browser closes an open dialog when an update moves it. --}}
    <livewire:game-connection-dialog />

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
                            <button type="button" wire:click="acceptRequest({{ $request->id }})" wire:loading.attr="disabled" wire:target="declineRequest({{ $request->id }}), acceptRequest({{ $request->id }})" aria-label="Accept {{ $request->requester->name }} for {{ $request->steamGame->name }}" class="btn btn-primary">Accept</button>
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

            @if ($focus === null)
                <div wire:key="focus-slot-{{ $slot }}" class="flex min-h-40 flex-col items-start justify-center gap-4 rounded-card border border-rule p-5 sm:flex-row sm:items-center sm:justify-between lg:px-8">
                    <p class="text-lg text-muted">No game in focus</p>
                    <button type="button" x-on:click="$refs.gamePicker.showModal()" wire:click="openGamePicker" aria-haspopup="dialog" class="btn">Select game</button>
                </div>
            @else
                <article wire:key="focus-slot-{{ $slot }}" class="relative isolate flex min-w-0 flex-col overflow-hidden rounded-card bg-paper-2 lg:min-h-58">
                    {{-- The title below is the same link, so assistive technology and the keyboard skip this one. --}}
                    <a href="{{ route('game.show', $focus['game']) }}" tabindex="-1" aria-hidden="true" class="peer block">
                        <x-fallback-image :cover="[$focus['game']->landscape_image, $focus['game']->coverUrl()]" :contain="[$focus['game']->image, asset('images/game-placeholder.svg')]" class="game-art art-fade aspect-video w-full lg:absolute lg:inset-y-0 lg:right-0 lg:-z-10 lg:aspect-auto lg:h-full lg:w-[54%] object-[50%_20%]" />
                    </a>
                    <div class="mx-5 mt-2 flex items-start justify-between gap-3 peer-hover:[&_a]:underline lg:mt-3 lg:mr-0 lg:ml-8 lg:w-[calc(49%-2rem)]">
                        <h2 class="py-2 font-body text-lg font-semibold tracking-normal text-ink-2"><a href="{{ route('game.show', $focus['game']) }}" class="hover:underline">{{ $focus['game']->name }}</a></h2>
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
                    </div>

                    <div class="flex flex-1 flex-col justify-between gap-5 px-5 pt-2 pb-5 lg:gap-4 lg:pt-1 lg:w-[49%] lg:pr-0 lg:pb-5 lg:pl-8">
                        <div>
                            @if (! $focus['isCompleted'] && ($focus['target'] === null || $focus['isWaitingForPartner'] || $focus['status'] !== AchievementProgressStatus::Available))
                                <h3 class="sr-only">Achievement to reach</h3>
                            @endif
                            @if ($focus['isWaitingForPartner'])
                                <p class="flex min-h-18 max-w-prose items-center text-ink-2">Waiting for {{ $focus['partner']->name }} to put this game in focus. Then you can roll an achievement together.</p>
                            @elseif ($focus['status'] === AchievementProgressStatus::Pending)
                                <div role="status" class="flex min-h-18 items-center gap-3 text-ink-2">
                                    <x-spinner class="size-5" />
                                    <span>Loading achievements from Steam…</span>
                                </div>
                            @elseif ($focus['isCompleted'])
                                <div class="flex flex-col gap-4">
                                    <div class="flex flex-col gap-1.5">
                                        <h3 class="flex items-center gap-3 text-2xl leading-tight xl:text-3xl">
                                            <x-trophy class="-ml-1 size-8 text-success" />
                                            All achievements unlocked
                                        </h3>
                                        @if ($focus['partner'] !== null)
                                            <p class="max-w-prose text-ink-2">You and <span class="font-semibold text-ink">{{ $focus['partner']->name }}</span> finished this game together</p>
                                        @elseif ($focus['finalUnlock'] !== null)
                                            <p class="max-w-prose text-ink-2">Finished with <span class="font-semibold text-ink">{{ $focus['finalUnlock']->display_name }}</span>{{ $focus['finishedOn'] ? ' on '.$focus['finishedOn'] : '' }}</p>
                                        @endif
                                    </div>
                                    {{-- One row of whole icons: those that do not fit wrap out of sight. --}}
                                    <div class="flex h-10 flex-wrap gap-2 overflow-hidden" aria-hidden="true">
                                        @foreach ($focus['latestUnlocks'] as $achievement)
                                            <div wire:key="unlock-{{ $achievement->id }}" title="{{ $achievement->display_name }}" class="size-10 shrink-0">
                                                <x-fallback-image :cover="[$achievement->icon, asset('images/achievement-placeholder.svg')]" class="size-full rounded-image bg-paper-3" />
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @elseif ($focus['partner'] !== null && $focus['status'] === AchievementProgressStatus::Unavailable)
                                <p class="flex min-h-18 max-w-prose items-center text-ink-2">{{ $focus['progress']['status'] === AchievementProgressStatus::Unavailable
                                    ? 'Steam did not share your progress, so you cannot roll together. Check that your game details are public, then refetch your achievements.'
                                    : 'Steam did not share the progress of '.$focus['partner']->name.', so you cannot roll together. Their game details have to be public.' }}</p>
                            @elseif ($focus['target'] !== null)
                                <div class="flex items-start gap-4 lg:gap-5">
                                    <x-fallback-image :cover="[$focus['isTargetAchieved'] ? $focus['target']->icon : $focus['target']->icon_gray, asset('images/achievement-placeholder.svg')]" class="size-16 shrink-0 rounded-image bg-paper-3 lg:size-18" />
                                    <div class="flex min-w-0 flex-col gap-1.5">
                                        @if ($focus['isTargetAchieved'])
                                            <h3 class="order-last flex items-center gap-2 font-body text-md font-semibold tracking-normal text-success">
                                                <x-trophy class="size-6" />
                                                Achievement unlocked
                                            </h3>
                                        @elseif ($focus['stillNeededBy'] !== null)
                                            <h3 class="order-last flex items-center gap-2 font-body text-sm tracking-normal text-muted">
                                                <x-players class="size-5" />
                                                {{ $focus['stillNeededBy'] }}
                                            </h3>
                                        @else
                                            <h3 class="order-last font-body text-sm tracking-normal text-muted">Achievement to reach</h3>
                                        @endif
                                        <p class="font-display text-2xl leading-tight tracking-display text-balance break-words lg:text-3xl">{{ $focus['target']->display_name }}</p>
                                        @if ($focus['target']->description)
                                            <p class="max-w-prose text-ink-2">{{ $focus['target']->description }}</p>
                                        @endif
                                    </div>
                                </div>
                            @elseif ($focus['status'] === AchievementProgressStatus::Available)
                                <div class="flex min-h-18 items-center">
                                    <button type="button" wire:click="rollAchievement({{ $focus['game']->id }}, {{ $focus['target']?->id ?? 'null' }})" wire:loading.attr="disabled" wire:target="rollAchievement({{ $focus['game']->id }}, {{ $focus['target']?->id ?? 'null' }})" aria-label="Roll for achievement in {{ $focus['game']->name }}" class="btn btn-primary">Roll for achievement</button>
                                </div>
                            @else
                                <p class="flex min-h-18 max-w-prose items-center text-ink-2">{{ match ($focus['status']) {
                                    AchievementProgressStatus::Unavailable => 'Steam did not share your progress. Check that your game details are public, then reload your library.',
                                    AchievementProgressStatus::Empty => 'No achievements available yet.',
                                } }}</p>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-end gap-x-8 gap-y-4">
                            @if ($focus['partner'] === null)
                                <x-unlock-progress label="Total unlock progress" :description="$focus['game']->name.' achievement progress'" :status="$focus['progress']['status']" :unlocked="$focus['progress']['unlocked']" :total="$focus['progress']['total']" :percentage="$focus['progress']['percentage']" :is-completed="$focus['isCompleted']" class="grow basis-60 sm:max-w-80" />
                            @else
                                <div class="grid w-full gap-x-6 gap-y-3 sm:grid-cols-2">
                                    <x-unlock-progress label="Your progress" :description="'Your '.$focus['game']->name.' achievement progress'" :status="$focus['progress']['status']" :unlocked="$focus['progress']['unlocked']" :total="$focus['progress']['total']" :percentage="$focus['progress']['percentage']" :is-completed="$focus['isCompleted']" />
                                    @if ($focus['isWaitingForPartner'])
                                        <div class="flex min-w-0 justify-between gap-x-3 text-sm">
                                            <span class="min-w-0 truncate text-muted">{{ $focus['partner']->name }}</span>
                                            <span class="shrink-0 text-ink-2">Not in focus</span>
                                        </div>
                                    @else
                                        <x-unlock-progress :label="$focus['partner']->name" :description="$focus['partner']->name.' '.$focus['game']->name.' achievement progress'" :status="$focus['partnerProgress']['status']" :unlocked="$focus['partnerProgress']['unlocked']" :total="$focus['partnerProgress']['total']" :percentage="$focus['partnerProgress']['percentage']" :is-completed="$focus['isCompleted']" />
                                    @endif
                                </div>
                            @endif

                            <div class="flex min-w-0 flex-wrap items-center gap-2">
                                @if (! $focus['isWaitingForPartner'] && $focus['status'] === AchievementProgressStatus::Available && $focus['target'] !== null && $focus['remaining'] > ($focus['isTargetAchieved'] ? 0 : 1))
                                    <button type="button" wire:click="rollAchievement({{ $focus['game']->id }}, {{ $focus['target']?->id ?? 'null' }})" wire:loading.attr="disabled" wire:target="rollAchievement({{ $focus['game']->id }}, {{ $focus['target']?->id ?? 'null' }})" aria-label="{{ $focus['isTargetAchieved'] ? 'Roll next achievement' : 'Reroll achievement' }} in {{ $focus['game']->name }}" @class(['btn', 'btn-primary' => $focus['isTargetAchieved']])>{{ $focus['isTargetAchieved'] ? 'Roll next achievement' : 'Reroll' }}</button>
                                @endif
                                @if ($focus['isCompleted'])
                                    <button type="button" x-on:click="$refs.gamePicker.showModal()" wire:click="openGamePicker({{ $focus['game']->id }})" aria-haspopup="dialog" aria-label="Swap {{ $focus['game']->name }}" class="btn btn-primary">Swap</button>
                                @endif
                            </div>
                        </div>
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
                                <x-fallback-image :cover="[$game->coverUrl()]" :contain="[$game->image, asset('images/game-placeholder.svg')]" loading="lazy" class="aspect-[2/3] w-12 shrink-0 rounded-image bg-paper-3" />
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
