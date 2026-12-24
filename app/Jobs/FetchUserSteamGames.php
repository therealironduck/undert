<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\SteamGame;
use App\Models\User;
use App\Models\UserFetchStatus;
use App\Steam\Steam;
use App\Steam\SteamGameDto;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\DB;
use Throwable;
use UnexpectedValueException;

#[Tries(self::MAX_TRIES)]
#[Backoff([30, 120])]
#[Timeout(60)]
#[FailOnTimeout]
class FetchUserSteamGames implements ShouldQueue
{
    use Queueable;

    private const int MAX_TRIES = 3;

    public function __construct(public User $user, public bool $refreshFocusedAchievements = false) {}

    public function handle(): void
    {
        if (! $this->claimFetch()) {
            return;
        }

        try {
            $gameIds = $this->syncGames(Steam::getUserGames($this->user));
            $this->dispatchFocusedGameRefreshes($gameIds);
        } catch (Throwable $exception) {
            $status = $this->attempts() < self::MAX_TRIES
                ? UserFetchStatus::Pending
                : UserFetchStatus::Failed;

            User::query()
                ->whereKey($this->user->getKey())
                ->update(['fetch_status' => $status]);

            throw $exception;
        }
    }

    public function failed(): void
    {
        User::query()
            ->whereKey($this->user->getKey())
            ->update(['fetch_status' => UserFetchStatus::Failed]);
    }

    private function claimFetch(): bool
    {
        return User::query()
            ->whereKey($this->user->getKey())
            ->whereIn('fetch_status', [
                UserFetchStatus::Pending->value,
                UserFetchStatus::Done->value,
                UserFetchStatus::Failed->value,
            ])
            ->update(['fetch_status' => UserFetchStatus::Fetching]) !== 0;
    }

    /**
     * @param  array<SteamGameDto>  $games
     * @return array<int, int>
     */
    private function syncGames(array $games): array
    {
        return DB::transaction(function () use ($games): array {
            $gameIds = [];

            foreach (array_chunk($games, 500) as $gameChunk) {
                array_push($gameIds, ...$this->syncGameChunk($gameChunk));
            }

            User::query()
                ->whereKey($this->user->getKey())
                ->update(['fetch_status' => UserFetchStatus::Done]);

            return $gameIds;
        });
    }

    /**
     * @param  array<int, SteamGameDto>  $gameChunk
     * @return array<int, int>
     */
    private function syncGameChunk(array $gameChunk): array
    {
        $appIds = [];
        $newGames = [];

        foreach ($gameChunk as $game) {
            $appIds[] = $game->appid;
            $newGames[] = [
                'app_id' => $game->appid,
                'name'   => $game->name,
                'image'  => $game->iconHash
                    ? 'https://media.steampowered.com/steamcommunity/public/images/apps/'.$game->appid.'/'.$game->iconHash.'.jpg'
                    : null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        SteamGame::query()->insertOrIgnore($newGames);

        $imageUpdates = array_values(array_filter(
            $newGames,
            fn (array $game): bool => $game['image'] !== null,
        ));

        if ($imageUpdates !== []) {
            SteamGame::query()->upsert($imageUpdates, ['app_id'], ['image']);
        }

        $gameIdsByAppId = SteamGame::query()
            ->whereIn('app_id', $appIds)
            ->pluck('id', 'app_id');

        $gameIds = [];

        foreach ($gameChunk as $game) {
            $gameId = $gameIdsByAppId->get($game->appid);

            if (! is_int($gameId)) {
                throw new UnexpectedValueException('A Steam game could not be resolved.');
            }

            $gameIds[] = $gameId;
        }

        $this->user->steamGames()->syncWithoutDetaching($gameIds);

        return $gameIds;
    }

    /** @param array<int, int> $gameIds */
    private function dispatchFocusedGameRefreshes(array $gameIds): void
    {
        $focusedGameIds = DB::table('steam_game_user')
            ->where('user_id', $this->user->id)
            ->whereNotNull('focused_at')
            ->pluck('steam_game_id');

        foreach ($focusedGameIds as $gameId) {
            if (! is_int($gameId)) {
                throw new UnexpectedValueException('A Steam game ID could not be resolved.');
            }

            FetchSteamGameLandscapeImage::dispatch($gameId);
        }

        $gameIdsToRefresh = DB::table('steam_game_user')
            ->where('user_id', $this->user->id)
            ->whereNotNull('focused_at')
            ->when(! $this->refreshFocusedAchievements, function (Builder $query) use ($gameIds): void {
                $query->whereIn('steam_game_id', $gameIds)
                    ->where(function (Builder $query): void {
                        $query->whereNull('achievements_fetched_at')
                            ->orWhere('achievements_fetched_at', '<', now()->subDay());
                    });
            })
            ->pluck('steam_game_id');

        foreach ($gameIdsToRefresh as $gameId) {
            if (! is_int($gameId)) {
                throw new UnexpectedValueException('A Steam game ID could not be resolved.');
            }

            FetchUserSteamGameAchievements::dispatch($this->user->id, $gameId);
        }
    }
}
