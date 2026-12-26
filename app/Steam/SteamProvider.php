<?php

declare(strict_types=1);

namespace App\Steam;

use GuzzleHttp\RequestOptions;
use RuntimeException;
use SocialiteProviders\Steam\Provider;

/**
 * The parent sends the API key in the URL of an unencrypted request.
 */
class SteamProvider extends Provider
{
    /**
     * @param  string|null  $token
     * @return array<mixed>|null
     */
    protected function getUserByToken($token): ?array
    {
        if ($token === null) {
            return null;
        }

        if (empty($this->clientSecret)) {
            throw new RuntimeException('The Steam API key has not been specified.');
        }

        $response = $this->getHttpClient()->get('https://api.steampowered.com/ISteamUser/GetPlayerSummaries/v2', [
            RequestOptions::HEADERS => ['x-webapi-key' => $this->clientSecret],
            RequestOptions::QUERY   => ['steamids' => $token],
        ]);

        $player = data_get(json_decode((string) $response->getBody(), true), 'response.players.0');

        return is_array($player) ? $player : null;
    }
}
