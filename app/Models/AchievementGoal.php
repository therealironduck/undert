<?php

namespace App\Models;

use Database\Factories\AchievementGoalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One of the achievements a player works on in a dedicated game.
 *
 * @property-read Achievement $achievement
 */
class AchievementGoal extends Model
{
    /** @use HasFactory<AchievementGoalFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<SteamGame, $this> */
    public function steamGame(): BelongsTo
    {
        return $this->belongsTo(SteamGame::class);
    }

    /** @return BelongsTo<Achievement, $this> */
    public function achievement(): BelongsTo
    {
        return $this->belongsTo(Achievement::class);
    }
}
