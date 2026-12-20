<?php

declare(strict_types=1);

namespace App\Models;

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

    protected $attributes = [
        'fetch_status' => UserFetchStatus::Pending->value,
    ];

    /** @return BelongsToMany<SteamGame, $this> */
    public function steamGames(): BelongsToMany
    {
        return $this->belongsToMany(SteamGame::class)->withPivot([
            'focused_at',
            'achievement_total',
            'achievement_unlocked',
            'achievements_fetched_at',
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
