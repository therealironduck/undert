<?php

declare(strict_types=1);

namespace App\Steam;

use App\Models\User;
use Illuminate\Support\Testing\Fakes\Fake;

final class FakeSteamClient extends SteamClient implements Fake
{
    /** @var array<User> */
    public array $requestedUsers = [];

    /** @param array<SteamGameDto> $games */
    public function __construct(private readonly array $games = []) {}

    /** @return array<SteamGameDto> */
    public function getUserGames(User $user): array
    {
        $this->requestedUsers[] = $user;

        return $this->games;
    }
}
