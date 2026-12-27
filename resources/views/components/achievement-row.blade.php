@props(['achievement', 'alwaysColored' => false, 'isDated' => true])

{{-- Requires the pivot of the player whose progress it shows. --}}
<li {{ $attributes->class(['flex items-start gap-4 border-b border-rule py-4']) }}>
    <x-fallback-image :cover="[$achievement->iconUrl($alwaysColored || $achievement->pivot->achieved), asset('images/achievement-placeholder.svg')]" loading="lazy" class="size-12 shrink-0 rounded-image bg-paper-3" />
    <div class="flex min-w-0 flex-1 flex-col gap-0.5">
        <p class="font-semibold break-words">{{ $achievement->display_name }}</p>
        @if ($achievement->description)
            <p class="max-w-prose text-sm break-words text-ink-2">{{ $achievement->description }}</p>
        @elseif ($achievement->hidden)
            <p class="text-sm text-muted">Steam keeps the details of this one hidden.</p>
        @endif
        @if ($isDated && $achievement->pivot->achieved && $achievement->pivot->unlock_time > 0)
            <p class="text-sm text-muted">Unlocked on {{ Date::createFromTimestamp($achievement->pivot->unlock_time)->format('j F Y') }}</p>
        @endif
    </div>
</li>
