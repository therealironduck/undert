<?php

use App\Models\SteamGame;
use App\Models\User;

test('users and Steam games can each belong to many of the other', function () {
    $firstUser = User::factory()->create();
    $secondUser = User::factory()->create();
    $firstGame = SteamGame::factory()->create();
    $secondGame = SteamGame::factory()->create();

    $firstUser->steamGames()->attach([$firstGame->id, $secondGame->id]);
    $secondUser->steamGames()->attach($firstGame);

    expect($firstUser->steamGames()->pluck('steam_games.id')->all())
        ->toEqualCanonicalizing([$firstGame->id, $secondGame->id]);
    expect($firstGame->users()->pluck('users.id')->all())
        ->toEqualCanonicalizing([$firstUser->id, $secondUser->id]);
});
