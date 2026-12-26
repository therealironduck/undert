@props(['title', 'achievements', 'alwaysColored' => false])

<section class="flex flex-col gap-3" aria-label="{{ $title }}">
    <h3 class="font-body text-sm tracking-normal text-muted">{{ $title }} <span class="tabular-nums">({{ $achievements->count() }})</span></h3>
    <ul class="grid gap-x-10 border-t border-rule lg:grid-cols-2">
        @foreach ($achievements as $achievement)
            <li wire:key="achievement-{{ $achievement->id }}" class="flex items-start gap-4 border-b border-rule py-4">
                <x-fallback-image :cover="[$achievement->iconUrl($alwaysColored || $achievement->pivot->achieved), asset('images/achievement-placeholder.svg')]" loading="lazy" class="size-12 shrink-0 rounded-image bg-paper-3" />
                <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                    <p class="font-semibold break-words">{{ $achievement->display_name }}</p>
                    @if ($achievement->description)
                        <p class="max-w-prose text-sm break-words text-ink-2">{{ $achievement->description }}</p>
                    @elseif ($achievement->hidden)
                        <p class="text-sm text-muted">Steam keeps the details of this one hidden.</p>
                    @endif
                    @if ($achievement->pivot->achieved && $achievement->pivot->unlock_time > 0)
                        <p class="text-sm text-muted">Unlocked on {{ Date::createFromTimestamp($achievement->pivot->unlock_time)->format('j F Y') }}</p>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
</section>
