<?php

use App\Models\User;

use function Pest\Laravel\actingAs;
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
