<?php

declare(strict_types=1);

use App\Jobs\FetchUserSteamGameAchievements;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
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

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    expect($user->steamGames()->findOrFail($game->id)->pivot->achievement_total)->toBeNull();
});

it('records unavailable progress without inventing a count', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Steam::shouldReceive('getGameAchievementProgress')->once()->andReturn(null);

    (new FetchUserSteamGameAchievements($user->id, $game->id))->handle();

    $pivot = $user->steamGames()->findOrFail($game->id)->pivot;
    expect($pivot->achievement_total)->toBeNull();
    expect($pivot->achievements_fetched_at)->not->toBeNull();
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
