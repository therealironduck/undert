<?php

use App\Models\Achievement;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * Two connected players with loaded progress in the same focused game.
 *
 * @return array{User, User, SteamGame}
 */
function comparablePlayers(): array
{
    [$player, $partner] = User::factory()->count(2)->sequence(['name' => 'Player One'], ['name' => 'Player Two'])->create();
    $game = SteamGame::factory()->create();
    $game->users()->attach([$player->id, $partner->id], ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    GameConnection::factory()->for($game)->for($player, 'requester')->for($partner, 'recipient')->accepted()->create();

    return [$player, $partner, $game];
}

test('connected players see which achievements only one of them, both or neither has', function (): void {
    [$player, $partner, $game] = comparablePlayers();
    [$theirs, $mine, $shared, $locked] = Achievement::factory()->for($game)->count(4)->sequence(
        ['name' => 'THEIRS', 'display_name' => 'Their Goal'],
        ['name' => 'MINE', 'display_name' => 'My Goal'],
        ['name' => 'SHARED', 'display_name' => 'Shared Goal'],
        ['name' => 'LOCKED', 'display_name' => 'Locked Goal'],
    )->create();
    $player->achievements()->attach([$mine->id, $shared->id], ['achieved' => true]);
    $player->achievements()->attach([$theirs->id, $locked->id], ['achieved' => false]);
    $partner->achievements()->attach($theirs, ['achieved' => true, 'unlock_time' => 1_700_000_000]);
    $partner->achievements()->attach($shared, ['achieved' => true]);
    $partner->achievements()->attach([$mine->id, $locked->id], ['achieved' => false]);
    actingAs($player);

    get(route('game.show', $game))->assertOk()
        ->assertSeeInOrder([
            'Compared with Player Two',
            'Only Player Two', 'Their Goal', 'Unlocked on 14 November 2023',
            'Only you', 'My Goal',
            'Both of you (1)', 'Shared Goal',
            'Neither of you (1)', 'Locked Goal',
            'Still to unlock',
        ]);
});

test('connected players without differences are told so', function (): void {
    [$player, $partner, $game] = comparablePlayers();
    $goal = Achievement::factory()->for($game)->create();
    $player->achievements()->attach($goal, ['achieved' => true]);
    $partner->achievements()->attach($goal, ['achieved' => true]);
    actingAs($player);

    get(route('game.show', $game))->assertOk()
        ->assertSee('Player Two has nothing that you are missing.')
        ->assertSee('You have nothing that Player Two is missing.');
});

test('differences beyond the first ten are listed behind a show more control', function (int $count, bool $hasMore): void {
    [$player, $partner, $game] = comparablePlayers();
    $goals = Achievement::factory()->for($game)->count($count)
        ->sequence(fn (Sequence $sequence): array => ['name' => 'GOAL_'.$sequence->index])
        ->create();
    $player->achievements()->attach($goals, ['achieved' => false]);
    $partner->achievements()->attach($goals, ['achieved' => true]);
    actingAs($player);

    $page = get(route('game.show', $game))->assertOk()->assertSee('Only Player Two');

    $hasMore ? $page->assertSee('Show 1 more') : $page->assertDontSee('more</summary>', false);
})->with([
    'exactly ten' => [10, false],
    'eleven'      => [11, true],
]);

test('players are only compared while both are connected with loaded progress', function (Closure $change): void {
    [$player, $partner, $game] = comparablePlayers();
    $goal = Achievement::factory()->for($game)->create();
    $player->achievements()->attach($goal, ['achieved' => false]);
    $partner->achievements()->attach($goal, ['achieved' => true]);
    $page = Livewire::actingAs($player)->test('pages::game', ['game' => $game])->assertSee('Compared with Player Two');

    $change($player, $partner, $game);

    $page->dispatch("echo-private:App.Models.User.{$player->id},GameConnectionChanged")
        ->assertDontSee('Compared with')
        ->assertDontSee('Only Player Two');
})->with([
    'request not accepted' => [fn () => GameConnection::query()->update(['accepted_at' => null])],
    'disconnected'         => [fn () => GameConnection::query()->delete()],
    'partner not in focus' => [fn (User $player, User $partner, SteamGame $game) => $partner->steamGames()->updateExistingPivot($game->id, ['focused_at' => null])],
    'partner loading'      => [fn (User $player, User $partner, SteamGame $game) => $partner->steamGames()->updateExistingPivot($game->id, ['achievements_fetched_at' => null])],
    'player not in focus'  => [fn (User $player, User $partner, SteamGame $game) => $player->steamGames()->updateExistingPivot($game->id, ['focused_at' => null])],
    'partner private'      => [fn (User $player, User $partner) => $partner->achievements()->detach()],
]);
