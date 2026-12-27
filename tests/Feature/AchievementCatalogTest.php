<?php

declare(strict_types=1);

use App\Enums\AchievementType;
use App\Enums\DedicatedGame;
use App\Games\AchievementCatalog;
use App\Games\CuratedAchievement;
use Illuminate\Support\Facades\Storage;

it('offers only reviewed achievements whose dependencies are all unlocked', function (array $unlocked, array $expected): void {
    fakeIsaacCatalog(
        new CuratedAchievement('1', 'Free', weight: 1, type: AchievementType::Passive),
        new CuratedAchievement('2', 'Needs one', weight: 5, type: AchievementType::Passive, requires: ['1']),
        new CuratedAchievement('3', 'Needs two', weight: 5, type: AchievementType::Passive, requires: ['1', '2']),
        new CuratedAchievement('4', 'Not reviewed'),
        new CuratedAchievement('6', 'No type', weight: 5),
        new CuratedAchievement('5', 'Skipped', weight: 5, type: AchievementType::Passive, skipped: true),
    );

    $available = AchievementCatalog::load(DedicatedGame::Isaac)->available($unlocked);

    expect(array_column($available, 'name'))->toBe($expected);
})->with([
    'nothing unlocked'          => [[], ['1']],
    'one of two dependencies'   => [['1'], ['2']],
    'every dependency unlocked' => [['1', '2'], ['3']],
    'the other of two'          => [['2'], ['1']],
]);

it('refuses a dependency that is circular or unknown', function (string $name, array $requires, ?string $problem): void {
    fakeIsaacCatalog(
        new CuratedAchievement('1', 'First'),
        new CuratedAchievement('2', 'Second', requires: ['1']),
        new CuratedAchievement('3', 'Third', requires: ['1', '2']),
    );

    expect(AchievementCatalog::load(DedicatedGame::Isaac)->dependencyProblem($name, $requires))->toBe($problem);
})->with([
    'itself'             => ['1', ['1'], 'An achievement cannot depend on itself, not even through others.'],
    'through others'     => ['1', ['3'], 'An achievement cannot depend on itself, not even through others.'],
    'unknown'            => ['1', ['9'], 'The required achievement "9" does not exist.'],
    'shared requirement' => ['3', ['2', '1'], null],
]);

it('keeps the names as strings when it is saved and loaded again', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First'), new CuratedAchievement('2', 'Zweite Ä/Ö'));
    $catalog = AchievementCatalog::load(DedicatedGame::Isaac);
    $changed = new CuratedAchievement('2', 'Zweite Ä/Ö', 'Text', true, 4, ['1'], 'A hint', 'https://example.test/two', type: AchievementType::Active);

    $catalog->replace($changed);
    $catalog->save();

    expect(AchievementCatalog::load(DedicatedGame::Isaac)->all())->toEqual([new CuratedAchievement('1', 'First'), $changed]);
    expect(Storage::disk('games')->allFiles())->toBe(['isaac.json']);
    expect(Storage::disk('games')->get('isaac.json'))->toContain('Zweite Ä/Ö')->toContain('"1"');
});

it('loads entries that were saved before achievements could be skipped or had a type', function (): void {
    fakeIsaacCatalog();
    Storage::disk('games')->put('isaac.json', '[{"name":"1","display_name":"First","description":null,"hidden":false,"weight":2,"requires":[],"hint":null,"wiki_url":null}]');

    expect(AchievementCatalog::load(DedicatedGame::Isaac)->all())->toEqual([new CuratedAchievement('1', 'First', weight: 2)]);
});

it('ships a valid achievement file for every dedicated game', function (DedicatedGame $game): void {
    $catalog = AchievementCatalog::load($game);
    $achievements = collect($catalog->all());

    $catalog->validate();

    expect($achievements)->not->toBeEmpty();
    expect($achievements->pluck('name')->duplicatesStrict())->toBeEmpty();
    expect($achievements->whereNotNull('weight')->whereNull('type'))->toBeEmpty();
    expect($achievements->pluck('weight')->filter(fn (?int $weight): bool => $weight !== null && ! isset(CuratedAchievement::WEIGHTS[$weight])))->toBeEmpty();
})->with(DedicatedGame::cases());
