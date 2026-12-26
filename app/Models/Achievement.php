<?php

namespace App\Models;

use App\Models\Concerns\HasSteamImages;
use Database\Factories\AchievementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property-read Pivot&object{achieved: bool|int, unlock_time: int|null} $pivot
 */
class Achievement extends Model
{
    /** @use HasFactory<AchievementFactory> */
    use HasFactory;

    use HasSteamImages;

    public function iconUrl(bool $isUnlocked): ?string
    {
        return $isUnlocked
            ? $this->steamImageUrl('images.achievements.unlocked', $this->icon)
            : $this->steamImageUrl('images.achievements.locked', $this->icon_gray);
    }

    /** @return BelongsTo<SteamGame, $this> */
    public function steamGame(): BelongsTo
    {
        return $this->belongsTo(SteamGame::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['achieved', 'unlock_time']);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hidden' => 'boolean'];
    }
}
