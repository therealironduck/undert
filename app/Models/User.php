<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserFetchStatus;
use App\Jobs\FetchSteamGameLandscapeImage;
use App\Jobs\FetchUserSteamGameAchievements;
use App\Models\Concerns\HasAchievementGoals;
use App\Models\Concerns\HasFocusSlots;
use App\Models\Concerns\HasSteamImages;
use App\Steam\Steam;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

#[Hidden(['remember_token'])]
class User extends Authenticatable
{
    use HasAchievementGoals;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasFocusSlots;
    use HasSteamImages;

    public const int MAX_FOCUSED_GAMES = 3;

    protected $attributes = [
        'fetch_status'      => UserFetchStatus::Pending->value,
        'has_private_games' => false,
    ];

    public function avatarUrl(): ?string
    {
        return $this->steamImageUrl('images.user', $this->avatar);
    }

    /** @return BelongsToMany<SteamGame, $this> */
    public function steamGames(): BelongsToMany
    {
        return $this->belongsToMany(SteamGame::class)->withPivot([
            'focused_at',
            'achievements_fetched_at',
            'achievements_fetch_failed',
            'focused_achievement_id',
        ]);
    }

    /** @return BelongsToMany<Achievement, $this> */
    public function achievements(): BelongsToMany
    {
        return $this->belongsToMany(Achievement::class)->withPivot(['achieved', 'unlock_time']);
    }

    /**
     * Puts an owned game into focus and queues its fetches. Returns false when all focus slots are filled.
     * A replaced game leaves focus and hands its slot to the new game.
     */
    public function focusGame(int $gameId, ?int $replacedGameId = null): bool
    {
        $wasAdded = false;
        $removedGameId = null;

        $isFocused = DB::transaction(function () use ($gameId, $replacedGameId, &$wasAdded, &$removedGameId): bool {
            $user = self::query()->lockForUpdate()->findOrFail($this->id);
            $game = $user->steamGames()->whereKey($gameId)->first();

            abort_if($game === null, 404);

            if ($game->pivot->focused_at !== null) {
                return true;
            }

            $replacedGame = $replacedGameId === null
                ? null
                : $user->steamGames()->whereKey($replacedGameId)->wherePivotNotNull('focused_at')->first();

            if ($replacedGame !== null) {
                $user->leaveFocus($replacedGame);
                $removedGameId = $replacedGame->id;
            } elseif ($user->steamGames()->wherePivotNotNull('focused_at')->count() >= self::MAX_FOCUSED_GAMES) {
                return false;
            }

            $user->steamGames()->updateExistingPivot($gameId, [
                'focused_at'                => $replacedGame->pivot->focused_at ?? now(),
                'achievements_fetched_at'   => null,
                'achievements_fetch_failed' => false,
            ]);

            return $wasAdded = true;
        });

        if ($wasAdded) {
            FetchUserSteamGameAchievements::dispatch($this->id, $gameId);
            FetchSteamGameLandscapeImage::dispatch($gameId);
            $this->announceFocusChange($gameId, $removedGameId);
        }

        return $isFocused;
    }

    public function unfocusGame(int $gameId): void
    {
        DB::transaction(function () use ($gameId): void {
            $user = self::query()->lockForUpdate()->findOrFail($this->id);

            $game = $user->steamGames()->whereKey($gameId)->first();

            abort_if($game === null, 404);

            $user->leaveFocus($game);
        });

        $this->announceFocusChange($gameId);
    }

    /** Only games with their own page are still synced without focus, so every other game forgets its last fetch. */
    private function leaveFocus(SteamGame $game): void
    {
        $this->steamGames()->updateExistingPivot($game->id, [
            'focused_at' => null,
            ...($game->dedicatedGame() === null ? ['achievements_fetched_at' => null] : []),
        ]);
    }

    /** Queues a new achievement fetch for a game in focus or with its own page, unless it is already waiting for one. */
    public function refetchAchievements(int $gameId): void
    {
        $game = $this->steamGames()
            ->whereKey($gameId)
            ->wherePivotNotNull('achievements_fetched_at')
            ->first();

        if ($game === null || ! $game->syncsAchievements()) {
            return;
        }

        $this->steamGames()->updateExistingPivot($gameId, [
            'achievements_fetched_at'   => null,
            'achievements_fetch_failed' => false,
        ]);

        FetchUserSteamGameAchievements::dispatch($this->id, $gameId);
    }

    /** A connected partner can only roll while the game is in focus for both players. */
    private function announceFocusChange(?int ...$gameIds): void
    {
        GameConnection::query()
            ->involving($this)
            ->accepted()
            ->whereIn('steam_game_id', array_filter($gameIds))
            ->get()
            ->each(fn (GameConnection $connection) => $connection->announce());
    }

    /**
     * Steam friends who use Undert and have the game too, or null when Steam does not share this player's friends list.
     *
     * @return Collection<int, User>|null
     */
    public function steamFriendsWithGame(int $gameId): ?Collection
    {
        $friendSteamIds = Cache::remember(
            'steam-friends:'.$this->id,
            now()->addMinutes(10),
            fn (): ?array => Steam::getFriendSteamIds($this),
        );

        if ($friendSteamIds === null) {
            return null;
        }

        return self::query()
            ->whereIn('steam_id', $friendSteamIds)
            ->whereKeyNot($this->id)
            ->whereHas('steamGames', fn (Builder $games): Builder => $games->whereKey($gameId))
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Asks a Steam friend to play an owned game together, or accepts the request that friend has already sent.
     * Returns false when one of them is connected by now, or when this player is still waiting for another answer.
     * Games with their own page are played alone.
     */
    public function requestGameConnection(int $gameId, int $friendId): bool
    {
        $game = $this->steamGames()->find($gameId);

        abort_if($game === null || $game->dedicatedGame() !== null, 404);
        abort_unless($this->steamFriendsWithGame($gameId)?->contains($friendId) === true, 404);

        return DB::transaction(function () use ($gameId, $friendId): bool {
            self::lockAll([$this->id, $friendId]);

            $connections = GameConnection::query()->where('steam_game_id', $gameId);
            $friendsRequest = $connections->clone()
                ->pending()
                ->where('requester_id', $friendId)
                ->where('recipient_id', $this->id)
                ->first();

            if ($friendsRequest !== null) {
                $this->connect($friendsRequest);

                return true;
            }

            $isUnavailable = $connections->clone()->accepted()->involving($this)->exists()
                || $connections->clone()->accepted()->whereAny(['requester_id', 'recipient_id'], $friendId)->exists()
                || $connections->clone()->where('requester_id', $this->id)->exists();

            if ($isUnavailable) {
                return false;
            }

            GameConnection::query()->create([
                'steam_game_id' => $gameId,
                'requester_id'  => $this->id,
                'recipient_id'  => $friendId,
            ])->announce();

            return true;
        });
    }

    /** Returns false when the request no longer exists, or when its game has its own page by now and is played alone. */
    public function acceptGameConnection(int $connectionId): bool
    {
        $requests = GameConnection::query()->pending()->where('recipient_id', $this->id);
        $request = $requests->clone()->with('steamGame')->find($connectionId);

        if ($request === null || $request->steamGame->dedicatedGame() !== null) {
            return false;
        }

        return DB::transaction(function () use ($requests, $request): bool {
            self::lockAll($request->playerIds());

            $request = $requests->find($request->id);

            if ($request === null) {
                return false; // @codeCoverageIgnore
            }

            $this->connect($request);

            return true;
        });
    }

    /** Declines or withdraws a request, or disconnects a game that is played together. */
    public function removeGameConnection(int $connectionId): void
    {
        $connection = GameConnection::query()->involving($this)->find($connectionId);

        if ($connection?->delete()) {
            $connection->announce();
        }
    }

    /** Both players are taken for this game from now on, so every other open request for it is dropped. */
    private function connect(GameConnection $request): void
    {
        $request->update(['accepted_at' => now()]);
        $request->announce();

        GameConnection::query()
            ->pending()
            ->where('steam_game_id', $request->steam_game_id)
            ->where(fn (Builder $players): Builder => $players
                ->whereIn('requester_id', $request->playerIds())
                ->orWhereIn('recipient_id', $request->playerIds()))
            ->get()
            ->each(function (GameConnection $openRequest): void {
                $openRequest->delete();
                $openRequest->announce();
            });
    }

    /**
     * Locks the players in a fixed order, so two of them acting on each other cannot deadlock.
     *
     * @param  array<int, int>  $userIds
     */
    private static function lockAll(array $userIds): void
    {
        self::query()->whereKey($userIds)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    /** @param Builder<User> $query */
    #[Scope]
    protected function searchName(Builder $query, string $search): void
    {
        $search = mb_substr(trim($search), 0, 100);

        if ($search !== '') {
            $query->where('users.name', 'like', '%'.addcslashes($search, '\\%_').'%');
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fetch_status'      => UserFetchStatus::class,
            'has_private_games' => 'boolean',
        ];
    }
}
