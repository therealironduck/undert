@props(['title', 'achievements', 'alwaysColored' => false])

<section class="flex flex-col gap-3" aria-label="{{ $title }}">
    <h3 class="font-body text-sm tracking-normal text-muted">{{ $title }} <span class="tabular-nums">({{ $achievements->count() }})</span></h3>
    <ul class="grid gap-x-10 border-t border-rule lg:grid-cols-2">
        @foreach ($achievements as $achievement)
            <x-achievement-row wire:key="achievement-{{ $achievement->id }}" :achievement="$achievement" :always-colored="$alwaysColored" />
        @endforeach
    </ul>
</section>
