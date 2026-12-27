<?php

use App\Enums\AchievementType;
use App\Enums\DedicatedGame;
use App\Games\AchievementCatalog;
use App\Games\CuratedAchievement;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

function curationTool(array $query = []): Testable
{
    app()->instance('env', 'local');

    return Livewire::withQueryParams($query)
        ->actingAs(User::factory()->create())
        ->test('pages::curate-achievements', ['game' => DedicatedGame::Isaac]);
}

test('the tool returns a 404 outside the local environment', function (): void {
    actingAs(User::factory()->create());

    get(route('local.achievements', 'isaac'))->assertNotFound();
});

test('an open tool cannot save outside the local environment', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First'));
    $before = Storage::disk('games')->get('isaac.json');
    $tool = curationTool()->set('weight', 3);
    app()->instance('env', 'production');

    $tool->call('save')->assertNotFound();

    expect(Storage::disk('games')->get('isaac.json'))->toBe($before);
});

test('the tool opens for a signed in player and rejects unknown games', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First'));
    app()->instance('env', 'local');
    actingAs(User::factory()->create());

    get(route('local.achievements', 'isaac'))->assertOk()->assertSee('0 of 1 reviewed');
    get(route('local.achievements', 'portal'))->assertNotFound();
});

test('it asks for an import while there are no achievements', function (): void {
    Storage::fake('games');

    curationTool()->assertSee('app:games:import-achievements isaac');
});

test('saving stores every field and opens the next achievement without a weight', function (): void {
    fakeIsaacCatalog(
        new CuratedAchievement('1', 'First'),
        new CuratedAchievement('2', 'Second', weight: 2, type: AchievementType::Passive),
        new CuratedAchievement('3', 'Third'),
    );

    curationTool()
        ->assertSet('name', '1')
        ->assertSeeInOrder(['None', 'Quality 0', 'Quality 4', 'Rigging'])
        ->set('weight', 6)
        ->set('type', 'active')
        ->set('dependencySearch', 'sec')
        ->assertSee('Second')
        ->call('addDependency', '2')
        ->set('hint', '  Defeat Mom  ')
        ->set('wikiUrl', 'https://example.test/first')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Saved First.')
        ->assertSee('2 of 3 reviewed')
        ->assertSet('name', '3')
        ->assertSet('weight', null)
        ->assertSet('type', null)
        ->assertSet('requires', [])
        ->assertSet('hint', '');

    expect(AchievementCatalog::load(DedicatedGame::Isaac)->find('1'))
        ->toEqual(new CuratedAchievement('1', 'First', weight: 6, requires: ['2'], hint: 'Defeat Mom', wikiUrl: 'https://example.test/first', type: AchievementType::Active));
});

test('a saved achievement can be opened again and cleared', function (): void {
    fakeIsaacCatalog(
        new CuratedAchievement('1', 'First'),
        new CuratedAchievement('2', 'Second', null, false, 4, ['1'], 'A hint', 'https://example.test/two'),
    );

    curationTool(['achievement' => '2'])
        ->assertSet('weight', 4)
        ->assertSet('hint', 'A hint')
        ->set('weight', null)
        ->call('removeDependency', '1')
        ->set('hint', '')
        ->set('wikiUrl', '')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Saved Second without a weight, so it is never rolled.');

    expect(AchievementCatalog::load(DedicatedGame::Isaac)->find('2'))->toEqual(new CuratedAchievement('2', 'Second'));
});

test('invalid values are not saved', function (string $field, mixed $value): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First'));
    $before = Storage::disk('games')->get('isaac.json');

    curationTool()->set($field, $value)->call('save')->assertHasErrors($field);

    expect(Storage::disk('games')->get('isaac.json'))->toBe($before);
})->with([
    'weight too low'   => ['weight', 0],
    'weight too high'  => ['weight', 7],
    'script as a link' => ['wikiUrl', 'javascript:alert(1)'],
    'unencrypted link' => ['wikiUrl', 'http://example.test'],
]);

test('a weight needs a type', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First', weight: 1));

    curationTool()
        ->assertSee('0 of 1 reviewed')
        ->assertSet('name', '1')
        ->call('save')
        ->assertHasErrors('type')
        ->assertSee('Choose whether it is active or passive.');
});

test('a circular dependency is refused, also when another tab created it', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First', requires: ['2']), new CuratedAchievement('2', 'Second'), new CuratedAchievement('3', 'Third'));

    $tool = curationTool(['achievement' => '2'])
        ->call('addDependency', '1')
        ->assertHasErrors('requires')
        ->assertSet('requires', [])
        ->call('addDependency', '3')
        ->assertHasNoErrors();

    fakeIsaacCatalog(new CuratedAchievement('1', 'First'), new CuratedAchievement('2', 'Second'), new CuratedAchievement('3', 'Third', requires: ['2']));

    $tool->call('save')->assertHasErrors('requires');
    expect(AchievementCatalog::load(DedicatedGame::Isaac)->find('2')->requires)->toBe([]);
});

test('next goes through the queue and starts over, and previous goes back by one', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First'), new CuratedAchievement('2', 'Second', weight: 1, type: AchievementType::Passive), new CuratedAchievement('3', 'Third'));

    curationTool()
        ->call('next')->assertSet('name', '3')
        ->call('previous')->assertSet('name', '2')
        ->call('next')->assertSet('name', '3')
        ->call('next')->assertSet('name', '1')
        ->set('filter', 'all')
        ->call('next')->assertSet('name', '2');
});

test('an achievement is found by its name or number', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First'), new CuratedAchievement('12', 'Second'));

    curationTool()
        ->set('jumpSearch', '#12')->assertSee('Second')
        ->call('open', '12')->assertSet('name', '12')->assertSet('jumpSearch', '')
        ->call('open', '99')->assertNotFound();
});

test('a skipped achievement stays out of the queue after a reload', function (): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First', hint: 'A hint'), new CuratedAchievement('2', 'Second'), new CuratedAchievement('3', 'Third'));

    curationTool()
        ->call('skip')
        ->assertSee('Skipped First.')
        ->assertSet('name', '2');

    curationTool()->assertSet('name', '2')
        ->call('next')->assertSet('name', '3')
        ->call('next')->assertSet('name', '2');
    expect(AchievementCatalog::load(DedicatedGame::Isaac)->find('1'))->toEqual(new CuratedAchievement('1', 'First', hint: 'A hint', skipped: true));
});

test('the skipped filter lists skipped achievements, which can be brought back', function (): void {
    fakeIsaacCatalog(
        new CuratedAchievement('1', 'First'),
        new CuratedAchievement('2', 'Second', skipped: true),
        new CuratedAchievement('3', 'Third', skipped: true),
    );

    curationTool()
        ->assertSee('Skipped (2)')
        ->set('filter', 'skipped')
        ->assertSet('name', '2')
        ->assertSeeInOrder(['Skipped achievements', 'Second', 'Third'])
        ->call('skip', false)
        ->assertSet('name', '2')
        ->assertSee('Second is no longer skipped.')
        ->assertSee('Skipped (1)');

    expect(AchievementCatalog::load(DedicatedGame::Isaac)->find('2')->skipped)->toBeFalse();
});

test('a skipped achievement is reviewed once it gets a weight', function (?int $weight, bool $isSkipped): void {
    fakeIsaacCatalog(new CuratedAchievement('1', 'First', skipped: true));

    curationTool(['achievement' => '1'])->set('weight', $weight)->set('type', 'passive')->set('hint', 'A hint')->call('save')->assertHasNoErrors();

    expect(AchievementCatalog::load(DedicatedGame::Isaac)->find('1'))
        ->toEqual(new CuratedAchievement('1', 'First', weight: $weight, hint: 'A hint', skipped: $isSkipped, type: AchievementType::Passive));
})->with([
    'with a weight'    => [3, false],
    'without a weight' => [null, true],
]);
