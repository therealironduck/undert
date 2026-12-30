<?php

declare(strict_types=1);

namespace App\Steam;

use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class SteamClient
{
    /**
     * Returns null when the player's games are not public. Steam then sends an empty response,
     * while a public profile without games still has a game count.
     *
     * @return array<SteamGameDto>|null
     */
    public function getUserGames(User $user): ?array
    {
        $response = $this->get('/IPlayerService/GetOwnedGames/v1', [
            'steamid'                   => $user->steam_id,
            'include_appinfo'           => true,
            'include_played_free_games' => true,
            'include_family_licenses'   => true,
        ], 30)
            ->throw();

        if ($response->json('response') === []) {
            return null;
        }

        $games = $response->json('response.games', []);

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

    /**
     * Returns null when the player's friends list is not public.
     *
     * @return array<int, int>|null
     */
    public function getFriendSteamIds(User $user): ?array
    {
        $response = $this->get('/ISteamUser/GetFriendList/v1', [
            'steamid'      => $user->steam_id,
            'relationship' => 'friend',
        ], 10);

        if ($response->status() === 401) {
            return null;
        }

        $friends = $response->throw()->json('friendslist.friends', []);

        if (! is_array($friends)) {
            throw new UnexpectedValueException('Steam returned an invalid friends list.');
        }

        return array_map(
            function (mixed $friend): int {
                $steamId = is_array($friend) ? ($friend['steamid'] ?? null) : null;

                if (! is_string($steamId) || ! ctype_digit($steamId)) {
                    throw new UnexpectedValueException('Steam returned an invalid friend.');
                }

                return (int) $steamId;
            },
            array_values($friends),
        );
    }

    public function getGameLandscapeImage(SteamGame $game): ?string
    {
        $response = $this->get('/IStoreBrowseService/GetItems/v1', [
            'input_json' => json_encode([
                'ids'          => [['appid' => $game->app_id]],
                'context'      => ['language' => 'english', 'country_code' => 'US', 'steam_realm' => 1],
                'data_request' => ['include_assets' => true],
            ], JSON_THROW_ON_ERROR),
        ], 10)
            ->throw();

        if ($response->header('x-eresult') !== '' && $response->header('x-eresult') !== '1') {
            throw new UnexpectedValueException('Steam rejected the store items request.');
        }

        $items = $response->json('response.store_items');

        if ($items === null) {
            return null;
        }

        if (! is_array($items) || ! array_is_list($items)) {
            throw new UnexpectedValueException('Steam returned an invalid store items list.');
        }

        foreach ($items as $item) {
            if (! is_array($item) || ($item['appid'] ?? null) !== (int) $game->app_id) {
                continue;
            }

            $assets = $item['assets'] ?? null;
            $format = is_array($assets) ? ($assets['asset_url_format'] ?? null) : null;
            $filename = is_array($assets) ? ($assets['main_capsule'] ?? null) : null;

            if (! is_string($format) || ! is_string($filename) || substr_count($format, '${FILENAME}') !== 1) {
                return null;
            }

            $path = str_replace('${FILENAME}', $filename, $format);

            if (! preg_match('~^steam/apps/'.$game->app_id.'/[a-zA-Z0-9_./-]+(?:\?t=\d+)?$~', $path)
                || str_contains($path, '..')) {
                return null;
            }

            $url = 'https://shared.fastly.steamstatic.com/store_item_assets/'.$path;

            return strlen($url) <= 1024 ? $url : null;
        }

        return null;
    }

    /** @return array<SteamPlayerAchievementDto>|null */
    public function getPlayerAchievements(User $user, SteamGame $game): ?array
    {
        $response = $this->getAchievementData('/ISteamUserStats/GetPlayerAchievements/v1', [
            'steamid' => $user->steam_id,
            'appid'   => $game->app_id,
        ]);

        if ($response?->json('playerstats.success') !== true) {
            return null;
        }

        $achievements = $response->json('playerstats.achievements');

        if (! is_array($achievements)) {
            return null;
        }

        return array_map(
            function (array $entry): SteamPlayerAchievementDto {
                [$name, $achievement] = $entry;
                $unlockTime = $achievement['unlocktime'] ?? null;

                return new SteamPlayerAchievementDto(
                    $name,
                    ($achievement['achieved'] ?? null) === 1,
                    is_int($unlockTime) && $unlockTime >= 0 ? $unlockTime : null,
                );
            },
            $this->namedAchievements($achievements, 'apiname'),
        );
    }

    /** @return array<SteamAchievementDto>|null */
    public function getGameAchievements(SteamGame $game): ?array
    {
        $achievements = $this->getAchievementData('/ISteamUserStats/GetSchemaForGame/v2', ['appid' => $game->app_id])
            ?->json('game.availableGameStats.achievements');

        if ($achievements === null) {
            return null;
        }

        if (! is_array($achievements)) {
            throw new UnexpectedValueException('Steam returned an invalid game achievement list.');
        }

        return array_map(
            function (array $entry): SteamAchievementDto {
                [$name, $achievement] = $entry;

                return new SteamAchievementDto(
                    $name,
                    $this->stringOrNull($achievement['displayName'] ?? null) ?? $name,
                    ($achievement['hidden'] ?? null) === 1,
                    $this->stringOrNull($achievement['description'] ?? null),
                    $this->achievementIconUrl($achievement['icon'] ?? null),
                    $this->achievementIconUrl($achievement['icongray'] ?? null),
                );
            },
            $this->namedAchievements($achievements, 'name'),
        );
    }

    /** @param array<string, mixed> $query */
    private function get(string $path, array $query, int $timeout): Response
    {
        return Http::connectTimeout(3)
            ->timeout($timeout)
            ->withHeader('x-webapi-key', config()->string('services.steam.client_secret'))
            ->get('https://api.steampowered.com'.$path, $query);
    }

    /**
     * Steam uses these client errors for private profiles and games without achievements.
     *
     * @param  array<string, mixed>  $query
     */
    private function getAchievementData(string $path, array $query): ?Response
    {
        $response = $this->get($path, $query, 15);

        return in_array($response->status(), [400, 403, 404], true) ? null : $response->throw();
    }

    /**
     * Skips entries without a usable name and repeated names. A list without any usable
     * entry is rejected, because syncing it would delete every saved achievement.
     *
     * @param  array<mixed>  $achievements
     * @return list<array{string, array<mixed>}>
     */
    private function namedAchievements(array $achievements, string $nameKey): array
    {
        $named = [];

        foreach ($achievements as $achievement) {
            $name = is_array($achievement) ? ($achievement[$nameKey] ?? null) : null;

            if (is_array($achievement) && is_string($name) && $name !== '') {
                $named[$name] ??= [$name, $achievement];
            }
        }

        if ($named === [] && $achievements !== []) {
            throw new UnexpectedValueException('Steam returned invalid achievement data.');
        }

        return array_values($named);
    }

    /** Steam's API still returns an old image host that is missing newer icons. */
    private function achievementIconUrl(mixed $url): string
    {
        return str_replace(
            'https://steamcdn-a.akamaihd.net/steamcommunity/public/images/apps/',
            'https://shared.fastly.steamstatic.com/community_assets/images/apps/',
            $this->stringOrNull($url) ?? '',
        );
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
