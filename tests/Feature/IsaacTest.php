<?php

use App\Enums\AchievementType;
use App\Enums\DedicatedGame;
use App\Games\CuratedAchievement;
use App\Jobs\FetchSteamGameLandscapeImage;
use App\Jobs\FetchUserSteamGameAchievements;
use App\Models\Achievement;
use App\Models\AchievementGoal;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/** @return array<int, string> */
function isaacGoals(User $user): array
{
    return AchievementGoal::query()->with('achievement')->whereBelongsTo($user)->orderBy('slot')->get()->pluck('achievement.name', 'slot')->all();
}

test('only owners of the game see its page and the link to it', function (): void {
    fakeIsaacCatalog();
    [$owner, $other] = User::factory()->count(2)->create();
    ownIsaac($owner);

    actingAs($other);
    get(route('games.isaac'))->assertNotFound();
    get(route('dashboard'))->assertOk()->assertDontSee(route('games.isaac'));

    actingAs($owner);
    get(route('games.isaac'))->assertOk();
    get(route('dashboard'))->assertOk()->assertSee(route('games.isaac'));
});

test('a roll puts an active achievement between two passive ones that the player can unlock now', function (): void {
    fakeIsaacCatalog(
        new CuratedAchievement('1', 'Unlocked', weight: 5, type: AchievementType::Passive),
        new CuratedAchievement('2', 'Free', weight: 1, type: AchievementType::Passive),
        new CuratedAchievement('3', 'Dependency unlocked', weight: 1, type: AchievementType::Passive, requires: ['1']),
        new CuratedAchievement('4', 'Dependency locked', weight: 5, type: AchievementType::Active, requires: ['2']),
        new CuratedAchievement('5', 'Not reviewed'),
        new CuratedAchievement('6', 'Free too', weight: 1, type: AchievementType::Active),
        new CuratedAchievement('7', 'Unknown to Steam', weight: 5, type: AchievementType::Active),
    );
    $user = User::factory()->create();
    ownIsaac($user, ['1' => true, '2' => false, '3' => false, '4' => false, '5' => false, '6' => false]);

    Livewire::actingAs($user)->test('pages::isaac')
        ->assertSee('Roll achievements')
        ->call('roll')
        ->assertDontSee('Roll achievements')
        ->assertSee('There is nothing else to roll right now.');

    $goals = isaacGoals($user);
    expect($goals)->toHaveKeys([1, 2, 3])->toHaveCount(3)->toContain('2')->toContain('3');
    expect($goals[2])->toBe('6');
});

test('a roll leaves slots empty when fewer achievements are available', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'Only one', weight: 1, type: AchievementType::Passive), new CuratedAchievement('2', 'Blocked', weight: 1, type: AchievementType::Passive, requires: ['1']));
    $user = User::factory()->create();
    ownIsaac($user, ['1' => false, '2' => false]);

    Livewire::actingAs($user)->test('pages::isaac')->call('roll')->call('roll');

    expect(isaacGoals($user))->toBe([1 => '1']);
});

test('an empty slot can be rolled on its own', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First', weight: 1, type: AchievementType::Active), new CuratedAchievement('2', 'Second', weight: 1, type: AchievementType::Active));
    $user = User::factory()->create();
    ownIsaac($user, ['1' => false, '2' => false]);

    $page = Livewire::actingAs($user)->test('pages::isaac')->call('roll', 2);
    $rolled = isaacGoals($user);
    expect($rolled)->toHaveKeys([2])->toHaveCount(1);

    $page->call('roll', 2)->call('roll', 4);
    expect(isaacGoals($user))->toBe($rolled);
});

test('locked Isaac achievements are shown with their coloured icon', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First', weight: 1, type: AchievementType::Passive));
    $user = User::factory()->create();
    $game = ownIsaac($user, ['1' => false], ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $icon = $game->achievements()->sole()->iconUrl(true);

    Livewire::actingAs($user)->test('pages::isaac')->call('roll')->assertSee($icon);
    Livewire::actingAs($user)->test('pages::game', ['game' => $game])->assertSee($icon);
});

test('a reroll replaces one goal with a new achievement of the same type', function (): void {
    fakeIsaacCatalog(...array_map(fn (int $name): CuratedAchievement => new CuratedAchievement((string) $name, 'Goal', weight: 1, type: $name > 2 ? AchievementType::Active : AchievementType::Passive), range(1, 4)));
    $user = User::factory()->create();
    ownIsaac($user, ['1' => false, '2' => false, '3' => false, '4' => false]);
    $page = Livewire::actingAs($user)->test('pages::isaac')->call('roll');
    $before = isaacGoals($user);
    $unused = array_values(array_diff(['1', '2', '3', '4'], $before));
    $seenId = Achievement::query()->firstWhere('name', $before[2])->id;

    $page->call('reroll', 2, $seenId);
    $after = isaacGoals($user);
    expect($after)->toBe([1 => $before[1], 2 => $unused[0], 3 => $before[3]]);

    $page->call('reroll', 2, $seenId);
    expect(isaacGoals($user))->toBe($after);
});

test('a slot stays empty when only achievements of the other type are left', function (): void {
    fakeIsaacCatalog(...array_map(fn (int $name): CuratedAchievement => new CuratedAchievement((string) $name, 'Goal', weight: 1, type: AchievementType::Active), range(1, 2)));
    $user = User::factory()->create();
    ownIsaac($user, ['1' => false, '2' => false]);

    Livewire::actingAs($user)->test('pages::isaac')
        ->call('roll', 1)
        ->assertSee(['Roll achievements', 'Nothing to roll here right now'])
        ->call('roll')
        ->assertDontSee('Roll achievements')
        ->assertSeeInOrder(['Nothing to roll here right now', 'Active', 'Reroll', 'Passive', 'Nothing to roll here right now']);

    expect(isaacGoals($user))->toHaveKeys([2])->toHaveCount(1);
});

test('a goal in a slot of the other type is dropped and can be rolled again', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First', weight: 1, type: AchievementType::Active));
    $user = User::factory()->create();
    $game = ownIsaac($user, ['1' => false]);
    AchievementGoal::factory()->for($user)->for($game)->for($game->achievements()->sole())->create(['slot' => 1]);

    Livewire::actingAs($user)->test('pages::isaac')
        ->assertDontSee('Reroll')
        ->call('roll');

    expect(isaacGoals($user))->toBe([2 => '1']);
});

test('a reroll can pick the achievement of a goal in a slot of the other type', function (): void {
    fakeIsaacCatalog(...array_map(fn (int $name): CuratedAchievement => new CuratedAchievement((string) $name, 'Goal', weight: 1, type: AchievementType::Active), range(1, 2)));
    $user = User::factory()->create();
    $game = ownIsaac($user, ['1' => false, '2' => false]);
    [$misplaced, $current] = $game->achievements()->orderBy('name')->get();
    AchievementGoal::factory()->for($user)->for($game)->for($misplaced)->create(['slot' => 1]);
    AchievementGoal::factory()->for($user)->for($game)->for($current)->create(['slot' => 2]);

    Livewire::actingAs($user)->test('pages::isaac')->call('reroll', 2, $current->id);

    expect(isaacGoals($user))->toBe([2 => '1']);
});

test('the page says that every DLC is needed', function (): void {
    fakeIsaacCatalog();
    $user = User::factory()->create();
    ownIsaac($user, ['1' => false]);

    Livewire::actingAs($user)->test('pages::isaac')->assertSee(['You need every DLC:', 'Afterbirth, Afterbirth+, Repentance and Repentance+']);
});

test('a reroll keeps the goal when nothing else is available', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'Only one', weight: 1, type: AchievementType::Passive));
    $user = User::factory()->create();
    ownIsaac($user, ['1' => false]);

    Livewire::actingAs($user)->test('pages::isaac')
        ->call('roll')
        ->assertDontSee('Reroll')
        ->call('reroll', 1, Achievement::query()->sole()->id);

    expect(isaacGoals($user))->toBe([1 => '1']);
});

test('a goal shows its hint and wiki link, and can be replaced once it is unlocked', function (): void {
    fakeIsaacCatalog(
        new CuratedAchievement('1', 'First', weight: 1, type: AchievementType::Passive, hint: 'Defeat <b>Mom</b>', wikiUrl: 'https://example.test/first'),
        new CuratedAchievement('2', 'Second', weight: 1, type: AchievementType::Passive, requires: ['1']),
    );
    $user = User::factory()->create();
    $game = ownIsaac($user, ['1' => false, '2' => false]);
    $page = Livewire::actingAs($user)->test('pages::isaac')
        ->call('roll')
        ->assertSee(['Goal 1', 'Defeat <b>Mom</b>', 'https://example.test/first'])
        ->assertDontSee('Achievement unlocked');
    $first = Achievement::query()->firstWhere('name', '1');
    $user->achievements()->updateExistingPivot($first->id, ['achieved' => true]);

    $page->dispatch('echo-private:App.Models.User.'.$user->id.',UserAchievementsFetched', ['userId' => $user->id, 'gameId' => $game->id])
        ->assertSee('Achievement unlocked')
        ->assertSee('Roll next')
        ->call('reroll', 1, $first->id);

    expect(isaacGoals($user))->toBe([1 => '2']);
});

test('the first visit fetches the achievements although the game is not in focus', function (): void {
    fakeIsaacCatalog();
    Queue::fake([FetchUserSteamGameAchievements::class, FetchSteamGameLandscapeImage::class]);
    $user = User::factory()->create();
    $game = ownIsaac($user, pivot: []);

    Livewire::actingAs($user)->test('pages::isaac')->assertSee('Loading achievements from Steam…');

    Queue::assertPushed(fn (FetchUserSteamGameAchievements $job): bool => $job->userId === $user->id && $job->gameId === $game->id);
    Queue::assertPushed(FetchSteamGameLandscapeImage::class, 1);
});

test('a visit refreshes progress from over a day ago and keeps it on screen meanwhile', function (string $fetchedAt, int $fetches): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First', weight: 1, type: AchievementType::Passive));
    Queue::fake([FetchUserSteamGameAchievements::class, FetchSteamGameLandscapeImage::class]);
    $this->travelTo('2026-01-02 12:00:00');
    $user = User::factory()->create();
    ownIsaac($user, ['1' => false], ['achievements_fetched_at' => $fetchedAt]);

    Livewire::actingAs($user)->test('pages::isaac')->assertSee(['0/1', 'Roll achievements']);

    Queue::assertPushed(FetchUserSteamGameAchievements::class, $fetches);
})->with([
    'over a day ago' => ['2026-01-01 11:59:59', 1],
    'a day ago'      => ['2026-01-01 12:00:00', 0],
]);

test('a refresh fetches once and blocks rolling until Steam has answered', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First', weight: 1, type: AchievementType::Passive));
    Queue::fake([FetchUserSteamGameAchievements::class]);
    $user = User::factory()->create();
    ownIsaac($user, ['1' => false]);

    Livewire::actingAs($user)->test('pages::isaac')
        ->call('refreshAchievements')
        ->assertSee('Refreshing achievements…')
        ->assertDontSee('Roll achievements')
        ->call('refreshAchievements')
        ->call('roll');

    Queue::assertPushed(FetchUserSteamGameAchievements::class, 1);
    expect(isaacGoals($user))->toBe([]);
});

test('the page explains why there is nothing to work on', function (array $achievements, array $pivot, string $message): void {
    fakeIsaacCatalog();
    $user = User::factory()->create();
    $game = ownIsaac($user, $achievements, ['achievements_fetched_at' => now(), ...$pivot]);

    if (in_array($message, ['Steam did not share your progress.', 'https://steamcommunity.com/my/edit/settings'], true)) {
        Achievement::factory()->for($game)->create();
    }

    Livewire::actingAs($user)->test('pages::isaac')->assertSee($message);
})->with([
    'nothing reviewed'  => [['1' => false], [], 'There is nothing to roll right now.'],
    'private profile'   => [[], [], 'Steam did not share your progress.'],
    'privacy settings'  => [[], [], 'https://steamcommunity.com/my/edit/settings'],
    'no achievements'   => [[], [], 'No achievements available yet.'],
    'outdated progress' => [['1' => false], ['achievements_fetch_failed' => true], 'Your last known progress is shown.'],
]);

test('a completed game shows one panel instead of the goals, also during a refresh', function (): void {
    Queue::fake();
    fakeIsaacCatalog(new CuratedAchievement('1', 'First', weight: 1, type: AchievementType::Passive), new CuratedAchievement('2', 'Second', weight: 1, type: AchievementType::Passive));
    $user = User::factory()->create();
    $game = ownIsaac($user, ['1' => false, '2' => true]);
    $page = Livewire::actingAs($user)->test('pages::isaac')
        ->call('roll')
        ->assertSee('Goal 1')
        ->assertDontSee('All achievements unlocked');

    $user->achievements()->updateExistingPivot($game->achievements()->where('name', '1')->sole(), ['achieved' => true]);

    $page->call('$refresh')
        ->assertSee('All achievements unlocked')
        ->assertSee('You have unlocked all 2 achievements.')
        ->assertDontSee(['Achievements to work on', 'Goal 1', 'There is nothing else to roll right now.'])
        ->call('refreshAchievements')
        ->assertSee(['All achievements unlocked', 'Loading achievements from Steam…'])
        ->assertDontSee('Goal 1');
});

test('goals belong to one player', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First', weight: 1, type: AchievementType::Passive), new CuratedAchievement('2', 'Second', weight: 1, type: AchievementType::Passive));
    [$user, $other] = User::factory()->count(2)->create();
    $game = ownIsaac($user, ['1' => false, '2' => false]);
    $foreignGoal = AchievementGoal::factory()->for($other)->for($game)->for($game->achievements()->firstOrFail())->create();

    Livewire::actingAs($user)->test('pages::isaac')
        ->assertDontSee('Reroll')
        ->call('reroll', 1, $foreignGoal->achievement_id);

    expect($foreignGoal->fresh()->achievement_id)->toBe($foreignGoal->achievement_id);
    expect(isaacGoals($user))->toBe([]);
});

test('a focused Isaac only points to its page and can leave focus without losing goals', function (string $page): void {
    fakeIsaacCatalog();
    $user = User::factory()->create();
    $game = ownIsaac($user, ['1' => false], ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    AchievementGoal::factory()->for($user)->for($game)->for($game->achievements()->sole())->create();

    Livewire::actingAs($user)->test($page, $page === 'pages::game' ? ['game' => $game] : [])
        ->assertSee('has its own page. You can safely remove it from focus.')
        ->assertSee('Open Isaac page')
        ->assertDontSee(['Roll for achievement', 'Total unlock progress', 'Play together: ', 'Swap The Binding'])
        ->call('removeFromFocus', $game->id)
        ->assertDontSee('You can safely remove it from focus.');

    expect($user->steamGames()->sole()->pivot)
        ->focused_at->toBeNull()
        ->achievements_fetched_at->not->toBeNull();
    expect(isaacGoals($user))->toBe([1 => '1']);
})->with(['pages::dashboard', 'pages::game']);

test('the game page of an unfocused Isaac links to its page instead of offering focus', function (): void {
    fakeIsaacCatalog();
    $user = User::factory()->create();
    $game = ownIsaac($user);

    Livewire::actingAs($user)->test('pages::game', ['game' => $game])
        ->assertSee('Open Isaac page')
        ->assertDontSee('Add to focus');
});

test('the normal roll and new connections are refused for Isaac', function (): void {
    [$user, $friend] = User::factory()->count(2)->create();
    $game = ownIsaac($user, ['1' => false], ['focused_at' => now(), 'achievements_fetched_at' => now()]);

    expect(fn () => $user->rollAchievement($game->id))->toThrow(NotFoundHttpException::class);
    expect(fn () => $user->requestGameConnection($game->id, $friend->id))->toThrow(NotFoundHttpException::class);
    expect($user->steamGames()->sole()->pivot->focused_achievement_id)->toBeNull();
});

test('an old request to play Isaac together can only be declined', function (): void {
    fakeIsaacCatalog();
    [$user, $friend] = User::factory()->count(2)->create();
    $game = ownIsaac($user);
    $friend->steamGames()->attach($game);
    $request = GameConnection::factory()->for($game)->for($friend, 'requester')->for($user, 'recipient')->create();

    Livewire::actingAs($user)->test('game-connection-dialog')
        ->call('open', $game->id)
        ->assertSeeHtml('aria-label="Decline ')
        ->assertDontSeeHtml('aria-label="Accept ');
    Livewire::actingAs($user)->test('pages::dashboard')
        ->assertDontSeeHtml('aria-label="Accept ')
        ->call('acceptRequest', $request->id)
        ->assertSee('This request is no longer open.');
    expect($request->fresh()->accepted_at)->toBeNull();

    Livewire::actingAs($user)->test('pages::dashboard')->call('declineRequest', $request->id);
    expect($request->fresh())->toBeNull();
});

test('players who are already connected in Isaac can still disconnect', function (): void {
    fakeIsaacCatalog();
    [$user, $partner] = User::factory()->count(2)->create();
    $game = ownIsaac($user);
    $partner->steamGames()->attach($game);
    $connection = GameConnection::factory()->for($game)->for($user, 'requester')->for($partner, 'recipient')->accepted()->create();

    Livewire::actingAs($user)->test('pages::game', ['game' => $game])->assertSee($partner->name);
    Livewire::actingAs($user)->test('game-connection-dialog')
        ->call('open', $game->id)
        ->assertDontSee('You can roll achievements together')
        ->call('remove', $connection->id)
        ->assertSee('This game has its own page');

    expect(GameConnection::query()->count())->toBe(0);
});

test('a goal knows its player and its game', function (): void {
    $goal = AchievementGoal::factory()->create();

    expect($goal->user)->toBeInstanceOf(User::class);
    expect($goal->steamGame)->toBeInstanceOf(SteamGame::class);
    expect($goal->steamGame->is($goal->achievement->steamGame))->toBeTrue();
    expect(DedicatedGame::tryFromAppId($goal->steamGame->app_id))->toBeNull();
});
