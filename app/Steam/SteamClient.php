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
        $achievements = $this->getPlayerAchievements($user, $game);

        if ($achievements === null) {
            return null;
        }

        $unlocked = count(array_filter($achievements, fn (SteamPlayerAchievementDto $achievement): bool => $achievement->achieved));

        return ['unlocked' => $unlocked, 'total' => count($achievements)];
    }

    /** @return array<SteamPlayerAchievementDto>|null */
    public function getPlayerAchievements(User $user, SteamGame $game): ?array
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

        $names = [];
        $playerAchievements = [];

        foreach ($achievements as $achievement) {
            if (! is_array($achievement)
                || ! is_string($achievement['apiname'] ?? null)
                || $achievement['apiname'] === ''
                || ! in_array($achievement['achieved'] ?? null, [0, 1], true)
                || (isset($achievement['unlocktime']) && (! is_int($achievement['unlocktime']) || $achievement['unlocktime'] < 0))
                || isset($names[$achievement['apiname']])) {
                throw new UnexpectedValueException('Steam returned invalid achievement data.');
            }

            $names[$achievement['apiname']] = true;
            $playerAchievements[] = new SteamPlayerAchievementDto(
                $achievement['apiname'],
                $achievement['achieved'] === 1,
                $achievement['unlocktime'] ?? null,
            );
        }

        return $playerAchievements;
    }

    /** @return array<SteamAchievementDto>|null */
    public function getGameAchievements(SteamGame $game): ?array
    {
        $response = Http::connectTimeout(3)
            ->timeout(15)
            ->get('https://api.steampowered.com/ISteamUserStats/GetSchemaForGame/v2', [
                'key'   => config('services.steam.client_secret'),
                'appid' => $game->app_id,
            ]);

        if (in_array($response->status(), [400, 403, 404], true)) {
            return null;
        }

        $response->throw();

        $achievements = $response->json('game.availableGameStats.achievements');

        if ($achievements === null) {
            return null;
        }

        if (! is_array($achievements) || ! array_is_list($achievements)) {
            throw new UnexpectedValueException('Steam returned an invalid game achievement list.');
        }

        $names = [];

        return array_map(function (mixed $achievement) use (&$names): SteamAchievementDto {
            if (! is_array($achievement)
                || ! is_string($achievement['name'] ?? null)
                || $achievement['name'] === ''
                || ! in_array($achievement['hidden'] ?? null, [0, 1], true)
                || ! is_string($achievement['icon'] ?? null)
                || ! is_string($achievement['icongray'] ?? null)
                || (isset($achievement['displayName']) && ! is_string($achievement['displayName']))
                || (isset($achievement['description']) && ! is_string($achievement['description']))
                || isset($names[$achievement['name']])) {
                throw new UnexpectedValueException('Steam returned invalid game achievement data.');
            }

            $names[$achievement['name']] = true;

            return new SteamAchievementDto(
                $achievement['name'],
                $achievement['displayName'] ?? $achievement['name'],
                $achievement['hidden'] === 1,
                $achievement['description'] ?? null,
                $achievement['icon'],
                $achievement['icongray'],
            );
        }, $achievements);
    }
}
