<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\UserFetchStatus;
use App\Events\UserLibraryStatusChanged;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
use App\Steam\SteamGameDto;
use Illuminate\Contracts\Queue\ShouldQueue;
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

            $this->updateFetchStatus($status);

            throw $exception;
        }
    }

    public function failed(): void
    {
        $this->updateFetchStatus(UserFetchStatus::Failed);
    }

    private function updateFetchStatus(UserFetchStatus $status): void
    {
        User::query()
            ->whereKey($this->user->getKey())
            ->update(['fetch_status' => $status]);

        UserLibraryStatusChanged::dispatch($this->user->id);
    }

    private function claimFetch(): bool
    {
        $isClaimed = User::query()
            ->whereKey($this->user->getKey())
            ->whereIn('fetch_status', [
                UserFetchStatus::Pending->value,
                UserFetchStatus::Done->value,
                UserFetchStatus::Failed->value,
            ])
            ->update(['fetch_status' => UserFetchStatus::Fetching]) !== 0;

        if ($isClaimed) {
            UserLibraryStatusChanged::dispatch($this->user->id);
        }

        return $isClaimed;
    }

    /**
     * Without shared games, the ones from earlier imports stay in the library.
     *
     * @param  array<SteamGameDto>|null  $games
     * @return array<int, int>
     */
    private function syncGames(?array $games): array
    {
        return DB::transaction(function () use ($games): array {
            $gameIds = [];

            User::query()
                ->whereKey($this->user->getKey())
                ->update(['has_private_games' => $games === null]);

            foreach (array_chunk($games ?? [], 500) as $gameChunk) {
                array_push($gameIds, ...$this->syncGameChunk($gameChunk));
            }

            $this->updateFetchStatus(UserFetchStatus::Done);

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
        $focusedGames = DB::table('steam_game_user')
            ->where('user_id', $this->user->id)
            ->whereNotNull('focused_at')
            ->get(['steam_game_id', 'achievements_fetched_at']);

        $staleBefore = now()->subDay()->toDateTimeString();

        foreach ($focusedGames as $focusedGame) {
            $gameId = $focusedGame->steam_game_id;
            $fetchedAt = $focusedGame->achievements_fetched_at;

            if (! is_int($gameId)) {
                throw new UnexpectedValueException('A Steam game ID could not be resolved.');
            }

            FetchSteamGameLandscapeImage::dispatch($gameId);

            $isStale = in_array($gameId, $gameIds, true) && ($fetchedAt === null || $fetchedAt < $staleBefore);

            if ($this->refreshFocusedAchievements || $isStale) {
                FetchUserSteamGameAchievements::dispatch($this->user->id, $gameId);
            }
        }
    }
}
