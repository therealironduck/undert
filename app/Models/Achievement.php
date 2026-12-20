<?php

namespace App\Models;

use Database\Factories\AchievementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Achievement extends Model
{
    /** @use HasFactory<AchievementFactory> */
    use HasFactory;

    /** @return BelongsTo<SteamGame, $this> */
    public function steamGame(): BelongsTo
    {
        return $this->belongsTo(SteamGame::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hidden' => 'boolean'];
    }
}
