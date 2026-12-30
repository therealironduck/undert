<?php

declare(strict_types=1);

namespace App\Steam;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array<SteamGameDto>|null getUserGames(\App\Models\User $user)
 * @method static array<int, int>|null getFriendSteamIds(\App\Models\User $user)
 * @method static ?string getGameLandscapeImage(\App\Models\SteamGame $game)
 * @method static array<SteamPlayerAchievementDto>|null getPlayerAchievements(\App\Models\User $user, \App\Models\SteamGame $game)
 * @method static array<SteamAchievementDto>|null getGameAchievements(\App\Models\SteamGame $game)
 */
final class Steam extends Facade
{
    /** @param array<SteamGameDto>|null $games */
    public static function fake(?array $games = []): FakeSteamClient
    {
        $fake = new FakeSteamClient($games);

        self::swap($fake);

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return SteamClient::class;
    }
}
