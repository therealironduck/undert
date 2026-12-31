<?php

use App\Jobs\FetchUserSteamGameAchievements;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    Queue::fake();
    $this->user = User::factory()->create();
    $this->focused = SteamGame::factory()->count(3)->sequence(['name' => 'First Focus'], ['name' => 'Second Focus'], ['name' => 'Third Focus'])->create();
    $this->waiting = SteamGame::factory()->create(['name' => 'Waiting Game']);
    $this->user->steamGames()->attach($this->focused, ['focused_at' => now()]);
    $this->user->steamGames()->attach($this->waiting);
});

test('unfocused games offer a swap only while all focus slots are filled', function (string $page): void {
    actingAs($this->user);
    $url = $page === 'library' ? route('library') : route('game.show', $this->waiting);

    get($url)->assertOk()
        ->assertSee('Swap into focus: Waiting Game')
        ->assertDontSee('Add to focus: Waiting Game');

    $this->user->unfocusGame($this->focused[0]->id);

    get($url)->assertOk()
        ->assertSee('Add to focus: Waiting Game')
        ->assertDontSee('Swap into focus: Waiting Game');
})->with(['library', 'game']);

test('the swap dialog lists only this players focused games', function (): void {
    $foreign = SteamGame::factory()->create(['name' => 'Foreign Focus']);
    User::factory()->create()->steamGames()->attach($foreign, ['focused_at' => now()]);
    $this->user->steamGames()->attach(SteamGame::factory()->create(['name' => 'Idle Game']));

    Livewire::actingAs($this->user)->test('focus-swap-dialog')
        ->assertDontSee('First Focus')
        ->call('open', $this->waiting->id)
        ->assertSeeInOrder(['Waiting Game', 'First Focus', 'Second Focus', 'Third Focus'])
        ->assertDontSee('Foreign Focus')
        ->assertDontSee('Idle Game');
});

test('swapping replaces the chosen game and queues the fetch of the new one', function (): void {
    Livewire::actingAs($this->user)->test('focus-swap-dialog')
        ->call('open', $this->waiting->id)
        ->call('swapWith', $this->focused[1]->id)
        ->assertHasNoErrors()
        ->assertDispatched('focus-swapped');

    expect($this->user->steamGames()->wherePivotNotNull('focused_at')->pluck('name')->all())
        ->toEqualCanonicalizing(['First Focus', 'Third Focus', 'Waiting Game']);
    Queue::assertPushed(FetchUserSteamGameAchievements::class, fn (FetchUserSteamGameAchievements $job): bool => $job->gameId === $this->waiting->id);
});

test('removing a game frees its slot without focusing the waiting game', function (): void {
    Livewire::actingAs($this->user)->test('focus-swap-dialog')
        ->call('open', $this->waiting->id)
        ->assertSee('Remove from focus: Second Focus')
        ->call('removeFromFocus', $this->focused[1]->id)
        ->assertHasNoErrors()
        ->assertDispatched('focus-swapped');

    expect($this->user->steamGames()->wherePivotNotNull('focused_at')->pluck('name')->all())
        ->toEqualCanonicalizing(['First Focus', 'Third Focus']);
    Queue::assertNothingPushed();
});

test('a swap with a game that already left focus never exceeds the limit', function (): void {
    $dialog = Livewire::actingAs($this->user)->test('focus-swap-dialog')->call('open', $this->waiting->id);
    $replacement = SteamGame::factory()->create(['name' => 'Replacement']);
    $this->user->steamGames()->attach($replacement);
    $this->user->focusGame($replacement->id, $this->focused[0]->id);

    $dialog->call('swapWith', $this->focused[0]->id)
        ->assertHasErrors('focus')
        ->assertNotDispatched('focus-swapped')
        ->assertSee('Replacement')
        ->assertDontSee('First Focus');

    expect($this->user->steamGames()->findOrFail($this->waiting->id)->pivot->focused_at)->toBeNull();
});

test('a game the player does not own cannot be swapped into focus', function (): void {
    Livewire::actingAs($this->user)->test('focus-swap-dialog')
        ->call('open', SteamGame::factory()->create()->id)
        ->assertNotFound();
});

test('nothing is swapped before a game was chosen', function (): void {
    Livewire::actingAs($this->user)->test('focus-swap-dialog')
        ->call('swapWith', $this->focused[0]->id)
        ->assertNotFound();

    expect($this->user->steamGames()->findOrFail($this->focused[0]->id)->pivot->focused_at)->not->toBeNull();
});
