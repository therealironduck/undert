<?php

use App\Jobs\FetchUserSteamGameAchievements;
use App\Models\Achievement;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('players add and remove a game from focus on its page', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game);

    $page = Livewire::actingAs($user)->test('pages::game', ['game' => $game])
        ->assertSee('Not in focus')
        ->call('addToFocus', $game->id)
        ->assertSee('Remove from focus')
        ->assertSee('Loading achievements from Steam…')
        ->assertDontSee('Not in focus');

    Queue::assertPushed(FetchUserSteamGameAchievements::class, 1);

    $page->call('removeFromFocus', $game->id)
        ->assertSee('Add to focus')
        ->assertSee('Not in focus');
    expect($user->steamGames()->findOrFail($game->id)->pivot->focused_at)->toBeNull();
});

test('a game page that is outdated cannot add a fourth focus game', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game);
    $page = Livewire::actingAs($user)->test('pages::game', ['game' => $game]);
    $user->steamGames()->attach(SteamGame::factory()->count(3)->create(), ['focused_at' => now()]);

    $page->call('addToFocus', $game->id)
        ->assertHasErrors('focus')
        ->assertSee('Swap into focus');

    expect($user->steamGames()->findOrFail($game->id)->pivot->focused_at)->toBeNull();
    Queue::assertNothingPushed();
});

test('a focused game lists its locked and unlocked achievements', function (): void {
    [$user, $otherUser] = User::factory()->count(2)->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    [$locked, $older, $newer] = Achievement::factory()->for($game)->count(3)->sequence(
        ['name' => 'LOCKED', 'display_name' => 'Locked Goal', 'icon_gray' => 'https://example.test/gray.png', 'hidden' => true, 'description' => null],
        ['name' => 'OLDER', 'display_name' => 'Older Unlock'],
        ['name' => 'NEWER', 'display_name' => 'Newer Unlock', 'icon' => 'https://example.test/color.png'],
    )->create();
    $foreign = Achievement::factory()->create(['display_name' => 'Other Game Goal']);
    $user->achievements()->attach($locked, ['achieved' => false]);
    $user->achievements()->attach($older, ['achieved' => true, 'unlock_time' => 1_600_000_000]);
    $user->achievements()->attach($newer, ['achieved' => true, 'unlock_time' => 1_700_000_000]);
    $user->achievements()->attach($foreign, ['achieved' => true]);
    $otherUser->achievements()->attach($locked, ['achieved' => true]);
    actingAs($user);

    get(route('game.show', $game))->assertOk()
        ->assertSee('2 of 3 unlocked')
        ->assertSeeInOrder([
            'Still to unlock', 'https://example.test/gray.png', 'Locked Goal', 'Steam keeps the details of this one hidden.',
            'Unlocked', 'https://example.test/color.png', 'Newer Unlock', 'Unlocked on 14 November 2023', 'Older Unlock', 'Unlocked on 13 September 2020',
        ])
        ->assertDontSee('Other Game Goal');
});

test('a game out of focus shows neither achievements nor a roll', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $achievement = Achievement::factory()->for($game)->create(['display_name' => 'Old Goal']);
    $user->steamGames()->attach($game, ['focused_achievement_id' => $achievement->id]);
    $user->achievements()->attach($achievement, ['achieved' => false]);
    actingAs($user);

    get(route('game.show', $game))->assertOk()
        ->assertDontSee('Old Goal')
        ->assertDontSee('Roll for achievement');
});

test('players roll and reroll the focused achievement on the game page', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $user->achievements()->attach(Achievement::factory()->for($game)->count(2)->sequence(['name' => 'ONE'], ['name' => 'TWO'])->create(), ['achieved' => false]);
    $focusedId = fn (): ?int => $user->steamGames()->findOrFail($game->id)->pivot->focused_achievement_id;

    $page = Livewire::actingAs($user)->test('pages::game', ['game' => $game])
        ->assertSee('Roll for achievement')
        ->call('rollAchievement', $game->id)
        ->assertSee('Reroll')
        ->assertDontSee('Roll for achievement');
    $first = $focusedId();

    $page->call('rollAchievement', $game->id, $first);

    expect($first)->not->toBeNull();
    expect($focusedId())->not->toBeNull()->not->toBe($first);
});

test('the game page shows the shared achievement of connected players', function (): void {
    [$user, $partner] = User::factory()->count(2)->sequence(['name' => 'Player One'], ['name' => 'Player Two'])->create();
    $game = SteamGame::factory()->create();
    $game->users()->attach([$user->id, $partner->id], ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $goal = Achievement::factory()->for($game)->create(['display_name' => 'Shared Goal']);
    $user->achievements()->attach($goal, ['achieved' => true]);
    $partner->achievements()->attach($goal, ['achieved' => false]);
    GameConnection::factory()->for($game)->for($user, 'requester')->for($partner, 'recipient')->accepted()->create(['focused_achievement_id' => $goal->id]);
    actingAs($user);

    get(route('game.show', $game))->assertOk()
        ->assertSeeInOrder(['Only Player Two still needs this', 'Shared Goal', 'Your progress', '1/1 · 100%', 'Player Two', '0/1 · 0%']);
});

test('a failed refetch keeps the achievements and says that they are outdated', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now(), 'achievements_fetch_failed' => true]);
    $user->achievements()->attach(Achievement::factory()->for($game)->create(['display_name' => 'Known Goal']), ['achieved' => false]);
    actingAs($user);

    get(route('game.show', $game))->assertOk()
        ->assertSee('Known Goal')
        ->assertSee('Your last known progress is shown.');
});

test('a connected player with private progress is sent to the dashboard to refetch it', function (): void {
    [$user, $partner] = User::factory()->count(2)->create();
    $game = SteamGame::factory()->create();
    $game->users()->attach([$user->id, $partner->id], ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $partner->achievements()->attach(Achievement::factory()->for($game)->create(), ['achieved' => false]);
    GameConnection::factory()->for($game)->for($user, 'requester')->for($partner, 'recipient')->accepted()->create();
    actingAs($user);

    get(route('game.show', $game))->assertOk()
        ->assertSee('then refetch your achievements on the dashboard.');
});
