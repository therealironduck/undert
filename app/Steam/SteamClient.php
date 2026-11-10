<?php

declare(strict_types=1);

namespace App\Steam;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class SteamClient
{
    /** @return array<SteamGameDto> */
    public function getUserGames(User $user): array
    {
        $games = Http::connectTimeout(3)
            ->timeout(30)
            ->get('https://api.steampowered.com/IPlayerService/GetOwnedGames/v1', [
                'key'             => config('services.steam.client_secret'),
                'steamid'         => $user->steam_id,
                'include_appinfo' => true,
            ])
            ->throw()
            ->json('response.games', []);

        if (! is_array($games)) {
            throw new UnexpectedValueException('Steam returned an invalid games list.');
        }

        return array_map(
            function (mixed $game): SteamGameDto {
                if (! is_array($game) || ! is_int($game['appid'] ?? null) || ! is_string($game['name'] ?? null)) {
                    throw new UnexpectedValueException('Steam returned an invalid game.');
                }

                return new SteamGameDto($game['appid'], $game['name']);
            },
            $games,
        );
    }
}
