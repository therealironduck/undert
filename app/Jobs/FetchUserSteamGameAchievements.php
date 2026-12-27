<?php

namespace App\Jobs;

use App\Events\UserAchievementsFetched;
use App\Models\Achievement;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
use App\Steam\SteamAchievementDto;
use App\Steam\SteamPlayerAchievementDto;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\DB;
use Throwable;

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
            ->first();

        if (! $game?->syncsAchievements()) {
            return;
        }

        $achievements = null;
        $schemaException = null;

        try {
            $achievements = Steam::getGameAchievements($game);
        } catch (Throwable $exception) {
            $schemaException = $exception;
        }

        $playerAchievements = Steam::getPlayerAchievements($user, $game);

        if ($schemaException !== null && $playerAchievements === null) {
            throw $schemaException;
        }

        $wasSaved = DB::transaction(function () use ($user, $game, $achievements, $playerAchievements): bool {
            // Locks only the player's own row, because everyone who owns the game shares the game's row.
            $isStillSynced = DB::table('steam_game_user')
                ->where('user_id', $user->id)
                ->where('steam_game_id', $game->id)
                ->when($game->dedicatedGame() === null, fn (Builder $games): Builder => $games->whereNotNull('focused_at'))
                ->lockForUpdate()
                ->first(['steam_game_id']) !== null;

            if (! $isStillSynced) {
                return false;
            }

            if ($achievements !== null) {
                $this->syncAchievements($game->id, $achievements);
            }

            if ($playerAchievements !== null) {
                if ($achievements === null) {
                    $this->addMissingAchievements($game->id, $playerAchievements);
                }

                $this->syncPlayerAchievements($user->id, $game->id, $playerAchievements);
            }

            DB::table('steam_game_user')
                ->where('user_id', $user->id)
                ->where('steam_game_id', $game->id)
                ->update(['achievements_fetched_at' => now(), 'achievements_fetch_failed' => false]);

            return true;
        });

        if ($wasSaved) {
            UserAchievementsFetched::dispatch($user->id, $game->id);
        }

        if ($schemaException !== null) {
            throw $schemaException;
        }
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

    /**
     * Without a schema, the API names are all that is known about the achievements.
     *
     * @param  array<SteamPlayerAchievementDto>  $playerAchievements
     */
    private function addMissingAchievements(int $gameId, array $playerAchievements): void
    {
        $rows = array_map(fn (SteamPlayerAchievementDto $achievement): array => [
            'steam_game_id' => $gameId,
            'name'          => $achievement->name,
            'display_name'  => $achievement->name,
            'icon'          => '',
            'icon_gray'     => '',
            'created_at'    => now(),
            'updated_at'    => now(),
        ], $playerAchievements);

        foreach (array_chunk($rows, 500) as $chunk) {
            Achievement::query()->insertOrIgnore($chunk);
        }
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
        $isDedicated = SteamGame::query()->find($this->gameId)?->dedicatedGame() !== null;

        $gaveUp = DB::table('steam_game_user')
            ->where('user_id', $this->userId)
            ->where('steam_game_id', $this->gameId)
            ->unless($isDedicated, fn (Builder $games): Builder => $games->whereNotNull('focused_at'))
            ->whereNull('achievements_fetched_at')
            ->update(['achievements_fetched_at' => now(), 'achievements_fetch_failed' => true]) > 0;

        if ($gaveUp) {
            UserAchievementsFetched::dispatch($this->userId, $this->gameId);
        }
    }
}
