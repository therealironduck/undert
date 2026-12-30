@props(['focus', 'showLatestUnlocks' => false])

@php
    use App\Enums\AchievementProgressStatus;
@endphp

@if (! $focus['isCompleted'] && ($focus['target'] === null || $focus['isWaitingForPartner'] || $focus['status'] !== AchievementProgressStatus::Available))
    <h3 class="sr-only">Achievement to reach</h3>
@endif
@if ($focus['isWaitingForPartner'])
    <p class="flex min-h-18 max-w-prose items-center text-ink-2">Waiting for {{ $focus['partner']->name }} to put this game in focus. Then you can roll an achievement together.</p>
@elseif ($focus['status'] === AchievementProgressStatus::Pending)
    <div role="status" class="flex min-h-18 items-center gap-3 text-ink-2">
        <x-spinner class="size-5" />
        <span>Loading achievements from Steam…</span>
    </div>
@elseif ($focus['isCompleted'])
    <div class="flex flex-col gap-4">
        <div class="flex flex-col gap-1.5">
            <h3 class="flex items-center gap-3 text-2xl leading-tight xl:text-3xl">
                <x-trophy class="-ml-1 size-8 text-success" />
                All achievements unlocked
            </h3>
            @if ($focus['partner'] !== null)
                <p class="max-w-prose text-ink-2">You and <span class="font-semibold text-ink">{{ $focus['partner']->name }}</span> finished this game together</p>
            @elseif ($focus['finalUnlock'] !== null)
                <p class="max-w-prose text-ink-2">Finished with <span class="font-semibold text-ink">{{ $focus['finalUnlock']->display_name }}</span>{{ $focus['finishedOn'] ? ' on '.$focus['finishedOn'] : '' }}</p>
            @endif
        </div>
        @if ($showLatestUnlocks)
            {{-- One row of whole icons: those that do not fit wrap out of sight. --}}
            <div class="flex h-10 flex-wrap gap-2 overflow-hidden" aria-hidden="true">
                @foreach ($focus['latestUnlocks'] as $achievement)
                    <div wire:key="unlock-{{ $achievement->id }}" title="{{ $achievement->display_name }}" class="size-10 shrink-0">
                        <x-fallback-image :cover="[$achievement->iconUrl(true), asset('images/achievement-placeholder.svg')]" class="size-full rounded-image bg-paper-3" />
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@elseif ($focus['partner'] !== null && $focus['status'] === AchievementProgressStatus::Unavailable)
    <div class="flex min-h-18 flex-col justify-center gap-1">
        @if ($focus['progress']['status'] === AchievementProgressStatus::Unavailable)
            <p class="max-w-prose text-ink-2">Steam did not share your progress, so you cannot roll together. Check that your game details are public, then refetch your achievements on the dashboard.</p>
            <x-steam-privacy-link />
        @else
            <p class="max-w-prose text-ink-2">Steam did not share the progress of {{ $focus['partner']->name }}, so you cannot roll together. Their game details have to be public.</p>
        @endif
    </div>
@elseif ($focus['target'] !== null)
    <div class="flex items-start gap-4 lg:gap-5">
        <x-fallback-image :cover="[$focus['target']->iconUrl($focus['isTargetAchieved']), asset('images/achievement-placeholder.svg')]" class="size-16 shrink-0 rounded-image bg-paper-3 lg:size-18" />
        <div class="flex min-w-0 flex-col gap-1.5">
            @if ($focus['isTargetAchieved'])
                <h3 class="order-last flex items-center gap-2 font-body text-md font-semibold tracking-normal text-success">
                    <x-trophy class="size-6" />
                    Achievement unlocked
                </h3>
            @elseif ($focus['stillNeededBy'] !== null)
                <h3 class="order-last flex items-center gap-2 font-body text-sm tracking-normal text-muted">
                    <x-players class="size-5" />
                    {{ $focus['stillNeededBy'] }}
                </h3>
            @else
                <h3 class="order-last font-body text-sm tracking-normal text-muted">Achievement to reach</h3>
            @endif
            <p class="font-display text-2xl leading-tight tracking-display text-balance break-words lg:text-3xl">{{ $focus['target']->display_name }}</p>
            @if ($focus['target']->description)
                <p class="max-w-prose text-ink-2">{{ $focus['target']->description }}</p>
            @endif
        </div>
    </div>
@elseif ($focus['status'] === AchievementProgressStatus::Available)
    <div class="flex min-h-18 items-center">
        <button type="button" wire:click="rollAchievement({{ $focus['game']->id }}, {{ $focus['target']?->id ?? 'null' }})" wire:loading.attr="disabled" wire:target="rollAchievement({{ $focus['game']->id }}, {{ $focus['target']?->id ?? 'null' }})" aria-label="Roll for achievement in {{ $focus['game']->name }}" class="btn btn-primary">Roll for achievement</button>
    </div>
@elseif ($focus['status'] === AchievementProgressStatus::Unavailable)
    <div class="flex min-h-18 flex-col justify-center gap-1">
        <p class="max-w-prose text-ink-2">Steam did not share your progress. Check that your game details are public, then reload your library.</p>
        <x-steam-privacy-link />
    </div>
@else
    <p class="flex min-h-18 max-w-prose items-center text-ink-2">No achievements available yet.</p>
@endif
