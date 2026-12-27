<?php

namespace App\Models;

use App\Enums\AchievementProgressStatus;
use App\Events\GameConnectionChanged;
use Database\Factories\GameConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Two players who play a game together. It is a request until the recipient accepts it.
 *
 * @property-read User $requester
 * @property-read User $recipient
 * @property-read SteamGame $steamGame
 */
class GameConnection extends Model
{
    /** @use HasFactory<GameConnectionFactory> */
    use HasFactory;

    /** @return BelongsTo<SteamGame, $this> */
    public function steamGame(): BelongsTo
    {
        return $this->belongsTo(SteamGame::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /** @return BelongsTo<Achievement, $this> */
    public function focusedAchievement(): BelongsTo
    {
        return $this->belongsTo(Achievement::class, 'focused_achievement_id');
    }

    /** @param Builder<GameConnection> $query */
    #[Scope]
    protected function involving(Builder $query, User $user): void
    {
        $query->where(fn (Builder $players): Builder => $players
            ->where('requester_id', $user->id)
            ->orWhere('recipient_id', $user->id));
    }

    /** @param Builder<GameConnection> $query */
    #[Scope]
    protected function accepted(Builder $query): void
    {
        $query->whereNotNull('accepted_at');
    }

    /** @param Builder<GameConnection> $query */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('accepted_at');
    }

    /** @return array<int, int> */
    public function playerIds(): array
    {
        return [$this->requester_id, $this->recipient_id];
    }

    public function partnerOf(User $user): User
    {
        return $this->requester_id === $user->id ? $this->recipient : $this->requester;
    }

    /**
     * Achievements that at least one of the two players still has to unlock.
     *
     * @return Builder<Achievement>
     */
    public function remainingAchievements(): Builder
    {
        return Achievement::query()
            ->where('steam_game_id', $this->steam_game_id)
            ->whereHas('users', fn (Builder $players): Builder => $players
                ->whereIn('users.id', $this->playerIds())
                ->where('achievement_user.achieved', true), '<', 2);
    }

    /**
     * Picks a random achievement for both players, never the current one again.
     * Does nothing when the partner has already rolled past the achievement this player was looking at.
     */
    public function roll(?int $seenAchievementId): void
    {
        DB::transaction(function () use ($seenAchievementId): void {
            $connection = self::query()->accepted()->lockForUpdate()->find($this->id);

            if ($connection === null || $connection->focused_achievement_id !== $seenAchievementId || ! $connection->canRoll()) {
                return;
            }

            $achievement = $connection->remainingAchievements()
                ->when($seenAchievementId, fn (Builder $achievements, int $id): Builder => $achievements->whereKeyNot($id))
                ->inRandomOrder()
                ->first();

            if ($achievement === null) {
                return;
            }

            $connection->update(['focused_achievement_id' => $achievement->id]);
            $connection->announce();
        });
    }

    /** Tells both players to refresh what they see of this connection. */
    public function announce(): void
    {
        GameConnectionChanged::dispatch($this->steam_game_id, $this->playerIds());
    }

    /** Both players need the game in focus, with progress that Steam has shared. */
    private function canRoll(): bool
    {
        return collect([$this->requester, $this->recipient])->every(
            fn (User $player): bool => $player->steamGames()
                ->withAchievementProgress($player)
                ->wherePivotNotNull('focused_at')
                ->find($this->steam_game_id)
                ?->achievementProgressStatus() === AchievementProgressStatus::Available,
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }
}
