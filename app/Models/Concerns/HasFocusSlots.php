<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Enums\AchievementProgressStatus;
use App\Models\Achievement;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * What a player works towards in each focused game, alone or with a connected partner.
 *
 * @phpstan-type Progress array{status: AchievementProgressStatus, total: int, unlocked: int, percentage: int}
 * @phpstan-type FocusSlot array{game: SteamGame, status: AchievementProgressStatus, progress: Progress, partner: ?User, partnerProgress: ?Progress, hasOpenRequest: bool, isWaitingForPartner: bool, stillNeededBy: ?string, remaining: int, target: ?Achievement, isTargetAchieved: bool, isCompleted: bool, latestUnlocks: Collection<int, Achievement>, finalUnlock: ?Achievement, finishedOn: ?string}
 */
trait HasFocusSlots
{
    /** Enough icons to fill one row of the widest lane. */
    private const int UNLOCK_SHELF_SIZE = 24;

    /**
     * The games in focus in the order of their slots, or only the given one.
     * The status covers both players of a connected game, while each progress belongs to one player.
     *
     * @return array<int, FocusSlot>
     */
    public function focusSlots(?int $gameId = null): array
    {
        $games = $this->steamGames()
            ->when($gameId, fn (Builder $games, int $id): Builder => $games->whereKey($id))
            ->withAchievementProgress($this)
            ->wherePivotNotNull('focused_at')
            ->orderByPivot('focused_at')
            ->limit(User::MAX_FOCUSED_GAMES)
            ->get();

        $connections = GameConnection::query()
            ->with(['requester', 'recipient', 'focusedAchievement'])
            ->involving($this)
            ->whereIn('steam_game_id', $games->modelKeys())
            ->get();
        $requestedGameIds = $connections->whereNull('accepted_at')->pluck('steam_game_id');
        $connections = $connections->whereNotNull('accepted_at')->keyBy('steam_game_id');

        $targets = $this->achievements()
            ->whereKey($games->pluck('pivot.focused_achievement_id')->filter())
            ->get()
            ->keyBy('id');

        return $games->map(function (SteamGame $game) use ($connections, $requestedGameIds, $targets): array {
            $progress = $this->progress($game);
            $connection = $connections->get($game->id);

            if ($connection !== null) {
                $goal = $this->sharedGoal($game, $connection);
            } else {
                $target = $targets->get($game->pivot->focused_achievement_id);
                $goal = [
                    'status'              => $progress['status'],
                    'partner'             => null,
                    'partnerProgress'     => null,
                    'isWaitingForPartner' => false,
                    'stillNeededBy'       => null,
                    'remaining'           => $progress['total'] - $progress['unlocked'],
                    'target'              => $target,
                    'isTargetAchieved'    => (bool) $target?->pivot->achieved,
                ];
            }

            $isCompleted = ! $goal['isWaitingForPartner'] && $goal['status'] === AchievementProgressStatus::Available && $goal['remaining'] === 0;
            $latestUnlocks = $isCompleted ? $this->latestUnlocks($game) : new Collection;
            $latestUnlock = $latestUnlocks->first();
            $unlockTime = $latestUnlock?->pivot->unlock_time;
            $isUnlockDated = $unlockTime > 0;

            return [
                'game'     => $game,
                'progress' => $progress,
                ...$goal,
                'hasOpenRequest' => $requestedGameIds->contains($game->id),
                'isCompleted'    => $isCompleted,
                'latestUnlocks'  => $latestUnlocks,
                'finalUnlock'    => match (true) {
                    $isUnlockDated                            => $latestUnlock,
                    $isCompleted && $goal['isTargetAchieved'] => $goal['target'],
                    default                                   => null,
                },
                'finishedOn' => $isUnlockDated ? Date::createFromTimestamp($unlockTime)->format('j F Y') : null,
            ];
        })->all();
    }

    /** @return Progress */
    private function progress(SteamGame $game): array
    {
        $total = $game->player_achievements_count;
        $unlocked = $game->unlocked_achievements_count;

        return [
            'status'     => $game->achievementProgressStatus(),
            'total'      => $total,
            'unlocked'   => $unlocked,
            'percentage' => $total > 0 ? (int) round($unlocked / $total * 100) : 0,
        ];
    }

    /**
     * What both connected players work towards, which counts as reached only when both have it.
     *
     * @return array{status: AchievementProgressStatus, partner: User, partnerProgress: Progress, isWaitingForPartner: bool, stillNeededBy: ?string, remaining: int, target: ?Achievement, isTargetAchieved: bool}
     */
    private function sharedGoal(SteamGame $game, GameConnection $connection): array
    {
        $partner = $connection->partnerOf($this);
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
                $isWaitingForPartner                                              => $statuses[0],
                in_array(AchievementProgressStatus::Pending, $statuses, true)     => AchievementProgressStatus::Pending,
                in_array(AchievementProgressStatus::Unavailable, $statuses, true) => AchievementProgressStatus::Unavailable,
                in_array(AchievementProgressStatus::Empty, $statuses, true)       => AchievementProgressStatus::Empty,
                default                                                           => AchievementProgressStatus::Available,
            },
            'partner'             => $partner,
            'partnerProgress'     => $partnerProgress,
            'isWaitingForPartner' => $isWaitingForPartner,
            'stillNeededBy'       => match (true) {
                $achievedBy->isEmpty()           => 'You both still need this',
                $achievedBy->contains($this->id) => 'Only '.$partner->name.' still needs this',
                default                          => 'Only you still need this',
            },
            'remaining'        => $connection->remainingAchievements()->count(),
            'target'           => $target,
            'isTargetAchieved' => $achievedBy->count() === 2,
        ];
    }

    /**
     * Steam reports no time for some old unlocks, which sort last.
     *
     * @return Collection<int, Achievement>
     */
    private function latestUnlocks(SteamGame $game): Collection
    {
        return $this->achievements()
            ->where('achievements.steam_game_id', $game->id)
            ->wherePivot('achieved', true)
            ->orderByPivot('unlock_time', 'desc')
            ->orderByDesc('achievements.id')
            ->limit(self::UNLOCK_SHELF_SIZE)
            ->get();
    }

    /**
     * Persists a random locked achievement, never the current one again.
     * A connected game rolls for both players, unless the partner has already replaced the achievement seen here.
     * Games with their own page have their own roll.
     */
    public function rollAchievement(int $gameId, ?int $seenAchievementId = null): void
    {
        abort_if(SteamGame::query()->find($gameId)?->dedicatedGame() !== null, 404);

        $connection = GameConnection::query()
            ->involving($this)
            ->accepted()
            ->firstWhere('steam_game_id', $gameId);

        if ($connection !== null) {
            $connection->roll($seenAchievementId);

            return;
        }

        DB::transaction(function () use ($gameId): void {
            $user = self::query()->lockForUpdate()->findOrFail($this->id);
            $game = $user->steamGames()->whereKey($gameId)->wherePivotNotNull('focused_at')->first();

            abort_if($game === null, 404);

            $achievement = $user->achievements()
                ->where('achievements.steam_game_id', $game->id)
                ->wherePivot('achieved', false)
                ->when($game->pivot->focused_achievement_id, fn (Builder $achievements, int $id): Builder => $achievements->whereKeyNot($id))
                ->inRandomOrder()
                ->first();

            if ($achievement === null) {
                return;
            }

            $user->steamGames()->updateExistingPivot($game->id, [
                'focused_achievement_id' => $achievement->id,
            ]);
        });
    }
}
