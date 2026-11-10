<?php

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
                    ['appid' => 10, 'name' => 'Counter-Strike', 'playtime_forever' => 801],
                    ['appid' => 20, 'name' => 'Team Fortress Classic', 'playtime_forever' => 0],
                ],
            ],
        ]),
    ]);

    $games = Steam::getUserGames($user);

    expect($games)->toEqual([
        new SteamGameDto(10, 'Counter-Strike'),
        new SteamGameDto(20, 'Team Fortress Classic'),
    ]);

    Http::assertSent(function (Request $request): bool {
        parse_str(parse_url($request->url(), PHP_URL_QUERY) ?: '', $query);

        return $request->method() === 'GET'
            && parse_url($request->url(), PHP_URL_PATH) === '/IPlayerService/GetOwnedGames/v1'
            && $query === [
                'key'             => 'test-api-key',
                'steamid'         => '76561198000000001',
                'include_appinfo' => '1',
            ];
    });
});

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
