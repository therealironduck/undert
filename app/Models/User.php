<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserFetchStatus;
use App\Jobs\FetchSteamGameLandscapeImage;
use App\Jobs\FetchUserSteamGameAchievements;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

#[Hidden(['remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    public const int MAX_FOCUSED_GAMES = 3;

    protected $attributes = [
        'fetch_status' => UserFetchStatus::Pending->value,
    ];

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

        $isFocused = DB::transaction(function () use ($gameId, $replacedGameId, &$wasAdded): bool {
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
                $user->steamGames()->updateExistingPivot($replacedGame->id, [
                    'focused_at'              => null,
                    'achievements_fetched_at' => null,
                ]);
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
        }

        return $isFocused;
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

    /** @return array<string, class-string<UserFetchStatus>> */
    protected function casts(): array
    {
        return [
            'fetch_status' => UserFetchStatus::class,
        ];
    }
}
