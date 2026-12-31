<?php

use App\Enums\UserFetchStatus;
use App\Jobs\FetchSteamGameLandscapeImage;
use App\Jobs\FetchUserSteamGameAchievements;
use App\Models\Achievement;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
use App\Steam\SteamPlayerAchievementDto;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('guests are redirected to the login page', function () {
    get(route('dashboard'))->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    actingAs($user);

    get(route('dashboard'))
        ->assertOk()
        ->assertSee('<title>Dashboard · Undert</title>', false)
        ->assertSee('wire:id=', false)
        ->assertSee('aria-label="Main navigation"', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee($user->name)
        ->assertSee(route('profile.edit'))
        ->assertSee('action="'.route('logout').'"', false)
        ->assertSee('name="_token"', false);
});

test('empty focus slots are shown when fewer than three games are focused', function (): void {
    $user = User::factory()->create();
    $focusedGame = SteamGame::factory()->create(['name' => 'Focused Game']);
    $availableGame = SteamGame::factory()->create(['name' => 'Available Game']);
    $foreignGame = SteamGame::factory()->create(['name' => 'Another Players Focus']);
    $user->steamGames()->attach($focusedGame, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $user->steamGames()->attach($availableGame);
    User::factory()->create()->steamGames()->attach($foreignGame, ['focused_at' => now()]);
    actingAs($user);

    $response = get(route('dashboard'));

    $response->assertOk()
        ->assertSee('Focused Game')
        ->assertSee($focusedGame->coverUrl())
        ->assertSee('No game in focus')
        ->assertDontSee('Available Game')
        ->assertDontSee('Another Players Focus');
    expect(substr_count($response->getContent(), 'No game in focus'))->toBe(2);
});

test('focused games show the players unlock progress and the focused achievement', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $game = SteamGame::factory()->create(['name' => 'Progress Game', 'landscape_image' => 'https://example.test/landscape.jpg']);
    $otherGame = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $unlocked = Achievement::factory()->for($game)->create(['display_name' => 'Already Done']);
    $locked = Achievement::factory()->for($game)->create([
        'display_name' => 'Next Goal',
        'description'  => 'Collect 100 coins to finish the level.',
        'icon_gray'    => 'https://example.test/locked.png',
    ]);
    $otherAchievement = Achievement::factory()->for($otherGame)->create(['display_name' => 'Different Game Goal']);
    $user->achievements()->attach($unlocked, ['achieved' => true]);
    $user->achievements()->attach($locked, ['achieved' => false]);
    $user->achievements()->attach($otherAchievement, ['achieved' => false]);
    $user->steamGames()->updateExistingPivot($game->id, ['focused_achievement_id' => $locked->id]);
    $otherUser->achievements()->attach($locked, ['achieved' => true]);
    actingAs($user);

    get(route('dashboard'))
        ->assertOk()
        ->assertSee('Progress Game')
        ->assertSee('src="'.e($game->landscapeUrl()).'"', false)
        ->assertSee('1/2 · 50%')
        ->assertSee('aria-valuenow="50"', false)
        ->assertSee('Next Goal')
        ->assertSee('Collect 100 coins to finish the level.')
        ->assertSee($locked->iconUrl(false))
        ->assertDontSee('Already Done')
        ->assertDontSee('Different Game Goal');
});

test('a focused achievement without an icon uses the placeholder image', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $achievement = Achievement::factory()->for($game)->create(['icon_gray' => '']);
    $user->steamGames()->updateExistingPivot($game->id, ['focused_achievement_id' => $achievement->id]);
    $user->achievements()->attach($achievement, ['achieved' => false]);
    actingAs($user);

    get(route('dashboard'))
        ->assertOk()
        ->assertSee('src="'.asset('images/achievement-placeholder.svg').'"', false);
});

test('focused games distinguish pending, unavailable, and completed achievements', function (): void {
    $user = User::factory()->create();
    $pending = SteamGame::factory()->create(['name' => 'Pending Game']);
    $unavailable = SteamGame::factory()->create(['name' => 'Unavailable Game']);
    $completed = SteamGame::factory()->create(['name' => 'Completed Game']);
    $user->steamGames()->attach($pending, ['focused_at' => now()->subMinutes(3)]);
    $user->steamGames()->attach($unavailable, ['focused_at' => now()->subMinutes(2), 'achievements_fetched_at' => now()]);
    $user->steamGames()->attach($completed, ['focused_at' => now()->subMinute(), 'achievements_fetched_at' => now()]);
    $achievement = Achievement::factory()->for($completed)->create();
    $user->achievements()->attach($achievement, ['achieved' => true]);
    actingAs($user);

    get(route('dashboard'))
        ->assertOk()
        ->assertSee('Loading…')
        ->assertSee('Loading achievements from Steam…')
        ->assertSee('No achievements available')
        ->assertSee('1/1 · 100%')
        ->assertSee('All achievements unlocked')
        ->assertDontSee('No game in focus');
});

test('a game without a focused achievement offers a roll instead of picking one', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $achievement = Achievement::factory()->for($game)->create(['display_name' => 'Next Goal']);
    $user->achievements()->attach($achievement, ['achieved' => false]);
    actingAs($user);

    get(route('dashboard'))
        ->assertOk()
        ->assertSee('Roll for achievement')
        ->assertDontSee('Next Goal');
    expect($user->steamGames()->first()->pivot->focused_achievement_id)->toBeNull();
});

test('rolling persists a locked achievement of that game for that player', function (): void {
    [$user, $otherUser] = User::factory()->count(2)->create();
    [$game, $otherGame] = SteamGame::factory()->count(2)->create();
    foreach ([$user, $otherUser] as $player) {
        $player->steamGames()->attach([$game->id, $otherGame->id], ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    }
    $locked = Achievement::factory()->for($game)->create(['name' => 'LOCKED', 'display_name' => 'Next Goal']);
    $unlocked = Achievement::factory()->for($game)->count(5)->sequence(fn ($sequence): array => ['name' => 'DONE_'.$sequence->index])->create();
    $otherGameAchievement = Achievement::factory()->for($otherGame)->create();
    $user->achievements()->attach($unlocked, ['achieved' => true]);
    $user->achievements()->attach([$locked->id, $otherGameAchievement->id], ['achieved' => false]);
    $otherUser->achievements()->attach($unlocked, ['achieved' => false]);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->call('rollAchievement', $game->id)
        ->assertSee('Next Goal');

    expect($user->steamGames()->find($game->id)->pivot->focused_achievement_id)->toBe($locked->id);
    expect($user->steamGames()->find($otherGame->id)->pivot->focused_achievement_id)->toBeNull();
    expect($otherUser->steamGames()->find($game->id)->pivot->focused_achievement_id)->toBeNull();
    get(route('dashboard'))->assertSee('Next Goal');
});

test('rerolling replaces the focused achievement with a different locked one', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    [$first, $second] = Achievement::factory()->for($game)->count(2)->sequence(
        ['name' => 'FIRST', 'display_name' => 'First Goal'],
        ['name' => 'SECOND', 'display_name' => 'Second Goal'],
    )->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now(), 'focused_achievement_id' => $first->id]);
    $user->achievements()->attach([$first->id, $second->id], ['achieved' => false]);

    $dashboard = Livewire::actingAs($user)->test('pages::dashboard')
        ->assertSee('Reroll')
        ->assertDontSee('Roll for achievement');

    foreach (range(1, 5) as $attempt) {
        $dashboard->call('rollAchievement', $game->id)->assertSee('Second Goal')->assertDontSee('First Goal')
            ->call('rollAchievement', $game->id)->assertSee('First Goal')->assertDontSee('Second Goal');
    }
});

test('the last locked achievement cannot be rerolled', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $last = Achievement::factory()->for($game)->create(['name' => 'LAST', 'display_name' => 'Last Goal']);
    $unlocked = Achievement::factory()->for($game)->create(['name' => 'DONE']);
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now(), 'focused_achievement_id' => $last->id]);
    $user->achievements()->attach($last, ['achieved' => false]);
    $user->achievements()->attach($unlocked, ['achieved' => true]);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->assertDontSee('Reroll')
        ->call('rollAchievement', $game->id)
        ->assertSee('Last Goal');
});

test('an unlocked focused achievement is celebrated until the next roll', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    [$current, $next] = Achievement::factory()->for($game)->count(2)->sequence(
        ['name' => 'CURRENT', 'display_name' => 'Current Goal', 'icon' => 'https://example.test/unlocked.png'],
        ['name' => 'NEXT', 'display_name' => 'Following Goal'],
    )->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now(), 'focused_achievement_id' => $current->id]);
    $user->achievements()->attach($current, ['achieved' => true]);
    $user->achievements()->attach($next, ['achieved' => false]);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->assertSee('Current Goal')
        ->assertSee($current->iconUrl(true))
        ->assertSee('Achievement unlocked')
        ->assertSee('Roll next achievement')
        ->assertDontSee('Achievement to reach')
        ->call('rollAchievement', $game->id)
        ->assertSee('Following Goal')
        ->assertSee('Achievement to reach')
        ->assertDontSee('Current Goal')
        ->assertDontSee('Achievement unlocked');
});

test('unlocking the last achievement offers no further roll', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $last = Achievement::factory()->for($game)->create(['display_name' => 'Last Goal']);
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now(), 'focused_achievement_id' => $last->id]);
    $user->achievements()->attach($last, ['achieved' => true]);
    actingAs($user);

    get(route('dashboard'))
        ->assertOk()
        ->assertSee('Last Goal')
        ->assertSee('All achievements unlocked')
        ->assertDontSee('Roll next achievement');
});

test('a completed game shows its latest unlocks and what finished it', function (): void {
    [$user, $otherUser] = User::factory()->count(2)->create();
    $game = SteamGame::factory()->create();
    [$final, $early] = Achievement::factory()->for($game)->count(2)->sequence(
        ['name' => 'FINAL', 'display_name' => 'Final Goal', 'icon' => 'https://example.test/final.png'],
        ['name' => 'EARLY', 'display_name' => 'Early Goal', 'icon' => 'https://example.test/early.png'],
    )->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now(), 'focused_achievement_id' => $early->id]);
    $user->achievements()->attach($final, ['achieved' => true, 'unlock_time' => 1613389606]);
    $user->achievements()->attach($early, ['achieved' => true, 'unlock_time' => 1520712345]);
    $otherUser->achievements()->attach($early, ['achieved' => true, 'unlock_time' => 1788704674]);
    actingAs($user);

    get(route('dashboard'))
        ->assertOk()
        ->assertSeeTextInOrder(['All achievements unlocked', 'Finished with Final Goal on 15 February 2021'])
        ->assertSeeInOrder([$final->iconUrl(true), $early->iconUrl(true)]);
});

test('a completed game without unlock times does not claim what finished it', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $achievement = Achievement::factory()->for($game)->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $user->achievements()->attach($achievement, ['achieved' => true, 'unlock_time' => 0]);
    actingAs($user);

    get(route('dashboard'))
        ->assertOk()
        ->assertSee('All achievements unlocked')
        ->assertDontSee('Finished with');
});

test('refetching queues a fetch for each focused game that is not already waiting', function (): void {
    Queue::fake();
    [$user, $otherUser] = User::factory()->count(2)->create();
    [$fetched, $failed, $waiting, $unfocused] = SteamGame::factory()->count(4)->create();
    $user->steamGames()->attach($fetched, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $user->steamGames()->attach($failed, ['focused_at' => now(), 'achievements_fetched_at' => now(), 'achievements_fetch_failed' => true]);
    $user->steamGames()->attach($waiting, ['focused_at' => now()]);
    $user->steamGames()->attach($unfocused);
    $otherUser->steamGames()->attach($fetched, ['focused_at' => now(), 'achievements_fetched_at' => now()]);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->call('refetchAchievements')
        ->assertSee('Loading achievements from Steam…')
        ->call('refetchAchievements');

    $queuedGameIds = Queue::pushed(FetchUserSteamGameAchievements::class, fn (FetchUserSteamGameAchievements $job): bool => $job->userId === $user->id)->pluck('gameId');
    expect($queuedGameIds->all())->toEqualCanonicalizing([$fetched->id, $failed->id]);
    Queue::assertPushed(FetchUserSteamGameAchievements::class, 2);
    expect($otherUser->steamGames()->findOrFail($fetched->id)->pivot->achievements_fetched_at)->not->toBeNull();
});

test('the refetch button needs a game in focus', function (): void {
    Livewire::actingAs(User::factory()->create())->test('pages::dashboard')
        ->assertDontSee('Refetch achievements');
});

test('a refetch that finds the focused achievement unlocked updates the open dashboard', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    [$goal, $other] = Achievement::factory()->for($game)->count(2)->sequence(['name' => 'GOAL'], ['name' => 'OTHER'])->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now(), 'focused_achievement_id' => $goal->id]);
    $user->achievements()->attach([$goal->id, $other->id], ['achieved' => false]);
    $dashboard = Livewire::actingAs($user)->test('pages::dashboard')
        ->assertSee('Refetch achievements')
        ->assertDontSee('Achievement unlocked')
        ->call('refetchAchievements');
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn([
        new SteamPlayerAchievementDto('GOAL', true, 1788704674),
        new SteamPlayerAchievementDto('OTHER', false, 0),
    ]);
    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    $dashboard->dispatch("echo-private:App.Models.User.{$user->id},UserAchievementsFetched");

    $dashboard->assertSee('Achievement unlocked')
        ->assertSee('Roll next achievement')
        ->assertDontSee('Loading achievements from Steam…');
});

test('a failed refetch keeps the known progress and says that it is outdated', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $goal = Achievement::factory()->for($game)->create(['display_name' => 'Next Goal']);
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now(), 'focused_achievement_id' => $goal->id]);
    $user->achievements()->attach($goal, ['achieved' => false]);
    $dashboard = Livewire::actingAs($user)->test('pages::dashboard')
        ->assertDontSee('Steam could not be reached')
        ->call('refetchAchievements');
    (new FetchUserSteamGameAchievements($user->id, $game->id))->failed();

    $dashboard->dispatch("echo-private:App.Models.User.{$user->id},UserAchievementsFetched");

    $dashboard->assertSee('Steam could not be reached for every game.')
        ->assertSee('Next Goal');
});

test('a focused achievement removed from the game can be rolled again', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $removed = Achievement::factory()->for($game)->create(['name' => 'REMOVED']);
    $remaining = Achievement::factory()->for($game)->create(['name' => 'REMAINING']);
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now(), 'focused_achievement_id' => $removed->id]);
    $user->achievements()->attach([$removed->id, $remaining->id], ['achieved' => false]);

    $removed->delete();
    actingAs($user);

    get(route('dashboard'))->assertOk()->assertSee('Roll for achievement');
});

test('rolling for a game that is not in the players focus returns 404', function (bool $ownsGame): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    User::factory()->create()->steamGames()->attach($game, ['focused_at' => now()]);

    if ($ownsGame) {
        $user->steamGames()->attach($game);
    }

    Livewire::actingAs($user)->test('pages::dashboard')
        ->call('rollAchievement', $game->id)
        ->assertNotFound();
})->with([
    'unfocused game'       => [true],
    'another players game' => [false],
]);

test('missing player progress is not reported as a game without achievements', function (bool $fetchFailed, int $achievementCount): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    Achievement::factory()->for($game)->count($achievementCount)->create();
    $user->steamGames()->attach($game, [
        'focused_at'                => now(),
        'achievements_fetched_at'   => now(),
        'achievements_fetch_failed' => $fetchFailed,
    ]);
    actingAs($user);

    get(route('dashboard'))
        ->assertOk()
        ->assertSee('Progress unavailable')
        ->assertDontSee('No achievements available');
    get(route('game.show', $game))
        ->assertOk()
        ->assertSee('Progress unavailable')
        ->assertDontSee('No achievements available');
})->with([
    'private profile' => [false, 2],
    'failed fetch'    => [true, 0],
]);

test('game images fall back in order and try each source once', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create(['landscape_image' => 'https://example.test/landscape.jpg', 'image' => 'https://example.test/icon.jpg']);
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    actingAs($user);

    get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['src="'.e($game->landscapeUrl()).'"', e($game->coverUrl()), e($game->iconUrl()), 'game-placeholder.svg', 'fallbacks.shift()'], false)
        ->assertDontSee('example.test')
        ->assertDontSee('steamstatic.com');
});

test('the game picker lists and searches only the players unfocused games', function (): void {
    $user = User::factory()->create();
    $user->steamGames()->attach(SteamGame::factory()->create(['name' => 'Celeste']));
    $user->steamGames()->attach(SteamGame::factory()->create(['name' => 'Hades']));
    $user->steamGames()->attach(SteamGame::factory()->create(['name' => 'Focused Game']), ['focused_at' => now()]);
    User::factory()->create()->steamGames()->attach(SteamGame::factory()->create(['name' => 'Another Players Game']));

    Livewire::actingAs($user)->test('pages::dashboard')
        ->assertSee('Select game')
        ->assertDontSee('Celeste')
        ->call('openGamePicker')
        ->assertSeeInOrder(['Celeste', 'Hades'])
        ->assertDontSee('Another Players Game')
        ->set('search', 'had')
        ->assertSee('Hades')
        ->assertDontSee('Celeste')
        ->set('search', 'focused')
        ->assertSee('No matching games.');
});

test('the game picker loads more games on demand', function (): void {
    $user = User::factory()->create();
    $games = SteamGame::factory()->count(31)->sequence(fn ($sequence): array => ['name' => sprintf('Game %02d', $sequence->index + 1)])->create();
    $user->steamGames()->attach($games);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->call('openGamePicker')
        ->assertSee('Game 30')
        ->assertDontSee('Game 31')
        ->call('loadMoreGames')
        ->assertSee('Game 31')
        ->assertDontSee('Loading more games');
});

test('selecting a game fills a focus slot and queues its fetches', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->call('openGamePicker')
        ->call('selectGame', $game->id)
        ->assertDispatched('game-selected')
        ->assertSee('Loading…');

    expect($user->steamGames()->findOrFail($game->id)->pivot->focused_at)->not->toBeNull();
    Queue::assertPushed(FetchUserSteamGameAchievements::class, 1);
    Queue::assertPushed(FetchSteamGameLandscapeImage::class, 1);
});

test('selecting a game is rejected when all focus slots are filled', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $user->steamGames()->attach(SteamGame::factory()->count(3)->create(), ['focused_at' => now()]);
    $fourth = SteamGame::factory()->create();
    $user->steamGames()->attach($fourth);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->assertDontSee('Select game')
        ->call('selectGame', $fourth->id)
        ->assertHasErrors('focus')
        ->assertNotDispatched('game-selected');

    expect($user->steamGames()->findOrFail($fourth->id)->pivot->focused_at)->toBeNull();
    Queue::assertNothingPushed();
});

test('selecting a game the player does not own returns 404', function (): void {
    $game = SteamGame::factory()->create();
    User::factory()->create()->steamGames()->attach($game);

    Livewire::actingAs(User::factory()->create())->test('pages::dashboard')
        ->call('selectGame', $game->id)
        ->assertNotFound();
});

test('swapping a focused game puts the new game into the same slot', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    [$first, $second, $third, $replacement] = SteamGame::factory()->count(4)->sequence(
        ['name' => 'First Game'],
        ['name' => 'Second Game'],
        ['name' => 'Third Game'],
        ['name' => 'Replacement Game'],
    )->create();
    $user->steamGames()->attach($first, ['focused_at' => now()->subDays(3)]);
    $user->steamGames()->attach($second, ['focused_at' => now()->subDays(2), 'achievements_fetched_at' => now()]);
    $user->steamGames()->attach($third, ['focused_at' => now()->subDay()]);
    $user->steamGames()->attach($replacement);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->call('openGamePicker', $second->id)
        ->assertSee('Swap Second Game')
        ->call('selectGame', $replacement->id)
        ->assertHasNoErrors()
        ->assertDispatched('game-selected')
        ->call('closeGamePicker')
        ->assertSeeInOrder(['First Game', 'Replacement Game', 'Third Game'])
        ->assertDontSee('Second Game');

    $replacedPivot = $user->steamGames()->findOrFail($second->id)->pivot;
    expect($replacedPivot->focused_at)->toBeNull();
    expect($replacedPivot->achievements_fetched_at)->toBeNull();
    Queue::assertPushed(FetchUserSteamGameAchievements::class, fn (FetchUserSteamGameAchievements $job): bool => $job->gameId === $replacement->id);
    Queue::assertPushed(FetchUserSteamGameAchievements::class, 1);
});

test('the game picker removes the swapped game from focus without a replacement', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $game = SteamGame::factory()->create(['name' => 'Second Game']);
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->call('openGamePicker')
        ->assertDontSee('Remove from focus')
        ->call('openGamePicker', $game->id)
        ->assertSee('Remove from focus: Second Game')
        ->call('removeFromFocus', $game->id)
        ->call('closeGamePicker')
        ->assertDontSee('Second Game');

    expect($user->steamGames()->findOrFail($game->id)->pivot->focused_at)->toBeNull();
    Queue::assertNothingPushed();
});

test('a swap does not exceed the focus limit when the old game already left focus', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $games = SteamGame::factory()->count(5)->create();
    $user->steamGames()->attach($games->take(3), ['focused_at' => now()]);
    $user->steamGames()->attach($games->skip(3));

    $dashboard = Livewire::actingAs($user)->test('pages::dashboard')->call('openGamePicker', $games[0]->id);
    $user->steamGames()->updateExistingPivot($games[0]->id, ['focused_at' => null]);
    $user->steamGames()->updateExistingPivot($games[3]->id, ['focused_at' => now()]);

    $dashboard->call('selectGame', $games[4]->id)
        ->assertHasErrors('focus')
        ->assertNotDispatched('game-selected');

    expect($user->steamGames()->findOrFail($games[4]->id)->pivot->focused_at)->toBeNull();
    Queue::assertNothingPushed();
});

test('selecting a game that is already in focus keeps its progress', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => '2026-01-01 12:00:00', 'achievements_fetched_at' => '2026-01-02 12:00:00']);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->call('selectGame', $game->id)
        ->assertHasNoErrors()
        ->assertDispatched('game-selected');

    $pivot = $user->steamGames()->findOrFail($game->id)->pivot;
    expect($pivot->focused_at)->toBe('2026-01-01 12:00:00');
    expect($pivot->achievements_fetched_at)->toBe('2026-01-02 12:00:00');
    Queue::assertNothingPushed();
});

test('fetched achievements replace the loading state when their event arrives', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    [$earlierGoal, $unlocked] = Achievement::factory()->for($game)->count(2)->sequence(
        ['name' => 'EARLIER', 'display_name' => 'Earlier Goal'],
        ['name' => 'UNLOCKED'],
    )->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'focused_achievement_id' => $earlierGoal->id]);
    $user->achievements()->attach([$earlierGoal->id, $unlocked->id], ['achieved' => false]);
    $dashboard = Livewire::actingAs($user)->test('pages::dashboard')
        ->assertSee('Loading achievements from Steam…')
        ->assertDontSee('Earlier Goal')
        ->assertDontSee('Reroll');
    $user->achievements()->updateExistingPivot($unlocked->id, ['achieved' => true]);
    $user->steamGames()->updateExistingPivot($game->id, ['achievements_fetched_at' => now()]);

    $dashboard->dispatch("echo-private:App.Models.User.{$user->id},UserAchievementsFetched");

    $dashboard->assertSee('1/2 · 50%')
        ->assertSee('Earlier Goal')
        ->assertDontSee('Loading achievements from Steam…');
});

test('the game picker fills up when the library import finishes', function (): void {
    $user = User::factory()->create(['fetch_status' => UserFetchStatus::Fetching]);
    $dashboard = Livewire::actingAs($user)->test('pages::dashboard')
        ->call('openGamePicker')
        ->assertSee('Importing your Steam library…')
        ->assertDontSee('No games available to select.');
    $user->steamGames()->attach(SteamGame::factory()->create(['name' => 'Celeste']));
    $user->update(['fetch_status' => UserFetchStatus::Done]);

    $dashboard->dispatch("echo-private:App.Models.User.{$user->id},UserLibraryStatusChanged");

    $dashboard->assertSee('Celeste')
        ->assertDontSee('Importing your Steam library…');
});

test('the game picker explains why it is empty', function (UserFetchStatus $status, string $message): void {
    $user = User::factory()->create(['fetch_status' => $status]);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->call('openGamePicker')
        ->assertSee($message);
})->with([
    'failed import'  => [UserFetchStatus::Failed, 'The Steam library import failed.'],
    'no owned games' => [UserFetchStatus::Done, 'No games available to select.'],
]);

test('a fetched landscape image appears on the focused game', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $dashboard = Livewire::actingAs($user)->test('pages::dashboard');
    $game->update(['landscape_image' => 'https://example.test/landscape.jpg']);

    $dashboard->dispatch("echo-private:App.Models.User.{$user->id},GameLandscapeImageFetched");

    $dashboard->assertSee('src="'.e($game->landscapeUrl()).'"', false);
});

/**
 * Two connected players with the game in focus, and achievements by API name with who unlocked them.
 *
 * @param  array<string, array{bool, bool}>  $unlocks
 * @return array{User, User, SteamGame, GameConnection, array<string, Achievement>}
 */
function connectedPlayers(array $unlocks): array
{
    [$player, $partner] = User::factory()->count(2)->sequence(['name' => 'Player One'], ['name' => 'Player Two'])->create();
    $game = SteamGame::factory()->create();
    $game->users()->attach([$player->id, $partner->id], ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $achievements = [];

    foreach ($unlocks as $name => [$byPlayer, $byPartner]) {
        $achievements[$name] = Achievement::factory()->for($game)->create(['name' => $name, 'display_name' => $name]);
        $player->achievements()->attach($achievements[$name], ['achieved' => $byPlayer]);
        $partner->achievements()->attach($achievements[$name], ['achieved' => $byPartner]);
    }

    $connection = GameConnection::factory()->for($game)->for($player, 'requester')->for($partner, 'recipient')->accepted()->create();

    return [$player, $partner, $game, $connection, $achievements];
}

test('connected players share the rolled achievement and either can reroll it', function (): void {
    [$player, $partner, $game, $connection, $achievements] = connectedPlayers(['Only Partner Has' => [false, true], 'Nobody Has' => [false, false], 'Both Have' => [true, true]]);

    $playersDashboard = Livewire::actingAs($player)->test('pages::dashboard')
        ->assertSee('Roll for achievement')
        ->assertSeeInOrder(['Your progress', '1/3 · 33%', 'Player Two', '2/3 · 67%'])
        ->call('rollAchievement', $game->id, null);
    $rolled = $connection->refresh()->focusedAchievement;
    $playersDashboard->assertSee($rolled->display_name)->assertSee('Reroll');

    $partnersDashboard = Livewire::actingAs($partner)->test('pages::dashboard')
        ->assertSee($rolled->display_name)
        ->call('rollAchievement', $game->id, $rolled->id);
    $rerolled = $connection->refresh()->focusedAchievement;

    expect($rerolled->id)->not->toBe($rolled->id)->not->toBe($achievements['Both Have']->id);
    $partnersDashboard->assertSee($rerolled->display_name)->assertDontSee($rolled->display_name);
    Livewire::actingAs($player);
    $playersDashboard->dispatch("echo-private:App.Models.User.{$player->id},GameConnectionChanged")
        ->assertSee($rerolled->display_name);
});

test('a shared achievement names who still needs it and is unlocked only for both', function (array $unlocks, string $playerSees, string $partnerSees, string $missing): void {
    [$player, $partner, , $connection, $achievements] = connectedPlayers(['Shared Goal' => $unlocks, 'Other Goal' => [false, false]]);
    $connection->update(['focused_achievement_id' => $achievements['Shared Goal']->id]);

    Livewire::actingAs($player)->test('pages::dashboard')->assertSee('Shared Goal')->assertSee($playerSees)->assertDontSee($missing);
    Livewire::actingAs($partner)->test('pages::dashboard')->assertSee('Shared Goal')->assertSee($partnerSees)->assertDontSee($missing);
})->with([
    'both need it'     => [[false, false], 'You both still need this', 'You both still need this', 'Achievement unlocked'],
    'partner has it'   => [[false, true], 'Only you still need this', 'Only Player One still needs this', 'Achievement unlocked'],
    'player has it'    => [[true, false], 'Only Player Two still needs this', 'Only you still need this', 'Achievement unlocked'],
    'both unlocked it' => [[true, true], 'Achievement unlocked', 'Achievement unlocked', 'still need'],
]);

test('a connected game is completed only when both players have everything', function (): void {
    [$player, $partner, $game, , $achievements] = connectedPlayers(['Last Goal' => [true, false]]);
    actingAs($player);

    get(route('dashboard'))->assertOk()
        ->assertSee('1/1 · 100%')
        ->assertDontSee('All achievements unlocked')
        ->assertSee('Roll for achievement');

    $partner->achievements()->updateExistingPivot($achievements['Last Goal']->id, ['achieved' => true]);

    get(route('dashboard'))->assertOk()
        ->assertSee('All achievements unlocked')
        ->assertSeeText('You and Player Two finished this game together')
        ->assertDontSee('Roll for achievement');
});

test('a connected game waits until the partner has it in focus', function (): void {
    [$player, $partner, $game, $connection, $achievements] = connectedPlayers(['Solo Goal' => [false, false], 'Other Goal' => [false, false]]);
    $player->steamGames()->updateExistingPivot($game->id, ['focused_achievement_id' => $achievements['Solo Goal']->id]);
    $partner->steamGames()->updateExistingPivot($game->id, ['focused_at' => null, 'achievements_fetched_at' => null]);

    $dashboard = Livewire::actingAs($player)->test('pages::dashboard')
        ->assertSee('Waiting for Player Two to put this game in focus.')
        ->assertDontSee('Solo Goal')
        ->assertDontSee('Roll for achievement')
        ->assertDontSee('Reroll')
        ->call('rollAchievement', $game->id, null);
    expect($connection->refresh()->focused_achievement_id)->toBeNull();

    $player->removeGameConnection($connection->id);

    $dashboard->dispatch('game-connection-changed')
        ->assertSee('Solo Goal')
        ->assertSee('Reroll')
        ->assertSee('Play together');
});

test('a focused game without shared progress links to the Steam privacy settings', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->has(Achievement::factory())->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);

    Livewire::actingAs($user)->test('pages::dashboard')
        ->assertSee('Steam did not share your progress.')
        ->assertSee('https://steamcommunity.com/my/edit/settings');
});

test('a connected game explains missing progress of either player', function (bool $playerHasProgress, bool $partnerIsFetched, bool $partnerHasProgress, string $message, bool $linksToSettings): void {
    [$player, $partner, $game] = connectedPlayers(['Goal' => [false, false]]);
    $partner->steamGames()->updateExistingPivot($game->id, ['achievements_fetched_at' => $partnerIsFetched ? now() : null]);

    if (! $playerHasProgress) {
        $player->achievements()->detach();
    }

    if (! $partnerHasProgress) {
        $partner->achievements()->detach();
    }

    $dashboard = Livewire::actingAs($player)->test('pages::dashboard')
        ->assertSee($message)
        ->assertDontSee('Roll for achievement');

    $linksToSettings
        ? $dashboard->assertSee('https://steamcommunity.com/my/edit/settings')
        : $dashboard->assertDontSee('https://steamcommunity.com/my/edit/settings');
})->with([
    'partner is loading' => [true, false, true, 'Loading achievements from Steam…', false],
    'partner is private' => [true, true, false, 'Steam did not share the progress of Player Two', false],
    'player is private'  => [false, true, true, 'Steam did not share your progress, so you cannot roll together.', true],
]);

test('a connected game without achievements offers no roll', function (): void {
    [$player] = connectedPlayers([]);

    Livewire::actingAs($player)->test('pages::dashboard')
        ->assertSee('No achievements available yet.')
        ->assertDontSee('Roll for achievement');
});

test('refetching a connected game also refetches the partners progress', function (): void {
    Queue::fake();
    [$player, $partner, $game] = connectedPlayers(['Goal' => [false, false]]);

    Livewire::actingAs($player)->test('pages::dashboard')
        ->call('refetchAchievements')
        ->assertSee('Loading achievements from Steam…');

    expect(Queue::pushed(FetchUserSteamGameAchievements::class)->pluck('userId')->all())->toEqualCanonicalizing([$player->id, $partner->id]);
    expect($partner->steamGames()->findOrFail($game->id)->pivot->achievements_fetched_at)->toBeNull();
});

test('players answer requests on the dashboard', function (): void {
    $player = User::factory()->create();
    [$accepted, $declined] = GameConnection::factory()->count(2)->for($player, 'recipient')->create();
    $player->steamGames()->attach([$accepted->steam_game_id, $declined->steam_game_id]);
    $accepted->requester->steamGames()->attach($accepted->steam_game_id);
    GameConnection::factory()->create();

    Livewire::actingAs($player)->test('pages::dashboard')
        ->assertSeeText($accepted->requester->name.' wants to play '.$accepted->steamGame->name.' with you')
        ->call('acceptRequest', $accepted->id)
        ->assertHasNoErrors()
        ->call('declineRequest', $declined->id)
        ->assertDontSee('Requests to play together')
        ->call('acceptRequest', $declined->id)
        ->assertHasErrors('requests')
        ->assertSee('This request is no longer open.');

    expect($accepted->refresh()->accepted_at)->not->toBeNull();
    expect($declined->fresh())->toBeNull();
});

test('accepting a request puts the game into a free focus slot', function (): void {
    Queue::fake();
    $player = User::factory()->create();
    $request = GameConnection::factory()->for($player, 'recipient')->create();
    $request->steamGame->users()->attach([$player->id, $request->requester_id]);

    Livewire::actingAs($player)->test('pages::dashboard')
        ->call('acceptRequest', $request->id)
        ->assertNotDispatched('open-focus-swap')
        ->assertSee('Swap '.$request->steamGame->name);

    expect($player->steamGames()->sole()->pivot->focused_at)->not->toBeNull();
    Queue::assertPushed(FetchUserSteamGameAchievements::class, 1);
});

test('accepting a request with full focus slots asks which game to replace', function (): void {
    Queue::fake();
    $player = User::factory()->create();
    $request = GameConnection::factory()->for($player, 'recipient')->create();
    $player->steamGames()->attach(SteamGame::factory()->count(3)->create(), ['focused_at' => now()]);
    $player->steamGames()->attach($request->steam_game_id);

    Livewire::actingAs($player)->test('pages::dashboard')
        ->call('acceptRequest', $request->id)
        ->assertHasNoErrors()
        ->assertDispatched('open-focus-swap', gameId: $request->steam_game_id);

    expect($request->refresh()->accepted_at)->not->toBeNull();
    expect($player->steamGames()->findOrFail($request->steam_game_id)->pivot->focused_at)->toBeNull();
});

test('a focused game with an open request offers to view it', function (): void {
    $player = User::factory()->create();
    $game = SteamGame::factory()->create(['name' => 'Requested Game']);
    $player->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    GameConnection::factory()->for($game)->for($player, 'requester')->create();
    actingAs($player);

    get(route('dashboard'))->assertOk()
        ->assertSee('View request: Requested Game')
        ->assertDontSee('Play together: Requested Game');
});

test('the dashboard warns about private games until Steam shares them', function (): void {
    $user = User::factory()->create(['has_private_games' => true]);
    actingAs($user);

    $page = Livewire::test('pages::dashboard')
        ->assertSee('Your Steam profile might be private')
        ->assertSee('https://steamcommunity.com/my/edit/settings');

    $user->update(['has_private_games' => false]);

    $page->dispatch('echo-private:App.Models.User.'.$user->id.',UserLibraryStatusChanged')
        ->assertDontSee('Your Steam profile might be private');
});
