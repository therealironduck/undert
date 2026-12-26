@props(['focus'])

@if ($focus['partner'] === null)
    <x-unlock-progress label="Total unlock progress" :description="$focus['game']->name.' achievement progress'" :status="$focus['progress']['status']" :unlocked="$focus['progress']['unlocked']" :total="$focus['progress']['total']" :percentage="$focus['progress']['percentage']" :is-completed="$focus['isCompleted']" class="grow basis-60 sm:max-w-80" />
@else
    <div class="grid w-full gap-x-6 gap-y-3 sm:grid-cols-2">
        <x-unlock-progress label="Your progress" :description="'Your '.$focus['game']->name.' achievement progress'" :status="$focus['progress']['status']" :unlocked="$focus['progress']['unlocked']" :total="$focus['progress']['total']" :percentage="$focus['progress']['percentage']" :is-completed="$focus['isCompleted']" />
        @if ($focus['isWaitingForPartner'])
            <div class="flex min-w-0 justify-between gap-x-3 text-sm">
                <span class="min-w-0 truncate text-muted">{{ $focus['partner']->name }}</span>
                <span class="shrink-0 text-ink-2">Not in focus</span>
            </div>
        @else
            <x-unlock-progress :label="$focus['partner']->name" :description="$focus['partner']->name.' '.$focus['game']->name.' achievement progress'" :status="$focus['partnerProgress']['status']" :unlocked="$focus['partnerProgress']['unlocked']" :total="$focus['partnerProgress']['total']" :percentage="$focus['partnerProgress']['percentage']" :is-completed="$focus['isCompleted']" />
        @endif
    </div>
@endif
