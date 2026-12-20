<?php

declare(strict_types=1);

use App\Jobs\FetchUserSteamGameAchievements;
use App\Models\Achievement;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
use App\Steam\SteamAchievementDto;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Queue\Middleware\RateLimited;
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
    Steam::shouldReceive('getGameAchievementProgress')->never();

    $result = (new FetchUserSteamGameAchievements($user->id, 1))->handle();

    expect($result)->toBeNull();
});

it('stores player-specific achievement counts for an owned game', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Steam::shouldReceive('getGameAchievementProgress')
        ->once()
        ->andReturn(['unlocked' => 4, 'total' => 10]);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    $pivot = $user->steamGames()->findOrFail($game->id)->pivot;
    expect($pivot->achievement_unlocked)->toBe(4);
    expect($pivot->achievement_total)->toBe(10);
    expect($pivot->achievements_fetched_at)->not->toBeNull();
});

it('leaves a game alone when it is not in the players library', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    Steam::shouldReceive('getGameAchievementProgress')->never();

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($user->steamGames()->count())->toBe(0);
});

it('skips a queued achievement check after a game leaves focus', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game);
    Steam::shouldReceive('getGameAchievementProgress')->never();

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($user->steamGames()->findOrFail($game->id)->pivot->achievement_total)->toBeNull();
});

it('cannot restore achievement data if a game leaves focus during the Steam request', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Steam::shouldReceive('getGameAchievementProgress')
        ->once()
        ->andReturnUsing(function () use ($user, $game): array {
            $user->steamGames()->updateExistingPivot($game->id, ['focused_at' => null]);

            return ['unlocked' => 4, 'total' => 10];
        });
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($user->steamGames()->findOrFail($game->id)->pivot->achievement_total)->toBeNull();
});

it('records unavailable progress without inventing a count', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Steam::shouldReceive('getGameAchievementProgress')->once()->andReturn(null);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    $pivot = $user->steamGames()->findOrFail($game->id)->pivot;
    expect($pivot->achievement_total)->toBeNull();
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
    Steam::shouldReceive('getGameAchievementProgress')->once()->andReturn(['unlocked' => 1, 'total' => 2]);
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
    Steam::shouldReceive('getGameAchievementProgress')->once()->andReturn(null);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn(null);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    $this->assertModelExists($achievement);
});

it('removes saved achievements when Steam reports an empty list', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Achievement::factory()->for($game)->create();
    Steam::shouldReceive('getGameAchievementProgress')->once()->andReturn(null);
    Steam::shouldReceive('getGameAchievements')->once()->andReturn([]);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($game->achievements()->count())->toBe(0);
});

it('syncs achievements again when progress has not changed', function (): void {
    $this->travelTo('2026-01-01 12:00:00');
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Steam::shouldReceive('getGameAchievementProgress')->twice()->andReturn(['unlocked' => 1, 'total' => 1]);
    Steam::shouldReceive('getGameAchievements')->twice()->andReturn(
        [new SteamAchievementDto('FIRST', 'First', false, null, 'icon', 'gray')],
        [new SteamAchievementDto('SECOND', 'Second', false, null, 'icon', 'gray')],
    );

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();
    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($game->achievements()->pluck('name')->all())->toBe(['SECOND']);
});

it('stops showing pending progress after a focused game exhausts retries', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->failed(new RuntimeException('Steam unavailable'));

    $pivot = $user->steamGames()->findOrFail($game->id)->pivot;
    expect($pivot->achievement_total)->toBeNull();
    expect($pivot->achievements_fetched_at)->not->toBeNull();
});

it('does not mark unfocused games as checked when their queued job fails', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->failed(new RuntimeException('Steam unavailable'));

    expect($user->steamGames()->findOrFail($game->id)->pivot->achievements_fetched_at)->toBeNull();
});
