<?php

use App\Models\Achievement;
use App\Models\SteamGame;
use App\Models\User;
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

test('focused games show the players unlock progress and a locked achievement', function (): void {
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
    $otherUser->achievements()->attach($locked, ['achieved' => true]);
    actingAs($user);

    get(route('dashboard'))
        ->assertOk()
        ->assertSee('Progress Game')
        ->assertSee('src="https://example.test/landscape.jpg"', false)
        ->assertSee('1/2 · 50%')
        ->assertSee('aria-valuenow="50"', false)
        ->assertSee('Next Goal')
        ->assertSee('Collect 100 coins to finish the level.')
        ->assertSee('https://example.test/locked.png')
        ->assertDontSee('Already Done')
        ->assertDontSee('Different Game Goal');
});

test('a locked achievement without an icon uses the placeholder image', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $achievement = Achievement::factory()->for($game)->create(['icon_gray' => '']);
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
        ->assertSee('Progress pending')
        ->assertSee('Finding your achievements…')
        ->assertSee('No achievements available')
        ->assertSee('1/1 · 100%')
        ->assertSee('All achievements unlocked.')
        ->assertDontSee('No game in focus');
});

test('the achievement to reach stays the same until it is unlocked', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $achievements = Achievement::factory()->for($game)->count(20)->sequence(fn ($sequence): array => ['name' => 'GOAL_'.$sequence->index])->create();
    $user->achievements()->attach($achievements, ['achieved' => false]);

    $dashboard = Livewire::actingAs($user)->test('pages::dashboard');
    $target = $dashboard->get('targetIds')[$game->id];

    foreach (range(1, 5) as $poll) {
        $dashboard->call('$refresh')->assertSet('targetIds', [$game->id => $target]);
    }

    $user->achievements()->updateExistingPivot($target, ['achieved' => true]);
    $dashboard->call('$refresh');

    expect($dashboard->get('targetIds')[$game->id])->not->toBe($target);
});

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
        ->assertSeeInOrder(['src="https://example.test/landscape.jpg"', 'library_600x900.jpg', 'icon.jpg', 'game-placeholder.svg', 'fallbacks.shift()'], false);
});
