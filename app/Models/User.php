<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserFetchStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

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

    /** @return array<string, class-string<UserFetchStatus>> */
    protected function casts(): array
    {
        return [
            'fetch_status' => UserFetchStatus::class,
        ];
    }
}
