<?php

declare(strict_types=1);

namespace App\Steam;

use App\Models\SteamGame;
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
                'key'                       => config('services.steam.client_secret'),
                'steamid'                   => $user->steam_id,
                'include_appinfo'           => true,
                'include_played_free_games' => true,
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

                $iconHash = $game['img_icon_url'] ?? null;

                return new SteamGameDto(
                    $game['appid'],
                    $game['name'],
                    is_string($iconHash) && preg_match('/^[a-f0-9]{40}$/i', $iconHash) ? $iconHash : null,
                );
            },
            $games,
        );
    }

    /** @return array{unlocked: int, total: int}|null */
    public function getGameAchievementProgress(User $user, SteamGame $game): ?array
    {
        $response = Http::connectTimeout(3)
            ->timeout(15)
            ->get('https://api.steampowered.com/ISteamUserStats/GetPlayerAchievements/v1', [
                'key'     => config('services.steam.client_secret'),
                'steamid' => $user->steam_id,
                'appid'   => $game->app_id,
            ]);

        if (in_array($response->status(), [400, 403, 404], true)) {
            return null;
        }

        $response->throw();

        if ($response->json('playerstats.success') !== true) {
            return null;
        }

        $achievements = $response->json('playerstats.achievements');

        if (! is_array($achievements)) {
            return null;
        }

        $unlocked = 0;

        foreach ($achievements as $achievement) {
            if (! is_array($achievement) || ! in_array($achievement['achieved'] ?? null, [0, 1], true)) {
                throw new UnexpectedValueException('Steam returned invalid achievement data.');
            }

            $unlocked += $achievement['achieved'];
        }

        return ['unlocked' => $unlocked, 'total' => count($achievements)];
    }
}
