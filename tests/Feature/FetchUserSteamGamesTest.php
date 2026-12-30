<?php

declare(strict_types=1);

use App\Enums\UserFetchStatus;
use App\Events\UserLibraryStatusChanged;
use App\Jobs\FetchSteamGameLandscapeImage;
use App\Jobs\FetchUserSteamGameAchievements;
use App\Jobs\FetchUserSteamGames;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
use App\Steam\SteamGameDto;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

it('creates missing games and attaches all fetched games to only its user', function (UserFetchStatus $initialStatus): void {
    $user = User::factory()->create(['fetch_status' => $initialStatus]);
    $otherUser = User::factory()->create();
    $existingGame = SteamGame::factory()->create(['app_id' => 10, 'name' => 'Existing name']);
    $user->steamGames()->attach($existingGame, ['focused_at' => now()]);
    Queue::fake([FetchUserSteamGameAchievements::class, FetchSteamGameLandscapeImage::class]);

    $steam = Steam::fake([
        new SteamGameDto(10, 'Updated name'),
        new SteamGameDto(20, 'New game', str_repeat('a', 40)),
    ]);

    (new FetchUserSteamGames($user))->handle();

    expect($user->fresh()->fetch_status)->toBe(UserFetchStatus::Done);
    expect(SteamGame::query()->count())->toBe(2);
    expect($existingGame->fresh()->name)->toBe('Existing name');
    expect($user->steamGames()->pluck('app_id')->all())->toEqualCanonicalizing([10, 20]);
    expect($otherUser->steamGames()->count())->toBe(0);
    expect($steam->requestedUsers)->toHaveCount(1);
    expect($steam->requestedUsers[0]->is($user))->toBeTrue();
    expect(SteamGame::query()->where('app_id', 20)->firstOrFail()->image)
        ->toBe('https://media.steampowered.com/steamcommunity/public/images/apps/20/'.str_repeat('a', 40).'.jpg');
    Queue::assertPushed(FetchUserSteamGameAchievements::class, fn (FetchUserSteamGameAchievements $job): bool => $job->userId === $user->id && $job->gameId === $existingGame->id);
    Queue::assertPushed(FetchUserSteamGameAchievements::class, 1);
    Queue::assertPushed(FetchSteamGameLandscapeImage::class, fn (FetchSteamGameLandscapeImage $job): bool => $job->gameId === $existingGame->id);
    Queue::assertPushed(FetchSteamGameLandscapeImage::class, 1);
})->with([
    'pending' => UserFetchStatus::Pending,
    'done'    => UserFetchStatus::Done,
    'failed'  => UserFetchStatus::Failed,
]);

it('remembers that the games are private and keeps the known ones', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create();
    $user->steamGames()->attach($game);
    Steam::fake(null);

    (new FetchUserSteamGames($user))->handle();

    expect($user->fresh())
        ->has_private_games->toBeTrue()
        ->fetch_status->toBe(UserFetchStatus::Done);
    expect($user->steamGames()->pluck('steam_games.id')->all())->toBe([$game->id]);
});

it('forgets that the games were private once Steam shares them', function (array $games): void {
    $user = User::factory()->create(['has_private_games' => true]);
    Steam::fake($games);

    (new FetchUserSteamGames($user))->handle();

    expect($user->fresh()->has_private_games)->toBeFalse();
})->with([
    'games'         => [[new SteamGameDto(10, 'Game')]],
    'empty library' => [[]],
]);

it('leaves a user already fetching untouched', function (): void {
    $user = User::factory()->create(['fetch_status' => UserFetchStatus::Fetching]);
    $steam = Steam::fake([new SteamGameDto(10, 'Game')]);

    (new FetchUserSteamGames($user))->handle();

    expect($user->fresh()->fetch_status)->toBe(UserFetchStatus::Fetching);
    expect($steam->requestedUsers)->toBeEmpty();
    expect(SteamGame::query()->count())->toBe(0);
});

it('preserves existing art and skips recently fetched achievement progress', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create([
        'app_id' => 10,
        'image'  => 'https://example.com/existing-icon.jpg',
    ]);
    $user->steamGames()->attach($game, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    Queue::fake([FetchUserSteamGameAchievements::class, FetchSteamGameLandscapeImage::class]);
    Steam::fake([new SteamGameDto(10, 'Game')]);

    (new FetchUserSteamGames($user))->handle();

    expect($game->fresh()->image)->toBe('https://example.com/existing-icon.jpg');
    Queue::assertNotPushed(FetchUserSteamGameAchievements::class);
    Queue::assertPushed(FetchSteamGameLandscapeImage::class, fn (FetchSteamGameLandscapeImage $job): bool => $job->gameId === $game->id);
});

it('reloads recent achievement progress for focused games when requested', function (): void {
    $user = User::factory()->create();
    $focusedGame = SteamGame::factory()->create(['app_id' => 10]);
    $anotherFocusedGame = SteamGame::factory()->create(['app_id' => 30]);
    $otherGame = SteamGame::factory()->create(['app_id' => 20]);
    $user->steamGames()->attach($focusedGame, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $user->steamGames()->attach($anotherFocusedGame, ['focused_at' => now(), 'achievements_fetched_at' => now()]);
    $user->steamGames()->attach($otherGame);
    Queue::fake([FetchUserSteamGameAchievements::class, FetchSteamGameLandscapeImage::class]);
    Steam::fake([new SteamGameDto(10, 'Focused game'), new SteamGameDto(20, 'Other game')]);

    (new FetchUserSteamGames($user, true))->handle();

    Queue::assertPushed(FetchUserSteamGameAchievements::class, fn (FetchUserSteamGameAchievements $job): bool => $job->userId === $user->id && $job->gameId === $focusedGame->id);
    Queue::assertPushed(FetchUserSteamGameAchievements::class, fn (FetchUserSteamGameAchievements $job): bool => $job->userId === $user->id && $job->gameId === $anotherFocusedGame->id);
    Queue::assertPushed(FetchUserSteamGameAchievements::class, 2);
    Queue::assertPushed(FetchSteamGameLandscapeImage::class, fn (FetchSteamGameLandscapeImage $job): bool => $job->gameId === $focusedGame->id);
    Queue::assertPushed(FetchSteamGameLandscapeImage::class, fn (FetchSteamGameLandscapeImage $job): bool => $job->gameId === $anotherFocusedGame->id);
    Queue::assertPushed(FetchSteamGameLandscapeImage::class, 2);
});

it('does not queue focused game checks for games outside focus', function (): void {
    $user = User::factory()->create();
    Queue::fake([FetchUserSteamGameAchievements::class, FetchSteamGameLandscapeImage::class]);
    Steam::fake([new SteamGameDto(10, 'Unfocused game')]);

    (new FetchUserSteamGames($user))->handle();

    expect($user->steamGames()->count())->toBe(1);
    Queue::assertNotPushed(FetchUserSteamGameAchievements::class);
    Queue::assertNotPushed(FetchSteamGameLandscapeImage::class);
});

it('rolls back when an inserted game cannot be resolved', function (): void {
    $user = User::factory()->create();
    Steam::fake([new SteamGameDto(10, 'Game')]);
    $removeInsertedGame = true;
    DB::listen(function (QueryExecuted $query) use (&$removeInsertedGame): void {
        if ($removeInsertedGame && str_starts_with($query->sql, 'insert') && str_contains($query->sql, 'steam_games')) {
            $removeInsertedGame = false;
            DB::table('steam_games')->where('app_id', 10)->delete();
        }
    });

    try {
        expect(fn () => (new FetchUserSteamGames($user))->handle())
            ->toThrow(UnexpectedValueException::class, 'A Steam game could not be resolved.');
    } finally {
        $removeInsertedGame = false;
    }

    expect($user->fresh()->fetch_status)->toBe(UserFetchStatus::Pending);
    expect(SteamGame::query()->count())->toBe(0);
});

it('rejects a focused game ID returned as a string before dispatching an achievement check', function (): void {
    $user = User::factory()->create();
    $game = SteamGame::factory()->create(['app_id' => 10]);
    $user->steamGames()->attach($game, ['focused_at' => now()]);
    Queue::fake([FetchUserSteamGameAchievements::class, FetchSteamGameLandscapeImage::class]);
    Steam::fake([new SteamGameDto(10, 'Game')]);
    $pdo = DB::connection()->getPdo();
    $stringifyFetches = $pdo->getAttribute(PDO::ATTR_STRINGIFY_FETCHES);
    $enableStringifyFetches = true;
    DB::listen(function (QueryExecuted $query) use ($pdo, &$enableStringifyFetches): void {
        if ($enableStringifyFetches && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'steam_games')) {
            $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
            $enableStringifyFetches = false;
        }
    });

    try {
        expect(fn () => (new FetchUserSteamGames($user))->handle())
            ->toThrow(UnexpectedValueException::class, 'A Steam game ID could not be resolved.');
    } finally {
        $enableStringifyFetches = false;
        $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, $stringifyFetches);
    }

    expect($user->fresh()->fetch_status)->toBe(UserFetchStatus::Pending);
    Queue::assertNotPushed(FetchUserSteamGameAchievements::class);
    Queue::assertNotPushed(FetchSteamGameLandscapeImage::class);
});

it('returns a failed fetch to pending when another attempt remains', function (): void {
    $user = User::factory()->create();
    Steam::shouldReceive('getUserGames')->once()->andThrow(new RuntimeException('Steam unavailable'));

    expect(fn () => (new FetchUserSteamGames($user))->handle())
        ->toThrow(RuntimeException::class, 'Steam unavailable');
    expect($user->fresh()->fetch_status)->toBe(UserFetchStatus::Pending);
    expect(SteamGame::query()->count())->toBe(0);
});

it('marks the user failed when the final attempt throws', function (): void {
    $user = User::factory()->create();
    Steam::shouldReceive('getUserGames')->once()->andThrow(new RuntimeException('Steam unavailable'));
    $job = new FetchUserSteamGames($user);
    $queueJob = Mockery::mock(FakeJob::class);
    $queueJob->shouldReceive('attempts')->andReturn(3);
    $job->setJob($queueJob);

    expect(fn () => $job->handle())->toThrow(RuntimeException::class);
    expect($user->fresh()->fetch_status)->toBe(UserFetchStatus::Failed);
});

it('marks a timed out job failed through its failure callback', function (): void {
    $user = User::factory()->create(['fetch_status' => UserFetchStatus::Fetching]);

    (new FetchUserSteamGames($user))->failed(new RuntimeException('Timed out'));

    expect($user->fresh()->fetch_status)->toBe(UserFetchStatus::Failed);
});

it('tells the player when their import starts and finishes', function (): void {
    $user = User::factory()->create();
    Steam::fake([new SteamGameDto(10, 'Game')]);
    $announcedStatuses = [];
    Event::listen(function (UserLibraryStatusChanged $event) use ($user, &$announcedStatuses): void {
        expect($event->broadcastOn()->name)->toBe('private-App.Models.User.'.$user->id);
        $announcedStatuses[] = $user->fresh()->fetch_status;
    });

    (new FetchUserSteamGames($user))->handle();

    expect($announcedStatuses)->toBe([UserFetchStatus::Fetching, UserFetchStatus::Done]);
});

it('tells the player when their import fails', function (): void {
    $user = User::factory()->create(['fetch_status' => UserFetchStatus::Fetching]);
    Event::fake([UserLibraryStatusChanged::class]);

    (new FetchUserSteamGames($user))->failed();

    Event::assertDispatched(fn (UserLibraryStatusChanged $event): bool => $event->userId === $user->id);
});

it('does not announce an import that is already running', function (): void {
    $user = User::factory()->create(['fetch_status' => UserFetchStatus::Fetching]);
    Event::fake([UserLibraryStatusChanged::class]);
    Steam::fake();

    (new FetchUserSteamGames($user))->handle();

    Event::assertNotDispatched(UserLibraryStatusChanged::class);
});
