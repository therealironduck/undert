<?php

use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
use App\Steam\SteamGameDto;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

it('returns game DTOs from the owned games response', function (): void {
    config()->set('services.steam.client_secret', 'test-api-key');
    $user = User::factory()->make(['steam_id' => '76561198000000001']);
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/IPlayerService/GetOwnedGames/v1*' => Http::response([
            'response' => [
                'game_count' => 2,
                'games'      => [
                    ['appid' => 10, 'name' => 'Counter-Strike', 'playtime_forever' => 801, 'img_icon_url' => str_repeat('a', 40)],
                    ['appid' => 20, 'name' => 'Team Fortress Classic', 'playtime_forever' => 0],
                ],
            ],
        ]),
    ]);

    $games = Steam::getUserGames($user);

    expect($games)->toEqual([
        new SteamGameDto(10, 'Counter-Strike', str_repeat('a', 40)),
        new SteamGameDto(20, 'Team Fortress Classic'),
    ]);

    Http::assertSent(function (Request $request): bool {
        parse_str(parse_url($request->url(), PHP_URL_QUERY) ?: '', $query);

        return $request->method() === 'GET'
            && parse_url($request->url(), PHP_URL_PATH) === '/IPlayerService/GetOwnedGames/v1'
            && $query === [
                'key'                       => 'test-api-key',
                'steamid'                   => '76561198000000001',
                'include_appinfo'           => '1',
                'include_played_free_games' => '1',
            ];
    });
});

it('returns achievement progress from Steam', function (): void {
    $user = User::factory()->make();
    $game = SteamGame::factory()->make(['app_id' => 10]);
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetPlayerAchievements/v1*' => Http::response([
            'playerstats' => [
                'success'      => true,
                'achievements' => [
                    ['apiname' => 'ONE', 'achieved' => 1],
                    ['apiname' => 'TWO', 'achieved' => 0],
                ],
            ],
        ]),
    ]);

    expect(Steam::getGameAchievementProgress($user, $game))->toBe(['unlocked' => 1, 'total' => 2]);
});

it('returns unavailable progress when Steam has no achievement data', function (): void {
    $user = User::factory()->make();
    $game = SteamGame::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetPlayerAchievements/v1*' => Http::response([
            'playerstats' => ['success' => false],
        ]),
    ]);

    expect(Steam::getGameAchievementProgress($user, $game))->toBeNull();
});

it('returns unavailable progress for a Steam achievement error', function (int $status): void {
    $user = User::factory()->make();
    $game = SteamGame::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetPlayerAchievements/v1*' => Http::response([], $status),
    ]);

    expect(Steam::getGameAchievementProgress($user, $game))->toBeNull();
})->with([
    'bad request' => 400,
    'forbidden'   => 403,
    'not found'   => 404,
]);

it('returns unavailable progress when Steam omits the achievement list', function (): void {
    $user = User::factory()->make();
    $game = SteamGame::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetPlayerAchievements/v1*' => Http::response([
            'playerstats' => ['success' => true],
        ]),
    ]);

    expect(Steam::getGameAchievementProgress($user, $game))->toBeNull();
});

it('rejects malformed achievement entries from Steam', function (mixed $achievement): void {
    $user = User::factory()->make();
    $game = SteamGame::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetPlayerAchievements/v1*' => Http::response([
            'playerstats' => [
                'success'      => true,
                'achievements' => [$achievement],
            ],
        ]),
    ]);

    expect(fn (): ?array => Steam::getGameAchievementProgress($user, $game))
        ->toThrow(UnexpectedValueException::class, 'Steam returned invalid achievement data.');
})->with([
    'non-array entry' => 'invalid',
    'invalid status'  => [['achieved' => 2]],
]);

it('returns an empty array when Steam reports no games', function (): void {
    $user = User::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/IPlayerService/GetOwnedGames/v1*' => Http::response([
            'response' => ['game_count' => 0],
        ]),
    ]);

    $games = Steam::getUserGames($user);

    expect($games)->toBe([]);
});

it('throws when Steam returns an error', function (): void {
    $user = User::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/IPlayerService/GetOwnedGames/v1*' => Http::response([], 500),
    ]);

    expect(fn (): array => Steam::getUserGames($user))->toThrow(RequestException::class);
});

it('rejects malformed game data from Steam', function (mixed $games): void {
    $user = User::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/IPlayerService/GetOwnedGames/v1*' => Http::response([
            'response' => ['games' => $games],
        ]),
    ]);

    expect(fn (): array => Steam::getUserGames($user))->toThrow(UnexpectedValueException::class);
})->with([
    'non-array games list' => 'invalid',
    'missing game name'    => [['appid' => 10]],
]);

it('uses configured DTOs and records users when faked', function (): void {
    $user = User::factory()->make();
    $expectedGames = [new SteamGameDto(10, 'Counter-Strike')];
    Http::preventStrayRequests();
    $fake = Steam::fake($expectedGames);

    $games = Steam::getUserGames($user);

    expect($games)->toBe($expectedGames);
    expect($fake->requestedUsers)->toBe([$user]);
    expect(Steam::isFake())->toBeTrue();
});
