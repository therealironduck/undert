<?php

declare(strict_types=1);

namespace App\Steam;

use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Support\Testing\Fakes\Fake;

final class FakeSteamClient extends SteamClient implements Fake
{
    /** @var array<User> */
    public array $requestedUsers = [];

    /** @var array<SteamGame> */
    public array $requestedLandscapeGames = [];

    /** @var array<int, string> */
    public array $landscapeImages = [];

    /** @var array<int, int>|null */
    public ?array $friendSteamIds = [];

    /** @param array<SteamGameDto>|null $games */
    public function __construct(private readonly ?array $games = []) {}

    /** @return array<SteamGameDto>|null */
    public function getUserGames(User $user): ?array
    {
        $this->requestedUsers[] = $user;

        return $this->games;
    }

    /** @return array<int, int>|null */
    public function getFriendSteamIds(User $user): ?array
    {
        return $this->friendSteamIds;
    }

    public function getGameLandscapeImage(SteamGame $game): ?string
    {
        $this->requestedLandscapeGames[] = $game;

        return $this->landscapeImages[$game->app_id] ?? null;
    }
}
