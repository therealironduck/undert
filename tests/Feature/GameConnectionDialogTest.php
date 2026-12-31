<?php

use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('a player asks a Steam friend and can withdraw the request', function (): void {
    [$player, $friend] = User::factory()->count(2)->sequence(['name' => 'Player One'], ['name' => 'Player Two'])->create();
    $game = SteamGame::factory()->create(['name' => 'Shared Game']);
    $game->users()->attach([$player->id, $friend->id]);
    Steam::fake()->friendSteamIds = [$friend->steam_id];

    $dialog = Livewire::actingAs($player)->test('game-connection-dialog')
        ->assertSee('Loading…')
        ->call('open', $game->id)
        ->assertSeeInOrder(['Shared Game', 'Player Two', 'Ask'])
        ->call('ask', $friend->id)
        ->assertHasNoErrors()
        ->assertDispatched('game-connection-changed')
        ->assertSee('Waiting for an answer');

    $request = GameConnection::query()->sole();
    expect($request->recipient_id)->toBe($friend->id);

    $dialog->call('remove', $request->id)
        ->assertDontSee('Waiting for an answer')
        ->assertSee('Ask');
    expect(GameConnection::query()->count())->toBe(0);
});

test('the dialog does not open for a game the player does not own', function (): void {
    $game = SteamGame::factory()->create();

    Livewire::actingAs(User::factory()->create())->test('game-connection-dialog')
        ->call('open', $game->id)
        ->assertNotFound();
});

test('a friend who is already connected in this game cannot be asked', function (): void {
    [$player, $friend] = User::factory()->count(2)->create();
    $game = SteamGame::factory()->create();
    $game->users()->attach([$player->id, $friend->id]);
    GameConnection::factory()->for($game)->for($friend, 'recipient')->accepted()->create();
    Steam::fake()->friendSteamIds = [$friend->steam_id];

    Livewire::actingAs($player)->test('game-connection-dialog')
        ->call('open', $game->id)
        ->assertSee('Already connected')
        ->call('ask', $friend->id)
        ->assertHasErrors('connection')
        ->assertSee('This player can no longer be asked for this game.');
});

test('the dialog explains why no friends can be asked', function (?array $friendSteamIds, string $message): void {
    $player = User::factory()->create();
    $game = SteamGame::factory()->create();
    $player->steamGames()->attach($game);
    Steam::fake()->friendSteamIds = $friendSteamIds;

    Livewire::actingAs($player)->test('game-connection-dialog')
        ->call('open', $game->id)
        ->assertSee($message);
})->with([
    'private friends list' => [null, 'Steam does not share your friends list.'],
    'no matching friends'  => [[], 'None of your Steam friends on Undert have this game'],
]);

test('a Steam failure is reported and can be retried', function (): void {
    Exceptions::fake();
    [$player, $friend] = User::factory()->count(2)->create();
    $game = SteamGame::factory()->create();
    $game->users()->attach([$player->id, $friend->id]);
    Steam::shouldReceive('getFriendSteamIds')->andThrow(new ConnectionException('Steam is down'));

    $dialog = Livewire::actingAs($player)->test('game-connection-dialog')
        ->call('open', $game->id)
        ->assertSee('Your friends could not be loaded from Steam.')
        ->call('ask', $friend->id)
        ->assertSee('Your friends could not be loaded from Steam.');
    Steam::fake()->friendSteamIds = [$friend->steam_id];

    $dialog->call('reloadFriends')
        ->assertSee($friend->name)
        ->assertDontSee('could not be loaded');
    Exceptions::assertReported(ConnectionException::class);
    expect(GameConnection::query()->count())->toBe(0);
});

test('a received request can be accepted in the dialog', function (): void {
    $player = User::factory()->create();
    $request = GameConnection::factory()->for($player, 'recipient')->create();
    $request->steamGame->users()->attach([$player->id, $request->requester_id]);
    Steam::fake()->friendSteamIds = [$request->requester->steam_id];

    Livewire::actingAs($player)->test('game-connection-dialog')
        ->call('open', $request->steam_game_id)
        ->assertSee('Wants to play with you')
        ->assertDontSee('Steam friends who have this game')
        ->call('accept', $request->id)
        ->assertHasNoErrors()
        ->assertNotDispatched('open-focus-swap')
        ->assertSee('Connected since')
        ->assertSeeInOrder(['You', 'In focus'])
        ->call('accept', $request->id)
        ->assertSee('This request is no longer open.');

    expect($request->refresh()->accepted_at)->not->toBeNull();
});

test('accepting in the dialog with full focus slots asks which game to replace', function (): void {
    $player = User::factory()->create();
    $request = GameConnection::factory()->for($player, 'recipient')->create();
    $player->steamGames()->attach(SteamGame::factory()->count(3)->create(), ['focused_at' => now()]);
    $player->steamGames()->attach($request->steam_game_id);
    Steam::fake();

    Livewire::actingAs($player)->test('game-connection-dialog')
        ->call('open', $request->steam_game_id)
        ->call('accept', $request->id)
        ->assertHasNoErrors()
        ->assertDispatched('open-focus-swap', gameId: $request->steam_game_id);

    expect($request->refresh()->accepted_at)->not->toBeNull();
    expect($player->steamGames()->findOrFail($request->steam_game_id)->pivot->focused_at)->toBeNull();
});

test('a connected game shows the partner and disconnects after a confirmation', function (): void {
    [$player, $partner] = User::factory()->count(2)->sequence(
        ['name' => 'Player One'],
        ['name' => 'Player <b>Two</b>', 'profile_url' => 'https://steamcommunity.example/two', 'avatar' => 'https://example.test/two.jpg'],
    )->create();
    $game = SteamGame::factory()->create();
    $player->steamGames()->attach($game, ['focused_at' => now()]);
    $partner->steamGames()->attach($game);
    GameConnection::factory()->for($game)->for($partner, 'requester')->for($player, 'recipient')->create(['accepted_at' => '2026-12-24 12:00:00']);
    Steam::fake();

    $dialog = Livewire::actingAs($player)->test('game-connection-dialog')
        ->call('open', $game->id)
        ->assertSee('Player <b>Two</b>')
        ->assertDontSee('Player <b>Two</b>', false)
        ->assertSee($partner->avatarUrl())
        ->assertSee('Connected since 24 December 2026')
        ->assertSeeInOrder(['You', 'In focus', 'Not in focus', 'once you both have this game in focus'])
        ->assertSee('https://steamcommunity.example/two')
        ->call('confirmDisconnect')
        ->assertSee('Your shared achievement is removed');
    expect(GameConnection::query()->count())->toBe(1);

    $dialog->call('remove', GameConnection::query()->sole()->id)
        ->assertDontSee('Connected since')
        ->assertDispatched('game-connection-changed');
    expect(GameConnection::query()->count())->toBe(0);
});

test('the navigation counts open requests until they are answered', function (): void {
    $player = User::factory()->create();
    GameConnection::factory()->count(2)->for($player, 'recipient')->create();
    GameConnection::factory()->for($player, 'recipient')->accepted()->create();
    GameConnection::factory()->for($player, 'requester')->create();
    actingAs($player);

    get(route('profile.edit'))->assertOk()->assertSeeText('2 requests to play together');

    $count = Livewire::test('connection-request-count')->assertSeeText('2 requests to play together');
    GameConnection::query()->delete();
    $count->dispatch("echo-private:App.Models.User.{$player->id},GameConnectionChanged")
        ->assertDontSeeText('to play together');
});
