<?php

declare(strict_types=1);

use App\Models\User;

it('lists admin names and Steam IDs without listing other users', function () {
    User::factory()->create(['name' => 'Regular User', 'steam_id' => 76561198000000001]);
    User::factory()->create(['name' => 'Admin User', 'steam_id' => 76561198000000002, 'is_admin' => true]);

    $this->artisan('app:admin:list')
        ->expectsPromptsIntro('Admin users')
        ->expectsPromptsTable(['Name', 'Steam ID'], [['Admin User', '76561198000000002']])
        ->assertSuccessful();
});

it('reports when there are no admins to list', function () {
    $this->artisan('app:admin:list')
        ->expectsPromptsIntro('Admin users')
        ->expectsPromptsInfo('There are no admin users.')
        ->assertSuccessful();
});

it('searches by name and grants admin access to the chosen user', function () {
    $firstUser = User::factory()->create(['name' => 'Alex', 'steam_id' => 76561198000000001]);
    $chosenUser = User::factory()->create(['name' => 'Alex', 'steam_id' => 76561198000000002]);
    $otherUser = User::factory()->create(['name' => 'Morgan', 'steam_id' => 76561198000000003]);
    $existingAdmin = User::factory()->create(['name' => 'Alex', 'steam_id' => 76561198000000004, 'is_admin' => true]);

    $this->artisan('app:admin:add')
        ->expectsPromptsIntro('Add an admin')
        ->expectsSearch('Search users by name', (string) $chosenUser->id, 'lex', [
            $firstUser->id  => 'Alex (76561198000000001)',
            $chosenUser->id => 'Alex (76561198000000002)',
        ])
        ->expectsPromptsOutro('Alex is now an admin.')
        ->assertSuccessful();

    $this->assertDatabaseHas('users', ['id' => $chosenUser->id, 'is_admin' => true]);
    $this->assertDatabaseHas('users', ['id' => $firstUser->id, 'is_admin' => false]);
    $this->assertDatabaseHas('users', ['id' => $otherUser->id, 'is_admin' => false]);
    $this->assertDatabaseHas('users', ['id' => $existingAdmin->id, 'is_admin' => true]);
});

it('reports when every user is already an admin', function () {
    $user = User::factory()->create(['name' => 'Morgan', 'is_admin' => true]);

    $this->artisan('app:admin:add')
        ->expectsPromptsIntro('Add an admin')
        ->expectsPromptsWarning('There are no non-admin users to add.')
        ->assertFailed();

    $this->assertDatabaseHas('users', ['id' => $user->id, 'is_admin' => true]);
});

it('revokes admin access only from the chosen admin', function () {
    $chosenAdmin = User::factory()->create(['name' => 'Alex', 'steam_id' => 76561198000000001, 'is_admin' => true]);
    $otherAdmin = User::factory()->create(['name' => 'Morgan', 'steam_id' => 76561198000000002, 'is_admin' => true]);
    User::factory()->create(['name' => 'Regular User', 'steam_id' => 76561198000000003]);

    $this->artisan('app:admin:remove')
        ->expectsPromptsIntro('Remove an admin')
        ->expectsChoice('Choose an admin to remove', (string) $chosenAdmin->id, [
            $chosenAdmin->id => 'Alex (76561198000000001)',
            $otherAdmin->id  => 'Morgan (76561198000000002)',
        ])
        ->expectsPromptsOutro('Alex is no longer an admin.')
        ->assertSuccessful();

    $this->assertDatabaseHas('users', ['id' => $chosenAdmin->id, 'is_admin' => false]);
    $this->assertDatabaseHas('users', ['id' => $otherAdmin->id, 'is_admin' => true]);
});

it('reports when there are no admins to remove', function () {
    $this->artisan('app:admin:remove')
        ->expectsPromptsIntro('Remove an admin')
        ->expectsPromptsInfo('There are no admin users.')
        ->assertSuccessful();
});
