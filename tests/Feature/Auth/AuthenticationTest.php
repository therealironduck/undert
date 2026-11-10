<?php

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as TwoUser;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;

it('redirects guests to Steam authentication', function (): void {
    Socialite::fake('steam');

    get(route('auth.redirect'))->assertRedirect('https://socialite.fake/steam/authorize');
});

it('redirects guests from the homepage to the login page', function (): void {
    get(route('home'))->assertRedirect(route('login'));
});

it('redirects signed-in users from the homepage to the dashboard', function (): void {
    $user = User::factory()->create();

    actingAs($user)->get(route('home'))->assertRedirect(route('dashboard'));
});

it('shows guests the Steam sign-in page', function (): void {
    get(route('login'))
        ->assertOk()
        ->assertSee('Sign in with Steam')
        ->assertSee(route('auth.redirect'));
});

it('redirects signed-in users away from the login page', function (): void {
    $user = User::factory()->create();

    actingAs($user)->get(route('login'))->assertRedirect(route('dashboard'));
});

it('allows users to sign in via Steam', function (): void {
    Socialite::fake('steam', TwoUser::fake([
        'id'         => '76561198000000001',
        'nickname'   => 'Uru Puru',
        'profileurl' => 'https://steamcommunity.com/profiles/76561198000000001',
    ]));

    get(route('auth.callback'))->assertRedirect('/dashboard');

    $user = User::whereSteamId('76561198000000001')->first();
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Uru Puru');

    assertAuthenticatedAs($user);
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

test('users can logout', function () {
    $user = User::factory()->create();

    $response = actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    assertGuest();
});
