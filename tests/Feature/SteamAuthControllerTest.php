<?php

use App\Jobs\FetchUserSteamGames;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as TwoUser;
use SocialiteProviders\Steam\OpenIDValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\followingRedirects;
use function Pest\Laravel\get;

it('redirects guests to Steam authentication', function (): void {
    Socialite::fake('steam');

    get(route('auth.redirect'))->assertRedirect('https://socialite.fake/steam/authorize');
});

it('creates and signs in a user from the Steam callback', function (): void {
    Queue::fake([FetchUserSteamGames::class]);
    Socialite::fake('steam', TwoUser::fake([
        'id'         => '76561198000000001',
        'nickname'   => 'Uru Puru',
        'avatar'     => 'https://example.com/avatar.jpg',
        'profileurl' => 'https://steamcommunity.com/profiles/76561198000000001',
    ]));

    get(route('auth.callback'))->assertRedirect('/dashboard');

    $user = User::whereSteamId('76561198000000001')->first();
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Uru Puru')
        ->and($user->avatar)->toBe('https://example.com/avatar.jpg')
        ->and($user->profile_url)->toBe('https://steamcommunity.com/profiles/76561198000000001');

    assertAuthenticatedAs($user);
    Queue::assertPushed(FetchUserSteamGames::class, 1);
});

it('updates and signs in a returning Steam user', function (): void {
    $user = User::factory()->create([
        'steam_id' => '76561198000000001',
        'name'     => 'Old Name',
    ]);
    Queue::fake([FetchUserSteamGames::class]);

    Socialite::fake('steam', TwoUser::fake([
        'id'         => '76561198000000001',
        'nickname'   => 'New Name',
        'avatar'     => 'https://example.com/new-avatar.jpg',
        'profileurl' => 'https://steamcommunity.com/profiles/76561198000000001',
    ]));

    get(route('auth.callback'))->assertRedirect('/dashboard');

    $user->refresh();

    expect($user->name)->toBe('New Name')
        ->and($user->avatar)->toBe('https://example.com/new-avatar.jpg')
        ->and($user->profile_url)->toBe('https://steamcommunity.com/profiles/76561198000000001')
        ->and(User::count())->toBe(1);

    assertAuthenticatedAs($user);
    Queue::assertPushed(FetchUserSteamGames::class, 1);
});

it('returns guests to the login page with an error when Steam validation fails', function (): void {
    Queue::fake([FetchUserSteamGames::class]);
    Socialite::fake('steam', fn () => throw new OpenIDValidationException('Replayed openid.response_nonce'));

    get(route('auth.callback'))->assertRedirect(route('login'));

    followingRedirects()->get(route('auth.callback'))
        ->assertOk()
        ->assertSee('Steam could not confirm your sign-in. Please try again.');

    assertGuest();
    expect(User::count())->toBe(0);
    Queue::assertNotPushed(FetchUserSteamGames::class);
});

it('does not report a failed Steam validation as an application error', function (): void {
    $log = Log::spy();
    Socialite::fake('steam', fn () => throw new OpenIDValidationException('Replayed openid.response_nonce'));

    get(route('auth.callback'));

    $log->shouldHaveReceived('warning')->once()
        ->with('Steam sign-in rejected.', ['reason' => 'Replayed openid.response_nonce']);
    $log->shouldNotHaveReceived('error');
});

it('redirects signed-in users away from Steam authentication routes', function (string $routeName): void {
    $user = User::factory()->create();

    actingAs($user)->get(route($routeName))->assertRedirect(route('dashboard'));

    assertAuthenticatedAs($user);
    expect(User::count())->toBe(1);
})->with([
    'redirect' => 'auth.redirect',
    'callback' => 'auth.callback',
]);
