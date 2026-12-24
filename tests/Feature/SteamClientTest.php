<?php

use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
use App\Steam\SteamAchievementDto;
use App\Steam\SteamGameDto;
use App\Steam\SteamPlayerAchievementDto;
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

it('resolves a hashed main capsule URL from Steam store assets', function (): void {
    config()->set('services.steam.client_secret', 'test-api-key');
    $game = SteamGame::factory()->make(['app_id' => 10]);
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/IStoreBrowseService/GetItems/v1*' => Http::response([
            'response' => ['store_items' => [[
                'appid'  => 10,
                'assets' => [
                    'asset_url_format' => 'steam/apps/10/${FILENAME}?t=123',
                    'main_capsule'     => str_repeat('a', 40).'/capsule_616x353.jpg',
                ],
            ]]],
        ], 200, ['x-eresult' => '1']),
    ]);

    $landscapeImage = Steam::getGameLandscapeImage($game);

    expect($landscapeImage)->toBe('https://shared.fastly.steamstatic.com/store_item_assets/steam/apps/10/'.str_repeat('a', 40).'/capsule_616x353.jpg?t=123');
    Http::assertSent(function (Request $request): bool {
        parse_str(parse_url($request->url(), PHP_URL_QUERY) ?: '', $query);

        return $request->method() === 'GET'
            && parse_url($request->url(), PHP_URL_PATH) === '/IStoreBrowseService/GetItems/v1'
            && $query['key'] === 'test-api-key'
            && json_decode($query['input_json'], true) === [
                'ids'          => [['appid' => 10]],
                'context'      => ['language' => 'english', 'country_code' => 'US', 'steam_realm' => 1],
                'data_request' => ['include_assets' => true],
            ];
    });
});

it('returns no landscape image when Steam has no main capsule', function (): void {
    $game = SteamGame::factory()->make(['app_id' => 10]);
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/IStoreBrowseService/GetItems/v1*' => Http::response([
            'response' => ['store_items' => [['appid' => 10, 'assets' => ['asset_url_format' => 'steam/apps/10/${FILENAME}']]]],
        ]),
    ]);

    expect(Steam::getGameLandscapeImage($game))->toBeNull();
});

it('rejects a Steam store error returned with HTTP 200', function (): void {
    $game = SteamGame::factory()->make(['app_id' => 10]);
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/IStoreBrowseService/GetItems/v1*' => Http::response(['response' => []], 200, ['x-eresult' => '8']),
    ]);

    expect(fn (): ?string => Steam::getGameLandscapeImage($game))
        ->toThrow(UnexpectedValueException::class, 'Steam rejected the store items request.');
});

it('rejects invalid Steam landscape image paths', function (): void {
    $game = SteamGame::factory()->make(['app_id' => 10]);
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/IStoreBrowseService/GetItems/v1*' => Http::response([
            'response' => ['store_items' => [[
                'appid'  => 10,
                'assets' => [
                    'asset_url_format' => 'https://example.test/${FILENAME}',
                    'main_capsule'     => 'capsule_616x353.jpg',
                ],
            ]]],
        ]),
    ]);

    expect(Steam::getGameLandscapeImage($game))->toBeNull();
});

it('returns player achievements with unlock times from Steam', function (): void {
    config()->set('services.steam.client_secret', 'test-api-key');
    $user = User::factory()->make(['steam_id' => '76561198063384779']);
    $game = SteamGame::factory()->make(['app_id' => 1868140]);
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetPlayerAchievements/v1*' => Http::response([
            'playerstats' => [
                'success'      => true,
                'achievements' => [
                    ['apiname' => 'Achievement_14130001', 'achieved' => 1, 'unlocktime' => 1788704674],
                    ['apiname' => 'Achievement_14130002', 'achieved' => 0, 'unlocktime' => 0],
                ],
            ],
        ]),
    ]);

    $achievements = Steam::getPlayerAchievements($user, $game);

    expect($achievements)->toEqual([
        new SteamPlayerAchievementDto('Achievement_14130001', true, 1788704674),
        new SteamPlayerAchievementDto('Achievement_14130002', false, 0),
    ]);
    Http::assertSent(function (Request $request): bool {
        parse_str(parse_url($request->url(), PHP_URL_QUERY) ?: '', $query);

        return $request->method() === 'GET'
            && parse_url($request->url(), PHP_URL_PATH) === '/ISteamUserStats/GetPlayerAchievements/v1'
            && $query === ['key' => 'test-api-key', 'steamid' => '76561198063384779', 'appid' => '1868140'];
    });
});

it('rejects invalid player unlock times', function (): void {
    $user = User::factory()->make();
    $game = SteamGame::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetPlayerAchievements/v1*' => Http::response([
            'playerstats' => [
                'success'      => true,
                'achievements' => [['apiname' => 'ONE', 'achieved' => 1, 'unlocktime' => 'yesterday']],
            ],
        ]),
    ]);

    expect(fn (): ?array => Steam::getPlayerAchievements($user, $game))
        ->toThrow(UnexpectedValueException::class, 'Steam returned invalid achievement data.');
});

it('returns game achievements from the Steam schema', function (): void {
    config()->set('services.steam.client_secret', 'test-api-key');
    $game = SteamGame::factory()->make(['app_id' => 1868140]);
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetSchemaForGame/v2*' => Http::response([
            'game' => ['availableGameStats' => ['achievements' => [
                [
                    'name'        => 'FIRST_WIN',
                    'displayName' => 'First Win',
                    'hidden'      => 0,
                    'description' => 'Win once',
                    'icon'        => 'https://example.com/icon.png',
                    'icongray'    => 'https://example.com/icon-gray.png',
                ],
                [
                    'name'     => 'SECRET',
                    'hidden'   => 1,
                    'icon'     => 'https://example.com/secret.png',
                    'icongray' => 'https://example.com/secret-gray.png',
                ],
            ]]],
        ]),
    ]);

    $achievements = Steam::getGameAchievements($game);

    expect($achievements)->toEqual([
        new SteamAchievementDto('FIRST_WIN', 'First Win', false, 'Win once', 'https://example.com/icon.png', 'https://example.com/icon-gray.png'),
        new SteamAchievementDto('SECRET', 'SECRET', true, null, 'https://example.com/secret.png', 'https://example.com/secret-gray.png'),
    ]);
    Http::assertSent(function (Request $request): bool {
        parse_str(parse_url($request->url(), PHP_URL_QUERY) ?: '', $query);

        return $request->method() === 'GET'
            && parse_url($request->url(), PHP_URL_PATH) === '/ISteamUserStats/GetSchemaForGame/v2'
            && $query === ['key' => 'test-api-key', 'appid' => '1868140'];
    });
});

it('returns no schema when Steam omits game achievements', function (): void {
    $game = SteamGame::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetSchemaForGame/v2*' => Http::response(['game' => []]),
    ]);

    expect(Steam::getGameAchievements($game))->toBeNull();
});

it('returns an empty game achievement list when Steam explicitly reports one', function (): void {
    $game = SteamGame::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetSchemaForGame/v2*' => Http::response([
            'game' => ['availableGameStats' => ['achievements' => []]],
        ]),
    ]);

    expect(Steam::getGameAchievements($game))->toBe([]);
});

it('rejects malformed game achievement schema entries', function (mixed $achievements): void {
    $game = SteamGame::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetSchemaForGame/v2*' => Http::response([
            'game' => ['availableGameStats' => ['achievements' => $achievements]],
        ]),
    ]);

    expect(fn (): ?array => Steam::getGameAchievements($game))->toThrow(UnexpectedValueException::class);
})->with([
    'invalid list'  => 'invalid',
    'missing name'  => [['hidden' => 0, 'icon' => 'icon', 'icongray' => 'gray']],
    'missing icon'  => [['name' => 'A', 'hidden' => 0, 'icongray' => 'gray']],
    'duplicate ids' => [
        ['name' => 'A', 'hidden' => 0, 'icon' => 'icon', 'icongray' => 'gray'],
        ['name' => 'A', 'hidden' => 0, 'icon' => 'icon', 'icongray' => 'gray'],
    ],
]);

it('throws when the Steam schema request fails', function (): void {
    $game = SteamGame::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetSchemaForGame/v2*' => Http::response([], 500),
    ]);

    expect(fn (): ?array => Steam::getGameAchievements($game))->toThrow(RequestException::class);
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

    expect(Steam::getPlayerAchievements($user, $game))->toBeNull();
});

it('returns unavailable progress for a Steam achievement error', function (int $status): void {
    $user = User::factory()->make();
    $game = SteamGame::factory()->make();
    Http::preventStrayRequests();
    Http::fake([
        'api.steampowered.com/ISteamUserStats/GetPlayerAchievements/v1*' => Http::response([], $status),
    ]);

    expect(Steam::getPlayerAchievements($user, $game))->toBeNull();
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

    expect(Steam::getPlayerAchievements($user, $game))->toBeNull();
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

    expect(fn (): ?array => Steam::getPlayerAchievements($user, $game))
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
