<?php

use App\Jobs\FetchUserSteamGames;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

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

it('lets local guests choose which user to sign in as', function (): void {
    app()->instance('env', 'local');
    $users = User::factory()->count(2)->create();

    get(route('login'))
        ->assertOk()
        ->assertSee('Sign in as a user (local only)')
        ->assertSee(route('auth.local', $users[0]))
        ->assertSee(route('auth.local', $users[1]));
});

it('filters the local user picker by name', function (): void {
    app()->instance('env', 'local');
    User::factory()->create(['name' => 'Hacktier']);
    User::factory()->create(['name' => 'Ironduck']);

    Livewire::test('local-login')
        ->set('search', 'hack')
        ->assertSee('Hacktier')
        ->assertDontSee('Ironduck')
        ->set('search', 'nobody')
        ->assertSee('No matching users. Try a different search.');
});

it('does not serve the local user picker outside the local environment', function (): void {
    app()->instance('env', 'production');

    Livewire::test('local-login')->assertNotFound();
});

it('does not show the local user picker outside the local environment', function (): void {
    app()->instance('env', 'production');
    $user = User::factory()->create();

    get(route('login'))
        ->assertOk()
        ->assertDontSee('Sign in as a user (local only)')
        ->assertDontSee(route('auth.local', $user));
});

it('signs in as the selected user in the local environment', function (): void {
    app()->instance('env', 'local');
    User::factory()->create();
    $selectedUser = User::factory()->create();

    Queue::fake([FetchUserSteamGames::class]);

    get(route('auth.local', $selectedUser))->assertRedirect(route('dashboard'));

    assertAuthenticatedAs($selectedUser);
    Queue::assertPushed(FetchUserSteamGames::class, 1);
});

it('returns not found for local sign-in when the user does not exist', function (): void {
    app()->instance('env', 'local');

    get(route('auth.local', 1))->assertNotFound();

    assertGuest();
});

it('does not allow local sign-in outside the local environment', function (): void {
    app()->instance('env', 'production');
    $user = User::factory()->create();

    get(route('auth.local', $user))->assertNotFound();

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
