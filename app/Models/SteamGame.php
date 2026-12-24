<?php

namespace App\Models;

use Database\Factories\SteamGameFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SteamGame extends Model
{
    /** @use HasFactory<SteamGameFactory> */
    use HasFactory;

    public function coverUrl(): string
    {
        return 'https://shared.fastly.steamstatic.com/store_item_assets/steam/apps/'.$this->app_id.'/library_600x900.jpg';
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
