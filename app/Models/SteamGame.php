<?php

namespace App\Models;

use App\Enums\AchievementProgressStatus;
use App\Enums\DedicatedGame;
use App\Models\Concerns\HasSteamImages;
use Database\Factories\SteamGameFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property-read Pivot&object{focused_at: string|null, achievements_fetched_at: string|null, achievements_fetch_failed: bool|int, focused_achievement_id: int|null} $pivot
 * @property-read int $achievements_count
 * @property-read int $player_achievements_count
 * @property-read int $unlocked_achievements_count
 */
class SteamGame extends Model
{
    /** @use HasFactory<SteamGameFactory> */
    use HasFactory;

    use HasSteamImages;

    public function dedicatedGame(): ?DedicatedGame
    {
        return DedicatedGame::tryFromAppId((int) $this->app_id);
    }

    /** Achievements are only fetched for games in focus and for games with their own page. Requires the player's pivot. */
    public function syncsAchievements(): bool
    {
        return $this->pivot->focused_at !== null || $this->dedicatedGame() !== null;
    }

    public function coverUrl(): ?string
    {
        return $this->steamImageUrl('images.games.cover', $this->steamCoverUrl());
    }

    public function landscapeUrl(): ?string
    {
        return $this->steamImageUrl('images.games.landscape', $this->landscape_image);
    }

    public function iconUrl(): ?string
    {
        return $this->steamImageUrl('images.games.icon', $this->image);
    }

    public function steamCoverUrl(): string
    {
        return 'https://shared.fastly.steamstatic.com/store_item_assets/steam/apps/'.$this->app_id.'/library_600x900.jpg';
    }

    /** @param Builder<SteamGame> $query */
    #[Scope]
    protected function searchName(Builder $query, string $search): void
    {
        $search = mb_substr(trim($search), 0, 100);

        if ($search !== '') {
            $query->where('steam_games.name', 'like', '%'.addcslashes($search, '\\%_').'%');
        }
    }

    /**
     * Counts the game's achievements, and how many of them this player has a record for and has unlocked.
     *
     * @param  Builder<SteamGame>  $query
     */
    #[Scope]
    protected function withAchievementProgress(Builder $query, User $user): void
    {
        $playerAchievements = fn (Builder $achievements): Builder => $achievements
            ->join('achievement_user', 'achievement_user.achievement_id', '=', 'achievements.id')
            ->where('achievement_user.user_id', $user->id);

        $query->withCount([
            'achievements',
            'achievements as player_achievements_count'   => $playerAchievements,
            'achievements as unlocked_achievements_count' => fn (Builder $achievements): Builder => $playerAchievements($achievements)
                ->where('achievement_user.achieved', true),
        ]);
    }

    /** Requires the player's pivot and the counts from withAchievementProgress(). */
    public function achievementProgressStatus(): AchievementProgressStatus
    {
        return match (true) {
            $this->pivot->achievements_fetched_at === null                           => AchievementProgressStatus::Pending,
            $this->player_achievements_count > 0                                     => AchievementProgressStatus::Available,
            $this->pivot->achievements_fetch_failed || $this->achievements_count > 0 => AchievementProgressStatus::Unavailable,
            default                                                                  => AchievementProgressStatus::Empty,
        };
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** @return HasMany<Achievement, $this> */
    public function achievements(): HasMany
    {
        return $this->hasMany(Achievement::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['landscape_image_checked_at' => 'datetime'];
    }
}
