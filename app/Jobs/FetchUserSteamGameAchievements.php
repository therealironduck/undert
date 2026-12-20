<?php

namespace App\Jobs;

use App\Models\Achievement;
use App\Models\User;
use App\Steam\Steam;
use App\Steam\SteamAchievementDto;
use App\Steam\SteamPlayerAchievementDto;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\DB;

#[Timeout(45)]
#[MaxExceptions(3)]
#[UniqueFor(3600)]
class FetchUserSteamGameAchievements implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public int $userId, public int $gameId) {}

    public function uniqueId(): string
    {
        return $this->userId.':'.$this->gameId;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [new RateLimited('steam-achievements')];
    }

    public function handle(): void
    {
        $user = User::query()->find($this->userId);

        if (! $user) {
            return;
        }

        $game = $user->steamGames()
            ->whereKey($this->gameId)
            ->wherePivotNotNull('focused_at')
            ->first();

        if (! $game) {
            return;
        }

        $achievements = Steam::getGameAchievements($game);
        $playerAchievements = Steam::getPlayerAchievements($user, $game);

        DB::transaction(function () use ($user, $game, $achievements, $playerAchievements): void {
            $focusedGame = DB::table('steam_game_user')
                ->where('user_id', $user->id)
                ->where('steam_game_id', $game->id)
                ->whereNotNull('focused_at')
                ->lockForUpdate()
                ->first(['steam_game_id']);

            if ($focusedGame === null) {
                return;
            }

            if ($achievements !== null) {
                $this->syncAchievements($game->id, $achievements);
            }

            if ($playerAchievements !== null) {
                $this->syncPlayerAchievements($user->id, $game->id, $playerAchievements);
            }

            $unlocked = $playerAchievements === null
                ? null
                : count(array_filter($playerAchievements, fn (SteamPlayerAchievementDto $achievement): bool => $achievement->achieved));

            DB::table('steam_game_user')
                ->where('user_id', $user->id)
                ->where('steam_game_id', $game->id)
                ->update([
                    'achievement_total'       => $playerAchievements === null ? null : count($playerAchievements),
                    'achievement_unlocked'    => $unlocked,
                    'achievements_fetched_at' => now(),
                ]);
        });
    }

    /** @param array<SteamAchievementDto> $achievements */
    private function syncAchievements(int $gameId, array $achievements): void
    {
        $rows = [];
        $names = [];

        foreach ($achievements as $achievement) {
            $names[] = $achievement->name;
            $rows[] = [
                'steam_game_id' => $gameId,
                'name'          => $achievement->name,
                'display_name'  => $achievement->displayName,
                'hidden'        => $achievement->hidden,
                'description'   => $achievement->description,
                'icon'          => $achievement->icon,
                'icon_gray'     => $achievement->iconGray,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            Achievement::query()->upsert(
                $chunk,
                ['steam_game_id', 'name'],
                ['display_name', 'hidden', 'description', 'icon', 'icon_gray'],
            );
        }

        $staleAchievements = Achievement::query()->where('steam_game_id', $gameId);

        if ($names !== []) {
            $staleAchievements->whereNotIn('name', $names);
        }

        $staleAchievements->delete();
    }

    /** @param array<SteamPlayerAchievementDto> $playerAchievements */
    private function syncPlayerAchievements(int $userId, int $gameId, array $playerAchievements): void
    {
        $achievementIdsByName = Achievement::query()
            ->where('steam_game_id', $gameId)
            ->pluck('id', 'name');

        $rows = [];
        $seenIds = [];

        foreach ($playerAchievements as $playerAchievement) {
            $achievementId = $achievementIdsByName->get($playerAchievement->name);

            if (! is_int($achievementId)) {
                continue;
            }

            $seenIds[] = $achievementId;
            $rows[] = [
                'achievement_id' => $achievementId,
                'user_id'        => $userId,
                'achieved'       => $playerAchievement->achieved,
                'unlock_time'    => $playerAchievement->unlockTime,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('achievement_user')->upsert($chunk, ['achievement_id', 'user_id'], ['achieved', 'unlock_time']);
        }

        if ($achievementIdsByName->isEmpty()) {
            return;
        }

        $stalePlayerAchievements = DB::table('achievement_user')
            ->where('user_id', $userId)
            ->whereIn('achievement_id', $achievementIdsByName->values());

        if ($seenIds !== []) {
            $stalePlayerAchievements->whereNotIn('achievement_id', $seenIds);
        }

        $stalePlayerAchievements->delete();
    }

    public function failed(): void
    {
        DB::table('steam_game_user')
            ->where('user_id', $this->userId)
            ->where('steam_game_id', $this->gameId)
            ->whereNotNull('focused_at')
            ->whereNull('achievements_fetched_at')
            ->update(['achievements_fetched_at' => now()]);
    }
}
