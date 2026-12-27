<?php

use App\Events\GameLandscapeImageFetched;
use App\Jobs\FetchSteamGameLandscapeImage;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\Steam;
use Illuminate\Support\Facades\Event;

it('stores the landscape image returned by Steam', function (): void {
    $game = SteamGame::factory()->create(['app_id' => 10]);
    $steam = Steam::fake();
    $steam->landscapeImages[10] = 'https://shared.fastly.steamstatic.com/store_item_assets/steam/apps/10/capsule_616x353.jpg';

    (new FetchSteamGameLandscapeImage($game->id))->handle();

    expect($game->fresh()->landscape_image)->toBe('https://shared.fastly.steamstatic.com/store_item_assets/steam/apps/10/capsule_616x353.jpg');
    expect($game->fresh()->landscape_image_checked_at)->not->toBeNull();
    expect($steam->requestedLandscapeGames)->toHaveCount(1);
});

it('keeps the existing image without requesting Steam again', function (): void {
    $game = SteamGame::factory()->create(['landscape_image' => 'https://example.test/landscape.jpg']);
    $steam = Steam::fake();

    (new FetchSteamGameLandscapeImage($game->id))->handle();

    expect($game->fresh()->landscape_image)->toBe('https://example.test/landscape.jpg');
    expect($steam->requestedLandscapeGames)->toBeEmpty();
});

it('waits a day before retrying a game without landscape art', function (): void {
    $game = SteamGame::factory()->create();
    $steam = Steam::fake();
    $job = new FetchSteamGameLandscapeImage($game->id);

    $job->handle();
    $job->handle();

    expect($game->fresh()->landscape_image)->toBeNull();
    expect($game->fresh()->landscape_image_checked_at)->not->toBeNull();
    expect($steam->requestedLandscapeGames)->toHaveCount(1);

    $this->travelTo(now()->addDay()->addSecond());
    $job->handle();

    expect($steam->requestedLandscapeGames)->toHaveCount(2);
});

it('records a terminal fetch failure so it is not requested again right away', function (): void {
    $game = SteamGame::factory()->create();

    (new FetchSteamGameLandscapeImage($game->id))->failed(new RuntimeException('Steam unavailable'));

    expect($game->fresh()->landscape_image_checked_at)->not->toBeNull();
});

it('tells only the players focusing the game about its new image', function (): void {
    [$game, $otherGame] = SteamGame::factory()->count(2)->create();
    [$focusing, $owning, $focusingOther] = User::factory()->count(3)->create();
    $focusing->steamGames()->attach($game, ['focused_at' => now()]);
    $owning->steamGames()->attach($game);
    $focusingOther->steamGames()->attach($game);
    $focusingOther->steamGames()->attach($otherGame, ['focused_at' => now()]);
    Event::fake([GameLandscapeImageFetched::class]);
    Steam::fake()->landscapeImages[$game->app_id] = 'https://example.test/landscape.jpg';

    (new FetchSteamGameLandscapeImage($game->id))->handle();

    Event::assertDispatched(fn (GameLandscapeImageFetched $event): bool => array_column($event->broadcastOn(), 'name') === ['private-App.Models.User.'.$focusing->id]);
});

it('tells every owner about the new image of a game with its own page', function (): void {
    $user = User::factory()->create();
    $game = ownIsaac($user);
    User::factory()->create();

    expect(array_column(new GameLandscapeImageFetched($game->id)->broadcastOn(), 'name'))->toBe(['private-App.Models.User.'.$user->id]);
});

it('does not announce a game without landscape art', function (): void {
    $game = SteamGame::factory()->create();
    Event::fake([GameLandscapeImageFetched::class]);
    Steam::fake();

    (new FetchSteamGameLandscapeImage($game->id))->handle();

    Event::assertNotDispatched(GameLandscapeImageFetched::class);
});
