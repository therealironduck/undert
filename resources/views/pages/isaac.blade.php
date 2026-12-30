<?php

use App\Enums\AchievementProgressStatus;
use App\Enums\AchievementType;
use App\Enums\DedicatedGame;
use App\Jobs\FetchSteamGameLandscapeImage;
use App\Jobs\FetchUserSteamGameAchievements;
use App\Models\SteamGame;
use App\Models\User;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('components.signed-in-layout', ['title' => 'Isaac'])] class extends Component
{
    /** @return array<string, string> */
    protected function getListeners(): array
    {
        $channel = 'echo-private:App.Models.User.'.auth()->id();

        return [
            $channel.',UserAchievementsFetched' => '$refresh',
            $channel.',GameLandscapeImageFetched' => '$refresh',
        ];
    }

    /** Nothing else keeps the progress up to date while the game is not in focus. An outdated one stays on screen until Steam has answered. */
    public function mount(): void
    {
        $fetchedAt = $this->game->pivot->achievements_fetched_at;

        if ($fetchedAt === null || $fetchedAt < now()->subDay()->toDateTimeString()) {
            FetchUserSteamGameAchievements::dispatch(auth()->id(), $this->game->id);
            FetchSteamGameLandscapeImage::dispatch($this->game->id);
            unset($this->game);
        }
    }

    #[Computed]
    public function game(): SteamGame
    {
        return auth()->user()->dedicatedSteamGame(DedicatedGame::Isaac);
    }

    #[Computed]
    public function status(): AchievementProgressStatus
    {
        return $this->game->achievementProgressStatus();
    }

    /** @return array<int, array<string, mixed>> */
    #[Computed]
    public function goals(): array
    {
        return auth()->user()->goalsIn(DedicatedGame::Isaac);
    }

    /** @return list<int> */
    #[Computed]
    public function rollableSlots(): array
    {
        return auth()->user()->rollableGoalSlots(DedicatedGame::Isaac);
    }

    /** Stays true during a refresh, so the page does not fall back to the goals until Steam has answered. */
    #[Computed]
    public function isCompleted(): bool
    {
        return $this->game->player_achievements_count > 0
            && $this->game->unlocked_achievements_count === $this->game->player_achievements_count;
    }

    /** Fills every empty slot, or only the given one. */
    public function roll(?int $slot = null): void
    {
        auth()->user()->rollMissingGoals(DedicatedGame::Isaac, $slot);
        $this->forgetProgress();
    }

    public function reroll(int $slot, int $seenAchievementId): void
    {
        auth()->user()->rerollGoal(DedicatedGame::Isaac, $slot, $seenAchievementId);
        $this->forgetProgress();
    }

    public function refreshAchievements(): void
    {
        auth()->user()->refetchAchievements($this->game->id);
        $this->forgetProgress();
    }

    private function forgetProgress(): void
    {
        unset($this->game, $this->status, $this->goals, $this->rollableSlots, $this->isCompleted);
    }
};
?>

@php
    $total = $this->game->player_achievements_count;
    $unlocked = $this->game->unlocked_achievements_count;
    $isPending = $this->status === AchievementProgressStatus::Pending;
@endphp

<div class="flex flex-col gap-8">
    <x-live-refresh :waiting="$isPending" />

    <section class="relative isolate flex flex-col overflow-hidden rounded-card bg-paper-2 lg:min-h-72">
        <x-fallback-image :cover="[$this->game->landscapeUrl(), $this->game->coverUrl()]" :contain="[$this->game->iconUrl(), asset('images/game-placeholder.svg')]" class="game-art art-fade aspect-video w-full object-[50%_20%] lg:absolute lg:inset-y-0 lg:right-0 lg:-z-10 lg:aspect-auto lg:h-full lg:w-[54%]" />

        <div class="flex flex-1 flex-col justify-between gap-8 p-5 lg:w-1/2 lg:p-10">
            <h1 class="text-3xl text-balance lg:text-display">{{ $this->game->name }}</h1>

            <div class="flex flex-col items-start gap-5">
                <x-unlock-progress label="Total unlock progress" :description="$this->game->name.' achievement progress'" :status="$this->status" :$unlocked :$total :percentage="$total > 0 ? (int) round($unlocked / $total * 100) : 0" :is-completed="$this->isCompleted" class="w-full sm:max-w-80" />
                <button type="button" wire:click="refreshAchievements" wire:loading.attr="disabled" wire:target="refreshAchievements" @disabled($isPending) class="btn">{{ $isPending ? 'Refreshing achievements…' : 'Refresh achievements' }}</button>
                @if (! $isPending && $this->game->pivot->achievements_fetch_failed)
                    <p role="status" class="text-sm text-error">Steam could not be reached.{{ $total > 0 ? ' Your last known progress is shown.' : '' }}</p>
                @endif
            </div>
        </div>
    </section>

    <section class="flex flex-col gap-4" aria-labelledby="goals-title">
        @if ($this->isCompleted)
            <div wire:key="completed" class="flex flex-col items-center gap-5 rounded-card bg-paper-2 px-5 py-12 text-center lg:py-20">
                <x-trophy class="size-16 text-success lg:size-20" />
                <div class="flex flex-col gap-2">
                    <h2 id="goals-title" class="text-3xl text-balance">All achievements unlocked</h2>
                    <p class="max-w-prose text-ink-2">You have unlocked all {{ $total }} achievements. There is nothing left to roll.</p>
                </div>
            </div>
        @else
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                <h2 id="goals-title" class="text-2xl">Achievements to work on</h2>
                @if (array_diff($this->rollableSlots, array_column($this->goals, 'slot')) !== [])
                    <button type="button" wire:click="roll" wire:loading.attr="disabled" wire:target="roll" class="btn btn-primary">Roll achievements</button>
                @endif
            </div>
            <div class="flex max-w-prose flex-col gap-2 text-ink-2">
                <p>The middle slot is active: go for this achievement in your next runs. The other two are passive: they come along while you play.</p>
                <p><strong class="font-semibold text-ink">You need every DLC:</strong> Afterbirth, Afterbirth+, Repentance and Repentance+. Steam does not tell us which ones you own, so you may roll achievements you cannot unlock without them.</p>
            </div>

            @if ($this->goals !== [] || $this->rollableSlots !== [])
                @php($goalsBySlot = collect($this->goals)->keyBy('slot'))
                <ul class="grid gap-4 lg:grid-cols-3">
                    @for ($slot = 1; $slot <= User::MAX_ACHIEVEMENT_GOALS; $slot++)
                        @php($goal = $goalsBySlot->get($slot))
                        @php($type = AchievementType::forSlot($slot))
                        @php($canRollSlot = in_array($slot, $this->rollableSlots, true))
                        @if ($goal === null)
                            <li wire:key="slot-{{ $slot }}-empty" class="flex min-h-40 flex-col items-start justify-between gap-6 rounded-card border border-rule p-5 lg:min-h-64 lg:p-6">
                                <div class="flex flex-col gap-1.5">
                                    <p class="text-sm font-semibold text-ink-2">{{ $type->label() }}</p>
                                    <p class="text-lg text-muted">{{ $canRollSlot || $isPending ? 'No achievement yet' : 'Nothing to roll here right now' }}</p>
                                </div>
                                @if ($canRollSlot)
                                    <button type="button" wire:click="roll({{ $slot }})" wire:loading.attr="disabled" wire:target="roll" aria-label="Roll achievement for slot {{ $slot }}" class="btn">Roll</button>
                                @endif
                            </li>
                        @else
                            <li wire:key="slot-{{ $slot }}" class="flex min-w-0 flex-col items-start justify-between gap-6 rounded-card bg-paper-2 p-5 lg:min-h-64 lg:p-6">
                                <div class="flex w-full min-w-0 items-start gap-4 lg:flex-col">
                                    <x-fallback-image :cover="[$goal['achievement']->iconUrl(true), asset('images/achievement-placeholder.svg')]" class="size-16 shrink-0 rounded-image bg-paper-3 lg:size-18" />
                                    <div class="flex w-full min-w-0 flex-col gap-1.5">
                                        <p class="text-sm font-semibold text-ink-2">{{ $type->label() }}</p>
                                        <h3 class="text-2xl leading-tight text-balance break-words">{{ $goal['achievement']->display_name }}</h3>
                                        @if ($goal['achievement']->description)
                                            <p class="break-words text-ink-2">{{ $goal['achievement']->description }}</p>
                                        @endif
                                        @if ($goal['hint'])
                                            <p class="break-words whitespace-pre-line">{{ $goal['hint'] }}</p>
                                        @endif
                                        @if ($goal['isUnlocked'])
                                            <p class="flex items-center gap-2 font-semibold text-success"><x-trophy class="size-6" />Achievement unlocked</p>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                                    @if ($canRollSlot)
                                        <button type="button" wire:click="reroll({{ $slot }}, {{ $goal['achievement']->id }})" wire:loading.attr="disabled" wire:target="reroll({{ $slot }}, {{ $goal['achievement']->id }})" aria-label="{{ $goal['isUnlocked'] ? 'Roll next achievement after' : 'Reroll' }} {{ $goal['achievement']->display_name }}" @class(['btn', 'btn-primary' => $goal['isUnlocked']])>{{ $goal['isUnlocked'] ? 'Roll next' : 'Reroll' }}</button>
                                    @endif
                                    @if ($goal['wikiUrl'])
                                        <a href="{{ $goal['wikiUrl'] }}" target="_blank" rel="noopener noreferrer" aria-label="Read about {{ $goal['achievement']->display_name }} on the wiki" class="flex min-h-10 items-center text-sm font-semibold underline hover:text-ink-2 active:text-muted pointer-coarse:min-h-11">Read on the wiki</a>
                                    @endif
                                </div>
                            </li>
                        @endif
                    @endfor
                </ul>
            @endif
        @endif

        @if ($isPending)
            <div role="status" class="flex items-center gap-3 text-ink-2">
                <x-spinner class="size-5" />
                <span>Loading achievements from Steam…</span>
            </div>
        @elseif ($this->status === AchievementProgressStatus::Unavailable)
            <div class="flex flex-col gap-1">
                <p class="max-w-prose text-ink-2">Steam did not share your progress. Check that your game details are public, then refresh your achievements.</p>
                <x-steam-privacy-link />
            </div>
        @elseif ($this->status === AchievementProgressStatus::Empty)
            <p class="text-ink-2">No achievements available yet.</p>
        @elseif ($this->rollableSlots === [] && ! $this->isCompleted)
            <p class="max-w-prose text-ink-2">{{ $this->goals === [] ? 'There is nothing to roll right now.' : 'There is nothing else to roll right now.' }} Unlock more achievements in the game, then refresh.</p>
        @elseif ($this->goals === [] && ! $this->isCompleted)
            <p class="max-w-prose text-ink-2">Roll up to {{ User::MAX_ACHIEVEMENT_GOALS }} achievements that you can unlock right now.</p>
        @endif
    </section>
</div>
