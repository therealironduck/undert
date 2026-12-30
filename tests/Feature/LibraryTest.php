<?php

use App\Enums\UserFetchStatus;
use App\Jobs\FetchSteamGameLandscapeImage;
use App\Jobs\FetchUserSteamGameAchievements;
use App\Jobs\FetchUserSteamGames;
use App\Models\Achievement;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('guests are redirected to the login page', function () {
    get(route('library'))->assertRedirect(route('login'));
});

test('players see their Steam games in the library', function () {
    $user = User::factory()->create();
    $firstGame = SteamGame::factory()->create(['name' => 'Alpha Game']);
    $secondGame = SteamGame::factory()->create(['name' => 'Beta Game']);
    $otherGame = SteamGame::factory()->create(['name' => 'Another Player Game']);
    $user->steamGames()->attach([$firstGame->id, $secondGame->id]);
    User::factory()->create()->steamGames()->attach($otherGame);
    actingAs($user);

    get(route('library'))
        ->assertOk()
        ->assertSee('<title>Library · Undert</title>', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee('Alpha Game')
        ->assertSee('Beta Game')
        ->assertSee('images/game-placeholder.svg')
        ->assertDontSee('Another Player Game');
});

test('players with no Steam games see an empty library message', function () {
    actingAs(User::factory()->create());

    get(route('library'))
        ->assertOk()
        ->assertSee('No games in your library yet.')
        ->assertSee('Your Steam games are being imported.')
        ->assertDontSee('aria-label="Steam games"', false);
});

test('players see a retry path when the Steam import failed', function (): void {
    actingAs(User::factory()->create(['fetch_status' => UserFetchStatus::Failed]));

    get(route('library'))
        ->assertOk()
        ->assertSee('The import failed.')
        ->assertSee('Use Reload library to try again.');
});

test('players can reload their games and focused achievements', function (): void {
    Queue::fake();
    $user = User::factory()->create(['fetch_status' => UserFetchStatus::Done]);

    Livewire::actingAs($user)
        ->test('pages::library')
        ->assertSee('Reload library')
        ->call('reloadLibrary')
        ->assertSee('Steam library import queued');

    expect($user->fresh()->fetch_status)->toBe(UserFetchStatus::Pending);
    Queue::assertPushed(FetchUserSteamGames::class, fn (FetchUserSteamGames $job): bool => $job->user->is($user) && $job->refreshFocusedAchievements);
    Queue::assertPushed(FetchUserSteamGames::class, 1);
});

test('players cannot queue another reload while a library import is active', function (UserFetchStatus $status): void {
    Queue::fake();
    $user = User::factory()->create(['fetch_status' => $status]);

    Livewire::actingAs($user)
        ->test('pages::library')
        ->call('reloadLibrary');

    expect($user->fresh()->fetch_status)->toBe($status);
    Queue::assertNotPushed(FetchUserSteamGames::class);
})->with([UserFetchStatus::Pending, UserFetchStatus::Fetching]);

test('players can retry a failed library import', function (): void {
    Queue::fake();
    $user = User::factory()->create(['fetch_status' => UserFetchStatus::Failed]);

    Livewire::actingAs($user)
        ->test('pages::library')
        ->call('reloadLibrary');

    expect($user->fresh()->fetch_status)->toBe(UserFetchStatus::Pending);
    Queue::assertPushed(FetchUserSteamGames::class, 1);
});

test('focusing a game queues its achievement and landscape image checks', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game);

    Livewire::actingAs($user)
        ->test('pages::library')
        ->call('addToFocus', $game->id)
        ->assertSee('Remove from focus');

    expect($user->steamGames()->findOrFail($game->id)->pivot->focused_at)->not->toBeNull();
    Queue::assertPushed(FetchUserSteamGameAchievements::class, 1);
    Queue::assertPushed(FetchSteamGameLandscapeImage::class, fn (FetchSteamGameLandscapeImage $job): bool => $job->gameId === $game->id);
});

test('the library stops showing the loading indicator after the import finishes', function (): void {
    $user = User::factory()->create(['fetch_status' => UserFetchStatus::Fetching]);
    $library = Livewire::actingAs($user)
        ->test('pages::library')
        ->assertSee('Importing your Steam library…');

    $user->update(['fetch_status' => UserFetchStatus::Done]);

    $library->dispatch("echo-private:App.Models.User.{$user->id},UserLibraryStatusChanged")
        ->assertDontSee('Importing your Steam library…');
});

test('the library hides achievement progress even for a focused game', function (): void {
    $user = User::factory()->create(['fetch_status' => UserFetchStatus::Done]);
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, [
        'focused_at'              => now(),
        'achievements_fetched_at' => now(),
    ]);
    $achievements = Achievement::factory()->for($game)->count(2)->create();
    $user->achievements()->attach($achievements[0], ['achieved' => true]);
    $user->achievements()->attach($achievements[1], ['achieved' => false]);

    Livewire::actingAs($user)
        ->test('pages::library')
        ->assertDontSee('1 of 2 unlocked')
        ->assertDontSee('hours played')
        ->assertDontSee('Most played')
        ->assertDontSee('Most complete');
});

test('the library shows twenty games per page', function (): void {
    $user = User::factory()->create();

    for ($number = 1; $number <= 21; $number++) {
        $game = SteamGame::factory()->create(['name' => sprintf('Game %02d', $number)]);
        $user->steamGames()->attach($game);
    }

    actingAs($user);

    get(route('library'))
        ->assertOk()
        ->assertSee('Game 01')
        ->assertSee('Game 20')
        ->assertDontSee('Game 21')
        ->assertSee('Showing 1–20 of 21 games');

    get(route('library', ['page' => 2]))
        ->assertOk()
        ->assertSee('Game 21')
        ->assertDontSee('Game 01');
});

test('players can search and filter only their own games', function (): void {
    $user = User::factory()->create();
    $focused = SteamGame::factory()->create(['name' => 'Celeste']);
    $available = SteamGame::factory()->create(['name' => 'Hades']);
    $foreign = SteamGame::factory()->create(['name' => 'Other Player Game']);
    $user->steamGames()->attach($focused, ['focused_at' => now()]);
    $user->steamGames()->attach($available);
    User::factory()->create()->steamGames()->attach($foreign);

    Livewire::actingAs($user)
        ->test('pages::library')
        ->set('search', 'Hades')
        ->assertSee('Hades')
        ->assertDontSee('Celeste')
        ->assertDontSee('Other Player Game')
        ->set('search', '')
        ->call('setFilter', 'focused')
        ->assertSee('Celeste')
        ->assertDontSee('Hades');
});

test('returning from game details restores the selected library filter', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create(['name' => 'Focused Adventure']);
    $availableGame = SteamGame::factory()->create(['name' => 'Available Adventure']);
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    $user->steamGames()->attach($availableGame);

    Livewire::actingAs($user)
        ->test('pages::library')
        ->call('setFilter', 'focused')
        ->assertSee('href="'.route('game.show', ['game' => $game, 'filter' => 'focused']).'"', false);

    actingAs($user);

    get(route('game.show', ['game' => $game, 'filter' => 'focused']))
        ->assertOk()
        ->assertSee('href="'.route('library', ['filter' => 'focused']).'"', false);

    get(route('library', ['filter' => 'focused']))
        ->assertOk()
        ->assertSee('wire:click="setFilter(\'focused\')" aria-pressed="true"', false)
        ->assertSee($game->name)
        ->assertDontSee($availableGame->name);
});

test('the library filter does not expose achievement progress', function (): void {
    $user = User::factory()->create();
    $complete = SteamGame::factory()->create(['name' => 'Complete Game']);
    $incomplete = SteamGame::factory()->create(['name' => 'Incomplete Game']);
    $user->steamGames()->attach($complete, ['focused_at' => now()]);
    $user->steamGames()->attach($incomplete, ['focused_at' => now()]);

    Livewire::actingAs($user)
        ->test('pages::library')
        ->call('setFilter', 'completed')
        ->assertSee('Complete Game')
        ->assertSee('Incomplete Game')
        ->assertDontSee('Completed');
});

test('players can add and remove an owned game from focus', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, [
        'achievements_fetched_at' => now(),
    ]);

    $library = Livewire::actingAs($user)
        ->test('pages::library')
        ->call('addToFocus', $game->id)
        ->assertSee('Remove from focus');

    expect($user->steamGames()->findOrFail($game->id)->pivot->achievements_fetched_at)->toBeNull();

    $user->steamGames()->updateExistingPivot($game->id, [
        'achievements_fetched_at' => now(),
    ]);

    $library->call('removeFromFocus', $game->id)->assertSee('Add to focus');

    $pivot = $user->steamGames()->findOrFail($game->id)->pivot;
    expect($pivot->focused_at)->toBeNull();
    expect($pivot->achievements_fetched_at)->toBeNull();
});

test('players cannot add a fourth focus game', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $games = SteamGame::factory()->count(4)->create();

    foreach ($games->take(3) as $game) {
        $user->steamGames()->attach($game, ['focused_at' => now()]);
    }

    $fourth = $games->last();
    $user->steamGames()->attach($fourth);

    Livewire::actingAs($user)
        ->test('pages::library')
        ->call('addToFocus', $fourth->id)
        ->assertHasErrors('focus');

    expect($user->steamGames()->findOrFail($fourth->id)->pivot->focused_at)->toBeNull();
    Queue::assertNotPushed(FetchUserSteamGameAchievements::class);
});

test('players cannot focus another players game', function (): void {
    $user = User::factory()->create();
    $otherGame = SteamGame::factory()->create();
    User::factory()->create()->steamGames()->attach($otherGame);

    Livewire::actingAs($user)
        ->test('pages::library')
        ->call('addToFocus', $otherGame->id)
        ->assertNotFound();
});

test('game details are only available to their owner', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create(['name' => 'Celeste']);
    $user->steamGames()->attach($game);

    actingAs($user);

    get(route('game.show', $game))
        ->assertOk()
        ->assertSee('Celeste')
        ->assertDontSee('Playtime');

    actingAs(User::factory()->create());

    get(route('game.show', $game))->assertNotFound();
});

test('game details distinguish pending progress from no available progress', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    actingAs($user);

    get(route('game.show', $game))
        ->assertOk()
        ->assertSee('Loading achievements from Steam…');

    $user->steamGames()->updateExistingPivot($game->id, ['achievements_fetched_at' => now()]);

    get(route('game.show', $game))
        ->assertOk()
        ->assertSee('No achievements available')
        ->assertDontSee('Loading achievements from Steam…');
});

test('game details calculate progress from this players achievements for this game', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $game = SteamGame::factory()->create();
    $otherGame = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $first = Achievement::factory()->for($game)->create();
    $second = Achievement::factory()->for($game)->create();
    $foreign = Achievement::factory()->for($otherGame)->create();
    $user->achievements()->attach($first, ['achieved' => true]);
    $user->achievements()->attach($second, ['achieved' => false]);
    $user->achievements()->attach($foreign, ['achieved' => true]);
    $otherUser->achievements()->attach($second, ['achieved' => true]);
    actingAs($user);

    get(route('game.show', $game))
        ->assertOk()
        ->assertSee('1 of 2 unlocked');
});

test('game details replace the loading state when the fetched achievements event arrives', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    $achievement = Achievement::factory()->for($game)->create();
    $details = Livewire::actingAs($user)->test('pages::game', ['game' => $game])
        ->assertSee('Loading achievements from Steam…');
    $user->achievements()->attach($achievement, ['achieved' => true]);
    $user->steamGames()->updateExistingPivot($game->id, ['achievements_fetched_at' => now()]);

    $details->dispatch("echo-private:App.Models.User.{$user->id},UserAchievementsFetched");

    $details->assertSee('1 of 1 unlocked')
        ->assertDontSee('Loading achievements from Steam…');
});

test('the library marks only games that are played together', function (): void {
    [$user, $partner] = User::factory()->count(2)->sequence(['name' => 'Player One'], ['name' => 'Player Two'])->create();
    [$connected, $requested, $solo] = SteamGame::factory()->count(3)->sequence(['name' => 'Connected Game'], ['name' => 'Requested Game'], ['name' => 'Solo Game'])->create();
    $user->steamGames()->attach([$connected->id, $requested->id, $solo->id]);
    GameConnection::factory()->for($connected)->for($partner, 'requester')->for($user, 'recipient')->accepted()->create();
    GameConnection::factory()->for($requested)->for($user, 'requester')->for($partner, 'recipient')->create();
    GameConnection::factory()->for($solo)->accepted()->create();
    actingAs($user);

    get(route('library'))->assertOk()
        ->assertSee('Playing Connected Game with Player Two')
        ->assertDontSee('Playing Requested Game')
        ->assertDontSee('Playing Solo Game');
});

test('game details show how far a connection is', function (string $role, bool $isAccepted, string $message): void {
    [$user, $partner] = User::factory()->count(2)->sequence(['name' => 'Player One'], ['name' => 'Player Two'])->create();
    $game = SteamGame::factory()->create(['name' => 'Shared Game']);
    $user->steamGames()->attach($game);
    GameConnection::factory()->for($game)
        ->for($role === 'requester' ? $user : $partner, 'requester')
        ->for($role === 'requester' ? $partner : $user, 'recipient')
        ->create(['accepted_at' => $isAccepted ? now() : null]);
    actingAs($user);

    get(route('game.show', $game))->assertOk()->assertSee($message);
})->with([
    'sent request'     => ['requester', false, 'Waiting for Player Two to answer your request'],
    'received request' => ['recipient', false, 'Player Two wants to play this with you'],
    'connected'        => ['recipient', true, 'Playing Shared Game with Player Two'],
]);

test('game details offer to play an unconnected game together', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game);
    actingAs($user);

    get(route('game.show', $game))->assertOk()->assertSee('Play together: '.$game->name);
});

test('the library warns about private games until Steam shares them', function (): void {
    $user = User::factory()->create(['has_private_games' => true]);
    actingAs($user);

    $page = Livewire::test('pages::library')
        ->assertSee('Your Steam profile might be private')
        ->assertSee('https://steamcommunity.com/my/edit/settings');

    $user->update(['has_private_games' => false]);

    $page->dispatch('echo-private:App.Models.User.'.$user->id.',UserLibraryStatusChanged')
        ->assertDontSee('Your Steam profile might be private');
});
