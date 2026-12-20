<?php

use App\Models\Achievement;
use App\Models\SteamGame;
use Illuminate\Database\QueryException;

it('belongs to a Steam game and appears in its achievements', function (): void {
    $game = SteamGame::factory()->create();
    $achievement = Achievement::factory()->for($game)->create([
        'display_name' => 'First Win',
        'name'         => 'FIRST_WIN',
        'hidden'       => true,
        'description'  => null,
        'icon'         => 'https://example.com/icon.png',
        'icon_gray'    => 'https://example.com/icon-gray.png',
    ]);

    expect($achievement->steamGame->is($game))->toBeTrue();
    expect($game->achievements->modelKeys())->toBe([$achievement->id]);
    expect($achievement->hidden)->toBeTrue();
    expect($achievement->description)->toBeNull();
});

it('allows the same achievement name in different games', function (): void {
    $first = Achievement::factory()->create(['name' => 'FIRST_WIN']);
    $second = Achievement::factory()->create(['name' => 'FIRST_WIN']);

    expect($first->steam_game_id)->not->toBe($second->steam_game_id);
    $this->assertModelExists($second);
});

it('rejects duplicate achievement names within a game', function (): void {
    $game = SteamGame::factory()->create();
    Achievement::factory()->for($game)->create(['name' => 'FIRST_WIN']);

    expect(fn () => Achievement::factory()->for($game)->create(['name' => 'FIRST_WIN']))
        ->toThrow(QueryException::class);
});
