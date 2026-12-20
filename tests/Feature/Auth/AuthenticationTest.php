<?php

use App\Jobs\FetchUserSteamGames;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;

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

it('shows local guests a link to sign in as the first user', function (): void {
    app()->instance('env', 'local');

    get(route('login'))
        ->assertOk()
        ->assertSee('Sign in as first user (local only)')
        ->assertSee(route('auth.local'));
});

it('does not show the local sign-in link outside the local environment', function (): void {
    app()->instance('env', 'production');

    get(route('login'))
        ->assertOk()
        ->assertDontSee('Sign in as first user (local only)')
        ->assertDontSee(route('auth.local'));
});

it('signs in as the first user in the local environment', function (): void {
    app()->instance('env', 'local');
    $firstUser = User::factory()->create();
    User::factory()->create();

    Queue::fake([FetchUserSteamGames::class]);

    get(route('auth.local'))->assertRedirect(route('dashboard'));

    assertAuthenticatedAs($firstUser);
    Queue::assertPushed(FetchUserSteamGames::class);
});

it('returns not found for local sign-in when no user exists', function (): void {
    app()->instance('env', 'local');

    get(route('auth.local'))->assertNotFound();

    assertGuest();
});

it('does not allow local sign-in outside the local environment', function (): void {
    app()->instance('env', 'production');
    User::factory()->create();

    get(route('auth.local'))->assertNotFound();

    assertGuest();
});

it('redirects signed-in users away from the login page', function (): void {
    $user = User::factory()->create();

    actingAs($user)->get(route('login'))->assertRedirect(route('dashboard'));
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    assertGuest();
});
