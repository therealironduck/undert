<?php

declare(strict_types=1);

use App\Events\UserAchievementsFetched;
use App\Jobs\FetchUserSteamGameAchievements;
use App\Models\Achievement;
use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
use App\Steam\SteamAchievementDto;
use App\Steam\SteamPlayerAchievementDto;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;

it('stops retrying six hours after the achievement check is queued', function (): void {
    $this->travelTo('2026-01-01 12:00:00');
    $job = new FetchUserSteamGameAchievements(1, 2);

    expect($job->retryUntil()->format('Y-m-d H:i:s'))->toBe('2026-01-01 18:00:00');
});

it('applies the Steam achievement rate limit before checking progress', function (): void {
    $limiterWasCalled = false;
    RateLimiter::for('steam-achievements', function () use (&$limiterWasCalled): Limit {
        $limiterWasCalled = true;

        return Limit::none();
    });
    $job = new FetchUserSteamGameAchievements(1, 2);

    $middleware = $job->middleware();
    $middleware[0]->handle($job, fn (): null => null);

    expect($middleware)->toHaveCount(1);
    expect($middleware[0])->toBeInstanceOf(RateLimited::class);
    expect($limiterWasCalled)->toBeTrue();
});

it('skips an achievement check when its user has been deleted', function (): void {
    $user = User::factory()->create();
    $user->delete();
    Steam::shouldReceive('getPlayerAchievements')->never();

    $result = (new FetchUserSteamGameAchievements($user->id, 1))->handle();

    expect($result)->toBeNull();
});

it('marks a successful achievement check as fetched', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn([]);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    $pivot = $user->steamGames()->findOrFail($game->id)->pivot;
    expect($pivot->achievements_fetched_at)->not->toBeNull();
});

it('leaves a game alone when it is not in the players library', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    Steam::shouldReceive('getPlayerAchievements')->never();

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($user->steamGames()->count())->toBe(0);
});

it('skips a queued achievement check after a game leaves focus', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game);
    Steam::shouldReceive('getPlayerAchievements')->never();

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($user->steamGames()->findOrFail($game->id)->pivot->achievements_fetched_at)->toBeNull();
});

it('cannot restore achievement data if a game leaves focus during the Steam request', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Steam::shouldReceive('getPlayerAchievements')
        ->once()
        ->andReturnUsing(function () use ($user, $game): array {
            $user->steamGames()->updateExistingPivot($game->id, ['focused_at' => null]);

            return [new SteamPlayerAchievementDto('ONE', true, 1788704674)];
        });
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($user->steamGames()->findOrFail($game->id)->pivot->achievements_fetched_at)->toBeNull();
});

it('marks an unavailable achievement check as fetched', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn(null);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    $pivot = $user->steamGames()->findOrFail($game->id)->pivot;
    expect($pivot->achievements_fetched_at)->not->toBeNull();
});

it('adds, updates, and removes game achievements by name', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $otherGame = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    $existing = Achievement::factory()->for($game)->create(['name' => 'EXISTING', 'display_name' => 'Old label']);
    Achievement::factory()->for($game)->create(['name' => 'REMOVED']);
    $otherAchievement = Achievement::factory()->for($otherGame)->create(['name' => 'REMOVED']);
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn([
        new SteamPlayerAchievementDto('EXISTING', true, 1788704674),
        new SteamPlayerAchievementDto('ADDED', false, 0),
    ]);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn([
        new SteamAchievementDto('EXISTING', 'New label', true, null, 'https://example.com/new.png', 'https://example.com/new-gray.png'),
        new SteamAchievementDto('ADDED', 'New achievement', false, 'Win a game', 'https://example.com/added.png', 'https://example.com/added-gray.png'),
    ]);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    $saved = $game->achievements()->orderBy('name')->get();
    expect($saved->pluck('name')->all())->toBe(['ADDED', 'EXISTING']);
    expect($saved->last()->id)->toBe($existing->id);
    expect($saved->last()->display_name)->toBe('New label');
    expect($saved->last()->hidden)->toBeTrue();
    expect($saved->last()->description)->toBeNull();
    expect($saved->last()->icon)->toBe('https://example.com/new.png');
    expect($saved->last()->icon_gray)->toBe('https://example.com/new-gray.png');
    expect($saved->first()->description)->toBe('Win a game');
    $this->assertModelExists($otherAchievement);
});

it('keeps saved achievements when Steam has no schema', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    $achievement = Achievement::factory()->for($game)->create();
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn(null);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    $this->assertModelExists($achievement);
});

it('removes saved achievements when Steam reports an empty list', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Achievement::factory()->for($game)->create();
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn(null);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn([]);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($game->achievements()->count())->toBe(0);
});

it('syncs achievements again when progress has not changed', function (): void {
    $this->travelTo('2026-01-01 12:00:00');
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Steam::shouldReceive('getPlayerAchievements')->twice()->andReturn([
        new SteamPlayerAchievementDto('FIRST', true, 1788704674),
    ]);
    Steam::shouldReceive('getGameAchievements')->twice()->andReturn(
        [new SteamAchievementDto('FIRST', 'First', false, null, 'icon', 'gray')],
        [new SteamAchievementDto('SECOND', 'Second', false, null, 'icon', 'gray')],
    );

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();
    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($game->achievements()->pluck('name')->all())->toBe(['SECOND']);
});

it('syncs player achievements without changing other users or games', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $game = SteamGame::factory()->create();
    $otherGame = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    $first = Achievement::factory()->for($game)->create(['name' => 'FIRST']);
    $second = Achievement::factory()->for($game)->create(['name' => 'SECOND']);
    $stale = Achievement::factory()->for($game)->create(['name' => 'STALE']);
    $otherAchievement = Achievement::factory()->for($otherGame)->create();
    $user->achievements()->attach($first, ['achieved' => false, 'unlock_time' => 0]);
    $user->achievements()->attach($stale, ['achieved' => true, 'unlock_time' => 100]);
    $user->achievements()->attach($otherAchievement, ['achieved' => true, 'unlock_time' => 200]);
    $otherUser->achievements()->attach($stale, ['achieved' => true, 'unlock_time' => 300]);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn([
        new SteamPlayerAchievementDto('FIRST', true, 1788704674),
        new SteamPlayerAchievementDto('SECOND', false, 0),
    ]);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    $firstPivot = $user->achievements()->findOrFail($first->id)->pivot;
    $secondPivot = $user->achievements()->findOrFail($second->id)->pivot;
    expect((bool) $firstPivot->achieved)->toBeTrue();
    expect($firstPivot->unlock_time)->toBe(1788704674);
    expect((bool) $secondPivot->achieved)->toBeFalse();
    expect($secondPivot->unlock_time)->toBe(0);
    expect($user->achievements()->whereKey($stale->id)->exists())->toBeFalse();
    expect($user->achievements()->whereKey($otherAchievement->id)->exists())->toBeTrue();
    expect($otherUser->achievements()->whereKey($stale->id)->exists())->toBeTrue();
});

it('keeps player achievements when Steam cannot provide a player list', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    $achievement = Achievement::factory()->for($game)->create();
    $user->achievements()->attach($achievement, ['achieved' => true, 'unlock_time' => 1788704674]);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn(null);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($user->achievements()->whereKey($achievement->id)->exists())->toBeTrue();
});

it('stops showing pending progress after a focused game exhausts retries', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->failed(new RuntimeException('Steam unavailable'));

    $pivot = $user->steamGames()->findOrFail($game->id)->pivot;
    expect($pivot->achievements_fetched_at)->not->toBeNull();
    expect((bool) $pivot->achievements_fetch_failed)->toBeTrue();
});

it('does not mark unfocused games as checked when their queued job fails', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->failed(new RuntimeException('Steam unavailable'));

    expect($user->steamGames()->findOrFail($game->id)->pivot->achievements_fetched_at)->toBeNull();
});

it('saves player progress when Steam has no schema for the game', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn([
        new SteamPlayerAchievementDto('FIRST', true, 1788704674),
        new SteamPlayerAchievementDto('SECOND', false, 0),
    ]);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($game->achievements()->orderBy('name')->pluck('display_name')->all())->toBe(['FIRST', 'SECOND']);
    expect($user->achievements()->wherePivot('achieved', true)->pluck('name')->all())->toBe(['FIRST']);
});

it('saves player progress before retrying a failed schema request', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetch_failed' => true]);
    Steam::shouldReceive('getGameAchievements')->once()->andThrow(new RuntimeException('Schema unavailable'));
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn([new SteamPlayerAchievementDto('FIRST', true, 1788704674)]);

    expect(fn () => (new FetchUserSteamGameAchievements($user->id, $game->id))->handle())
        ->toThrow(RuntimeException::class, 'Schema unavailable');

    $pivot = $user->steamGames()->findOrFail($game->id)->pivot;
    expect($user->achievements()->pluck('name')->all())->toBe(['FIRST']);
    expect($pivot->achievements_fetched_at)->not->toBeNull();
    expect((bool) $pivot->achievements_fetch_failed)->toBeFalse();
});

it('stays pending when neither the schema nor player progress can be fetched', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Steam::shouldReceive('getGameAchievements')->once()->andThrow(new RuntimeException('Schema unavailable'));
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn(null);

    expect(fn () => (new FetchUserSteamGameAchievements($user->id, $game->id))->handle())
        ->toThrow(RuntimeException::class, 'Schema unavailable');

    expect($user->steamGames()->findOrFail($game->id)->pivot->achievements_fetched_at)->toBeNull();
});

it('tells only the player that their achievements were fetched', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Event::fake([UserAchievementsFetched::class]);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn([]);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    Event::assertDispatchedOnce(UserAchievementsFetched::class);
    Event::assertDispatched(fn (UserAchievementsFetched $event): bool => $event->gameId === $game->id
        && array_column($event->broadcastOn(), 'name') === ['private-App.Models.User.'.$user->id]);
});

it('tells the player when a focused game exhausts its retries', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Event::fake([UserAchievementsFetched::class]);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->failed();

    Event::assertDispatched(fn (UserAchievementsFetched $event): bool => $event->userId === $user->id && $event->gameId === $game->id);
});

it('does not announce achievements when nothing was saved', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Event::fake([UserAchievementsFetched::class]);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturnUsing(function () use ($user, $game): array {
        $user->steamGames()->updateExistingPivot($game->id, ['focused_at' => null]);

        return [];
    });
    $job = new FetchUserSteamGameAchievements($user->id, $game->id);

    $job->handle();
    $job->failed();

    Event::assertNotDispatched(UserAchievementsFetched::class);
});

it('tells the connected partner too when achievements were fetched', function (): void {
    [$user, $partner, $requester] = User::factory()->count(3)->create();
    $game = SteamGame::factory()->create();
    GameConnection::factory()->for($game)->for($partner, 'requester')->for($user, 'recipient')->accepted()->create();
    GameConnection::factory()->for($game)->for($requester, 'requester')->for($user, 'recipient')->create();
    GameConnection::factory()->for($requester, 'requester')->for($user, 'recipient')->accepted()->create();

    $channels = (new UserAchievementsFetched($user->id, $game->id))->broadcastOn();

    expect(array_column($channels, 'name'))->toEqualCanonicalizing([
        'private-App.Models.User.'.$user->id,
        'private-App.Models.User.'.$partner->id,
    ]);
});

it('fetches the achievements of a game with its own page without focus', function (): void {
    $user = User::factory()->create();
    $game = ownIsaac($user, pivot: []);
    Steam::shouldReceive('getPlayerAchievements')->once()->andReturn([new SteamPlayerAchievementDto('1', true, 1788704674)]);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn([new SteamAchievementDto('1', 'Magdalene', false, null, 'icon', 'gray')]);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($user->steamGames()->sole()->pivot->achievements_fetched_at)->not->toBeNull();
    expect($user->achievements()->sole()->pivot->achieved)->toBeTruthy();
});

it('gives up on a game with its own page without focus', function (): void {
    $user = User::factory()->create();
    $game = ownIsaac($user, pivot: []);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->failed();

    expect($user->steamGames()->sole()->pivot->achievements_fetch_failed)->toBeTruthy();
});
