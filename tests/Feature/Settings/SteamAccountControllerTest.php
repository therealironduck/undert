<?php

use App\Jobs\FetchUserSteamGames;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as TwoUser;
use SocialiteProviders\Steam\OpenIDValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;

it('sends the signed-in user to Steam to refetch account data', function (): void {
    $user = User::factory()->create();

    $response = actingAs($user)->post(route('profile.steam.redirect'));

    $response->assertRedirect();
    expect($response->headers->get('Location'))
        ->toContain('https://steamcommunity.com/openid/login')
        ->toContain(urlencode(route('profile.steam.callback')));
});

it('refreshes the attached Steam account after authentication', function (): void {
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

    actingAs($user)->get(route('profile.steam.callback'))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('status', 'Steam account refreshed. Your games are updating.');

    $user->refresh();
    expect($user->name)->toBe('New Name')
        ->and($user->avatar)->toBe('https://example.com/new-avatar.jpg')
        ->and($user->profile_url)->toBe('https://steamcommunity.com/profiles/76561198000000001')
        ->and(User::count())->toBe(1);
    assertAuthenticatedAs($user);
    Queue::assertPushed(FetchUserSteamGames::class, 1);
});

it('keeps the attached account unchanged when a different Steam account signs in', function (): void {
    $user = User::factory()->create([
        'steam_id' => '76561198000000001',
        'name'     => 'Original Name',
    ]);
    Queue::fake([FetchUserSteamGames::class]);
    Socialite::fake('steam', TwoUser::fake([
        'id'         => '76561198000000002',
        'nickname'   => 'Other Player',
        'avatar'     => 'https://example.com/other-avatar.jpg',
        'profileurl' => 'https://steamcommunity.com/profiles/76561198000000002',
    ]));

    actingAs($user)->get(route('profile.steam.callback'))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('error', 'That Steam account does not match your attached account.');

    expect($user->fresh()->name)->toBe('Original Name')
        ->and(User::count())->toBe(1);
    assertAuthenticatedAs($user);
    Queue::assertNotPushed(FetchUserSteamGames::class);
});

it('keeps the attached account unchanged when Steam validation fails', function (): void {
    $user = User::factory()->create(['name' => 'Original Name']);
    Queue::fake([FetchUserSteamGames::class]);
    Socialite::fake('steam', fn () => throw new OpenIDValidationException('Replayed openid.response_nonce'));

    actingAs($user)->get(route('profile.steam.callback'))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('error', 'Steam could not confirm your sign-in. Please try again.');

    expect($user->fresh()->name)->toBe('Original Name');
    assertAuthenticatedAs($user);
    Queue::assertNotPushed(FetchUserSteamGames::class);
});

it('requires authentication for both Steam refresh endpoints', function (string $routeName, string $method): void {
    Socialite::fake('steam');

    $this->{$method}(route($routeName))->assertRedirect(route('login'));
})->with([
    'redirect' => ['profile.steam.redirect', 'post'],
    'callback' => ['profile.steam.callback', 'get'],
]);
