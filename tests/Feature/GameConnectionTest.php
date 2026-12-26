<?php

use App\Events\GameConnectionChanged;
use App\Models\Achievement;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @return array{SteamGame, User, User} */
function playersWithGame(): array
{
    $game = SteamGame::factory()->create();
    [$player, $friend] = User::factory()->count(2)->create();
    $game->users()->attach([$player->id, $friend->id], ['focused_at' => now(), 'achievements_fetched_at' => now()]);

    return [$game, $player, $friend];
}

function assertPlayersWereTold(SteamGame $game, User ...$players): void
{
    Event::assertDispatched(fn (GameConnectionChanged $event): bool => $event->gameId === $game->id
        && collect(array_column($event->broadcastOn(), 'name'))->sort()->values()->all()
            === collect($players)->map(fn (User $player): string => 'private-App.Models.User.'.$player->id)->sort()->values()->all());
}

it('lists only Steam friends on Undert who have the game', function (): void {
    [$game, $player, $friend] = playersWithGame();
    $friendWithoutGame = User::factory()->create();
    $stranger = User::factory()->create();
    $stranger->steamGames()->attach($game);
    Steam::fake()->friendSteamIds = [$friend->steam_id, $friendWithoutGame->steam_id, $player->steam_id];

    expect($player->steamFriendsWithGame($game->id)->modelKeys())->toBe([$friend->id]);
});

it('asks Steam again for a private friends list but remembers a public one', function (): void {
    [$game, $player, $friend] = playersWithGame();
    $steam = Steam::fake();
    $steam->friendSteamIds = null;

    expect($player->steamFriendsWithGame($game->id))->toBeNull();

    $steam->friendSteamIds = [$friend->steam_id];
    expect($player->steamFriendsWithGame($game->id))->toHaveCount(1);

    $steam->friendSteamIds = [];
    expect($player->steamFriendsWithGame($game->id))->toHaveCount(1);
});

it('sends a request that stays pending and tells both players', function (): void {
    [$game, $player, $friend] = playersWithGame();
    Steam::fake()->friendSteamIds = [$friend->steam_id];
    Event::fake([GameConnectionChanged::class]);

    expect($player->requestGameConnection($game->id, $friend->id))->toBeTrue();

    $connection = GameConnection::query()->sole();
    expect($connection->only(['steam_game_id', 'requester_id', 'recipient_id', 'accepted_at']))
        ->toBe(['steam_game_id' => $game->id, 'requester_id' => $player->id, 'recipient_id' => $friend->id, 'accepted_at' => null]);
    assertPlayersWereTold($game, $player, $friend);
});

it('rejects requests to players who cannot be asked', function (Closure $arrange): void {
    [$game, $player, $friend] = playersWithGame();
    $steam = Steam::fake();
    $steam->friendSteamIds = [$friend->steam_id];
    $arrange($game, $player, $friend, $steam);

    expect(fn (): bool => $player->requestGameConnection($game->id, $friend->id))->toThrow(NotFoundHttpException::class);

    expect(GameConnection::query()->count())->toBe(0);
})->with([
    'not a Steam friend'      => fn ($game, $player, $friend, $steam) => $steam->friendSteamIds = [],
    'private friends list'    => fn ($game, $player, $friend, $steam) => $steam->friendSteamIds = null,
    'friend without the game' => fn ($game, $player, $friend) => $friend->steamGames()->detach(),
    'player without the game' => fn ($game, $player) => $player->steamGames()->detach(),
]);

it('refuses a request when a player is already taken for that game', function (Closure $existingPlayers, bool $isAccepted): void {
    [$game, $player, $friend] = playersWithGame();
    $other = User::factory()->create();
    Steam::fake()->friendSteamIds = [$friend->steam_id];
    [$requester, $recipient] = $existingPlayers($player, $friend, $other);
    GameConnection::factory()->for($game)->for($requester, 'requester')->for($recipient, 'recipient')
        ->create(['accepted_at' => $isAccepted ? now() : null]);

    expect($player->requestGameConnection($game->id, $friend->id))->toBeFalse();

    expect(GameConnection::query()->count())->toBe(1);
})->with([
    'player is connected'             => [fn ($player, $friend, $other) => [$other, $player], true],
    'friend is connected'             => [fn ($player, $friend, $other) => [$friend, $other], true],
    'player waits for another answer' => [fn ($player, $friend, $other) => [$player, $other], false],
]);

it('allows a different partner in another game', function (): void {
    [$game, $player, $friend] = playersWithGame();
    Steam::fake()->friendSteamIds = [$friend->steam_id];
    GameConnection::factory()->for($player, 'requester')->accepted()->create();

    expect($player->requestGameConnection($game->id, $friend->id))->toBeTrue();
});

it('connects two players who ask each other', function (): void {
    [$game, $player, $friend] = playersWithGame();
    Steam::fake()->friendSteamIds = [$friend->steam_id];
    $friendsRequest = GameConnection::factory()->for($game)->for($friend, 'requester')->for($player, 'recipient')->create();

    expect($player->requestGameConnection($game->id, $friend->id))->toBeTrue();

    expect(GameConnection::query()->sole()->is($friendsRequest))->toBeTrue();
    expect($friendsRequest->refresh()->accepted_at)->not->toBeNull();
});

it('accepts a request and drops every other open request of both players for that game', function (): void {
    [$game, $player, $friend] = playersWithGame();
    [$other, $another] = User::factory()->count(2)->create();
    $request = GameConnection::factory()->for($game)->for($friend, 'requester')->for($player, 'recipient')->create();
    GameConnection::factory()->for($game)->for($other, 'requester')->for($player, 'recipient')->create();
    GameConnection::factory()->for($game)->for($another, 'requester')->for($friend, 'recipient')->create();
    $unrelated = GameConnection::factory()->for($game)->for($other, 'requester')->for($another, 'recipient')->create();
    $otherGame = GameConnection::factory()->for($other, 'requester')->for($player, 'recipient')->create();
    Event::fake([GameConnectionChanged::class]);

    expect($player->acceptGameConnection($request->id))->toBeTrue();

    expect($request->refresh()->accepted_at)->not->toBeNull();
    expect(GameConnection::query()->pluck('id')->all())->toEqualCanonicalizing([$request->id, $unrelated->id, $otherGame->id]);
    assertPlayersWereTold($game, $player, $friend);
    assertPlayersWereTold($game, $player, $other);
    assertPlayersWereTold($game, $friend, $another);
});

it('lets only the recipient accept an open request', function (): void {
    $request = GameConnection::factory()->create();

    expect($request->requester->acceptGameConnection($request->id))->toBeFalse();
    expect(User::factory()->create()->acceptGameConnection($request->id))->toBeFalse();

    expect($request->refresh()->accepted_at)->toBeNull();
});

it('lets either player end a connection and tells both', function (string $role): void {
    $connection = GameConnection::factory()->accepted()->create();
    Event::fake([GameConnectionChanged::class]);

    $connection->{$role}->removeGameConnection($connection->id);

    expect(GameConnection::query()->count())->toBe(0);
    assertPlayersWereTold($connection->steamGame, $connection->requester, $connection->recipient);
})->with(['requester', 'recipient']);

it('does not let other players end a connection', function (): void {
    $connection = GameConnection::factory()->accepted()->create();
    Event::fake([GameConnectionChanged::class]);

    User::factory()->create()->removeGameConnection($connection->id);

    expect($connection->fresh())->not->toBeNull();
    Event::assertNotDispatched(GameConnectionChanged::class);
});

it('rolls only achievements that at least one player is missing', function (): void {
    [$game, $player, $friend] = playersWithGame();
    [$both, $onlyPlayer, $onlyFriend, $neither] = Achievement::factory()->for($game)->count(4)
        ->sequence(['name' => 'BOTH'], ['name' => 'PLAYER'], ['name' => 'FRIEND'], ['name' => 'NEITHER'])->create();
    $player->achievements()->attach([$both->id, $onlyPlayer->id], ['achieved' => true]);
    $player->achievements()->attach([$onlyFriend->id, $neither->id], ['achieved' => false]);
    $friend->achievements()->attach([$both->id, $onlyFriend->id], ['achieved' => true]);
    $friend->achievements()->attach([$onlyPlayer->id, $neither->id], ['achieved' => false]);
    User::factory()->create()->achievements()->attach([$onlyPlayer->id, $neither->id], ['achieved' => true]);
    $connection = GameConnection::factory()->for($game)->for($player, 'requester')->for($friend, 'recipient')->accepted()->create();

    expect($connection->remainingAchievements()->pluck('id')->all())
        ->toEqualCanonicalizing([$onlyPlayer->id, $onlyFriend->id, $neither->id]);

    foreach (range(1, 8) as $attempt) {
        $previous = $connection->focused_achievement_id;
        $connection->roll($previous);
        expect($connection->refresh()->focused_achievement_id)->toBeIn([$onlyPlayer->id, $onlyFriend->id, $neither->id])->not->toBe($previous);
    }
});

it('ignores a roll when the partner has already rolled', function (): void {
    [$game, $player, $friend] = playersWithGame();
    [$seen, $rolled, $third] = Achievement::factory()->for($game)->count(3)->sequence(['name' => 'A'], ['name' => 'B'], ['name' => 'C'])->create();
    foreach ([$player, $friend] as $user) {
        $user->achievements()->attach([$seen->id, $rolled->id, $third->id], ['achieved' => false]);
    }
    $connection = GameConnection::factory()->for($game)->for($player, 'requester')->for($friend, 'recipient')->accepted()
        ->create(['focused_achievement_id' => $rolled->id]);
    Event::fake([GameConnectionChanged::class]);

    $connection->roll($seen->id);

    expect($connection->refresh()->focused_achievement_id)->toBe($rolled->id);
    Event::assertNotDispatched(GameConnectionChanged::class);
});

it('does not roll while a player is not ready', function (array $pivot): void {
    [$game, $player, $friend] = playersWithGame();
    $achievement = Achievement::factory()->for($game)->create();
    $player->achievements()->attach($achievement, ['achieved' => false]);
    $friend->achievements()->attach($achievement, ['achieved' => false]);
    $friend->steamGames()->updateExistingPivot($game->id, $pivot);
    $connection = GameConnection::factory()->for($game)->for($player, 'requester')->for($friend, 'recipient')->accepted()->create();

    $connection->roll(null);

    expect($connection->refresh()->focused_achievement_id)->toBeNull();
})->with([
    'not in focus'  => [['focused_at' => null]],
    'still loading' => [['achievements_fetched_at' => null]],
]);

it('tells the partner when a connected game enters or leaves focus', function (): void {
    Queue::fake();
    [$game, $player, $friend] = playersWithGame();
    $swappedIn = SteamGame::factory()->create();
    $player->steamGames()->attach($swappedIn);
    GameConnection::factory()->for($game)->for($player, 'requester')->for($friend, 'recipient')->accepted()->create();
    GameConnection::factory()->for($swappedIn)->for($player, 'requester')->for($friend, 'recipient')->accepted()->create();
    Event::fake([GameConnectionChanged::class]);

    $player->focusGame($swappedIn->id, $game->id);

    assertPlayersWereTold($swappedIn, $player, $friend);
    assertPlayersWereTold($game, $player, $friend);
    Event::assertDispatchedTimes(GameConnectionChanged::class, 2);

    $player->unfocusGame($swappedIn->id);

    Event::assertDispatchedTimes(GameConnectionChanged::class, 3);
});

it('keeps the shared achievement when no other is left to roll', function (): void {
    [$game, $player, $friend] = playersWithGame();
    $last = Achievement::factory()->for($game)->create();
    $player->achievements()->attach($last, ['achieved' => true]);
    $friend->achievements()->attach($last, ['achieved' => false]);
    $connection = GameConnection::factory()->for($game)->for($player, 'requester')->for($friend, 'recipient')->accepted()
        ->create(['focused_achievement_id' => $last->id]);

    $connection->roll($last->id);

    expect($connection->refresh()->focused_achievement_id)->toBe($last->id);
});
