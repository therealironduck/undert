@props(['label', 'description', 'status', 'unlocked', 'total', 'percentage', 'isCompleted' => false])

@php
    use App\Enums\AchievementProgressStatus;
@endphp

<div {{ $attributes->class(['flex min-w-0 flex-col gap-2']) }}>
    <div class="flex items-center justify-between gap-x-3 text-sm">
        <span class="min-w-0 truncate text-muted">{{ $label }}</span>
        @if ($status === AchievementProgressStatus::Available)
            <span class="shrink-0 font-semibold tabular-nums">{{ $unlocked }}/{{ $total }} · {{ $percentage }}%</span>
        @else
            <span class="shrink-0 text-ink-2">{{ match ($status) {
                AchievementProgressStatus::Pending => 'Loading…',
                AchievementProgressStatus::Unavailable => 'Progress unavailable',
                AchievementProgressStatus::Empty => 'No achievements available',
            } }}</span>
        @endif
    </div>
    <div class="h-1.5 overflow-hidden rounded-full bg-rule" role="progressbar" aria-label="{{ $description }}" aria-valuemin="0" aria-valuemax="100" @if ($status !== AchievementProgressStatus::Pending) aria-valuenow="{{ $percentage }}" @endif>
        @if ($status === AchievementProgressStatus::Pending)
            <div wire:key="progress-loading" class="h-full animate-pulse rounded-full bg-edge motion-reduce:animate-none"></div>
        @else
            <div wire:key="progress-value" @class(['h-full rounded-full', $isCompleted ? 'bg-success' : 'bg-accent']) style="width: {{ $percentage }}%"></div>
        @endif
    </div>
</div>
