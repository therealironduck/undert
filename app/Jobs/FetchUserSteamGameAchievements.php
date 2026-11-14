<?php

namespace App\Jobs;

use App\Models\User;
use App\Steam\Steam;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\DB;

#[Timeout(25)]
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

        $progress = Steam::getGameAchievementProgress($user, $game);

        DB::table('steam_game_user')
            ->where('user_id', $user->id)
            ->where('steam_game_id', $game->id)
            ->whereNotNull('focused_at')
            ->update([
                'achievement_total'       => $progress['total'] ?? null,
                'achievement_unlocked'    => $progress['unlocked'] ?? null,
                'achievements_fetched_at' => now(),
            ]);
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
