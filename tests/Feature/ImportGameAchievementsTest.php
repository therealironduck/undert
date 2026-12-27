<?php

declare(strict_types=1);

use App\Enums\AchievementType;
use App\Enums\DedicatedGame;
use App\Games\AchievementCatalog;
use App\Games\CuratedAchievement;
use App\Models\SteamGame;
use App\Steam\Steam;
use App\Steam\SteamAchievementDto;
use Illuminate\Support\Facades\Storage;

it('writes the achievements of a game that has no file yet', function (): void {
    Storage::fake('games');
    Steam::shouldReceive('getGameAchievements')
        ->once()
        ->withArgs(fn (SteamGame $game): bool => $game->app_id === 250900)
        ->andReturn([new SteamAchievementDto('1', 'Magdalene', false, 'Unlocked a new character.', 'icon', 'gray')]);

    $this->artisan('app:games:import-achievements isaac')
        ->expectsPromptsOutro('1 achievements saved.')
        ->assertSuccessful();

    expect(AchievementCatalog::load(DedicatedGame::Isaac)->all())
        ->toEqual([new CuratedAchievement('1', 'Magdalene', 'Unlocked a new character.')]);
});

it('takes over new texts and keeps everything that was set by hand', function (): void {
    fakeIsaacCatalog(
        new CuratedAchievement('1', 'First'),
        new CuratedAchievement('2', 'Old name', null, true, 4, ['1'], 'A hint', 'https://example.test/two', true, AchievementType::Active),
        new CuratedAchievement('3', 'Removed by Steam'),
    );
    Steam::shouldReceive('getGameAchievements')->once()->andReturn([
        new SteamAchievementDto('1', 'First', false, null, 'icon', 'gray'),
        new SteamAchievementDto('2', 'New name', false, 'New text', 'icon', 'gray'),
        new SteamAchievementDto('4', 'Added', true, null, 'icon', 'gray'),
    ]);

    $this->artisan('app:games:import-achievements isaac')->assertSuccessful();

    expect(AchievementCatalog::load(DedicatedGame::Isaac)->all())->toEqual([
        new CuratedAchievement('1', 'First'),
        new CuratedAchievement('2', 'New name', 'New text', false, 4, ['1'], 'A hint', 'https://example.test/two', true, AchievementType::Active),
        new CuratedAchievement('4', 'Added', null, true),
    ]);
});

it('leaves the file alone when Steam returns nothing or drops a required achievement', function (?array $steamAchievements, string $message): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First'), new CuratedAchievement('2', 'Second', requires: ['1']));
    $before = Storage::disk('games')->get('isaac.json');
    Steam::shouldReceive('getGameAchievements')->once()->andReturn($steamAchievements);

    $this->artisan('app:games:import-achievements isaac')
        ->expectsPromptsError($message)
        ->assertFailed();

    expect(Storage::disk('games')->get('isaac.json'))->toBe($before);
})->with([
    'no answer'           => [null, 'Steam did not return any achievements.'],
    'empty list'          => [[], 'Steam did not return any achievements.'],
    'missing requirement' => [
        fn (): array => [new SteamAchievementDto('2', 'Second', false, null, 'icon', 'gray')],
        'Second (2): The required achievement "1" does not exist.',
    ],
]);

it('rejects a game without its own page', function (): void {
    Steam::shouldReceive('getGameAchievements')->never();

    $this->artisan('app:games:import-achievements portal')
        ->expectsPromptsError('Unknown game. Choose one of: isaac')
        ->assertFailed();
});
