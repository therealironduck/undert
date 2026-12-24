<?php

use App\Jobs\FetchSteamGameLandscapeImage;
use App\Models\SteamGame;
use App\Steam\Steam;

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

it('records a terminal fetch failure so the dashboard can stop polling', function (): void {
    $game = SteamGame::factory()->create();

    (new FetchSteamGameLandscapeImage($game->id))->failed(new RuntimeException('Steam unavailable'));

    expect($game->fresh()->landscape_image_checked_at)->not->toBeNull();
});
