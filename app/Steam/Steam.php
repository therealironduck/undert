<?php

declare(strict_types=1);

namespace App\Steam;

use Illuminate\Support\Facades\Facade;

/** @method static array<SteamGameDto> getUserGames(\App\Models\User $user) */
final class Steam extends Facade
{
    /** @param array<SteamGameDto> $games */
    public static function fake(array $games = []): FakeSteamClient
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
