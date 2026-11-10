<?php

use App\Models\User;

test('profile page is displayed', function () {
    $user = User::factory()->create([
        'name'        => 'Steam Player',
        'steam_id'    => '76561198000000001',
        'profile_url' => 'https://steamcommunity.com/profiles/76561198000000001',
    ]);

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk()
        ->assertSee('<title>Settings · Undert</title>', false)
        ->assertSee('Attached Steam account')
        ->assertSee('Steam Player')
        ->assertSee('76561198000000001')
        ->assertSee('https://steamcommunity.com/profiles/76561198000000001')
        ->assertSee('Refetch Steam data')
        ->assertSee('Delete your account?');
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'));

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});
