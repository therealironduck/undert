<?php

use App\Games\CuratedAchievement;
use App\Models\Achievement;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Replaces the curated achievements of Isaac, so no test depends on the file that is edited by hand. */
function fakeIsaacCatalog(CuratedAchievement ...$achievements): void
{
    Storage::fake('games')->put('isaac.json', json_encode(
        array_map(fn (CuratedAchievement $achievement): array => $achievement->toArray(), $achievements),
        JSON_THROW_ON_ERROR,
    ));
}

/**
 * Gives a player Isaac with one achievement per entry.
 *
 * @param  array<int|string, bool>  $achievements  Whether the player has unlocked it, by API name.
 * @param  array<string, mixed>|null  $pivot  Without one, the achievements have just been fetched.
 */
function ownIsaac(User $user, array $achievements = [], ?array $pivot = null): SteamGame
{
    $game = SteamGame::factory()->create(['app_id' => 250900, 'name' => 'The Binding of Isaac: Rebirth']);
    $user->steamGames()->attach($game, $pivot ?? ['achievements_fetched_at' => now()]);

    foreach ($achievements as $name => $isUnlocked) {
        $achievement = Achievement::factory()->for($game)->create(['name' => (string) $name, 'display_name' => 'Goal '.$name]);
        $user->achievements()->attach($achievement, ['achieved' => $isUnlocked]);
    }

    return $game;
}
