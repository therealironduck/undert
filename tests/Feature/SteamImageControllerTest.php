<?php

use App\Models\Achievement;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\SteamImageCache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;

function gifImage(): string
{
    return base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
}

beforeEach(function (): void {
    Storage::fake('local');
    Http::preventStrayRequests();
});

it('serves each kind of Steam image from its own link', function (Closure $link, string $path, string $steamUrl): void {
    Http::fake([$steamUrl => Http::response(gifImage())]);
    $url = $link();

    $response = get($url);

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/gif')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect(parse_url($url, PHP_URL_PATH))->toMatch($path)
        ->and($response->baseResponse->getFile()->getContent())->toBe(gifImage())
        ->and($response->headers->getCacheControlDirective('max-age'))->toBe('2592000')
        ->and($response->headers->getCookies())->toBe([]);
})->with([
    'user avatar' => [
        fn (): string => User::factory()->create(['steam_id' => '76561198000000001', 'avatar' => 'https://avatars.steamstatic.com/a_medium.jpg'])->avatarUrl(),
        '~^/images/user/76561198000000001$~',
        'https://avatars.steamstatic.com/a_medium.jpg',
    ],
    'game cover' => [
        fn (): string => SteamGame::factory()->create(['app_id' => 620])->coverUrl(),
        '~^/images/games/cover/620$~',
        'https://shared.fastly.steamstatic.com/store_item_assets/steam/apps/620/library_600x900.jpg',
    ],
    'game landscape' => [
        fn (): string => SteamGame::factory()->create(['app_id' => 620, 'landscape_image' => 'https://shared.fastly.steamstatic.com/landscape.jpg?t=1'])->landscapeUrl(),
        '~^/images/games/landscape/620$~',
        'https://shared.fastly.steamstatic.com/landscape.jpg?t=1',
    ],
    'game icon' => [
        fn (): string => SteamGame::factory()->create(['app_id' => 620, 'image' => 'https://media.steampowered.com/icon.jpg'])->iconUrl(),
        '~^/images/games/icon/620$~',
        'https://media.steampowered.com/icon.jpg',
    ],
    'unlocked achievement' => [
        fn (): string => Achievement::factory()->create(['icon' => 'https://shared.fastly.steamstatic.com/unlocked.jpg'])->iconUrl(true),
        '~^/images/achievements/unlocked/\d+$~',
        'https://shared.fastly.steamstatic.com/unlocked.jpg',
    ],
    'locked achievement' => [
        fn (): string => Achievement::factory()->create(['icon_gray' => 'https://shared.fastly.steamstatic.com/locked.jpg'])->iconUrl(false),
        '~^/images/achievements/locked/\d+$~',
        'https://shared.fastly.steamstatic.com/locked.jpg',
    ],
]);

it('refuses links the app did not sign, whether or not the user exists', function (): void {
    User::factory()->create(['steam_id' => '76561198000000001', 'avatar' => 'https://avatars.steamstatic.com/a.jpg']);

    get('/images/user/76561198000000001')->assertForbidden();
    get('/images/user/76561198000000002')->assertForbidden();
});

it('asks Steam only once for the same image', function (): void {
    Http::fake(['shared.fastly.steamstatic.com/*' => Http::response(gifImage())]);
    $url = SteamGame::factory()->create()->coverUrl();

    get($url)->assertOk();
    get($url)->assertOk();

    Http::assertSentCount(1);
});

it('remembers for a day that Steam does not have an image', function (): void {
    Http::fake(['shared.fastly.steamstatic.com/*' => Http::response('', 404)]);
    $url = SteamGame::factory()->create()->coverUrl();

    get($url)->assertNotFound();
    get($url)->assertNotFound();
    Http::assertSentCount(1);

    travel(25)->hours();
    get($url)->assertNotFound();
    Http::assertSentCount(2);
});

it('returns 502 without keeping anything when Steam does not deliver an image', function (Closure $steamResponse): void {
    Http::fake(['shared.fastly.steamstatic.com/*' => $steamResponse]);
    $url = SteamGame::factory()->create()->coverUrl();

    $response = get($url);

    $response->assertStatus(502);
    expect($response->headers->hasCacheControlDirective('no-store'))->toBeTrue()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'server error' => [fn () => Http::response('', 500)],
    'timeout'      => [fn () => Http::failedConnection()],
    'HTML page'    => [fn () => Http::response('<html><script>alert(1)</script></html>', 200, ['Content-Type' => 'image/jpeg'])],
    'redirect'     => [fn () => Http::response('', 302, ['Location' => 'http://169.254.169.254/'])],
]);

it('never requests an address outside of Steam', function (string $avatar): void {
    Http::fake();

    get(User::factory()->create(['avatar' => $avatar])->avatarUrl())->assertNotFound();

    Http::assertNothingSent();
})->with([
    'https://example.com/a.jpg',
    'https://steamstatic.com.example.com/a.jpg',
    'https://evilsteamstatic.com/a.jpg',
    'https://avatars.steamstatic.com@example.com/a.jpg',
    'http://avatars.steamstatic.com/a.jpg',
]);

it('links to a new address when the Steam image changes', function (): void {
    $user = User::factory()->create(['avatar' => 'https://avatars.steamstatic.com/old.jpg']);
    $oldUrl = $user->avatarUrl();

    $user->update(['avatar' => 'https://avatars.steamstatic.com/new.jpg']);

    expect($user->avatarUrl())->not->toBe($oldUrl);
});

it('prunes images after 30 days', function (): void {
    Http::fake(['shared.fastly.steamstatic.com/*' => Http::response(gifImage())]);
    get(SteamGame::factory()->create()->coverUrl())->assertOk();

    app(SteamImageCache::class)->prune();
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);

    travel(31)->days();
    app(SteamImageCache::class)->prune();
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('removes the stored avatar when the account is deleted', function (): void {
    Http::fake(['avatars.steamstatic.com/*' => Http::response(gifImage())]);
    $user = User::factory()->create(['avatar' => 'https://avatars.steamstatic.com/a.jpg']);
    get($user->avatarUrl())->assertOk();

    actingAs($user)->delete(route('profile.destroy'))->assertRedirect(route('home'));

    expect(Storage::disk('local')->allFiles())->toBe([]);
});
