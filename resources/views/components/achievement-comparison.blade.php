@props(['partner', 'comparison', 'alwaysColored' => false])

@php($previewSize = 10)

{{-- The browser owns the open attribute of each details element, so Livewire must not morph it away. --}}
<section {{ $attributes->class(['flex flex-col gap-8 pt-6']) }} aria-labelledby="comparison-title">
    <h2 id="comparison-title" class="text-2xl break-words">Compared with {{ $partner->name }}</h2>

    <div class="grid gap-x-10 gap-y-10 lg:grid-cols-2">
        @foreach ([
            'partner' => [$partner, 'Only '.$partner->name, $partner->name.' has nothing that you are missing.'],
            'player' => [auth()->user(), 'Only you', 'You have nothing that '.$partner->name.' is missing.'],
        ] as $group => [$owner, $title, $emptyText])
            <div class="flex min-w-0 flex-col">
                <div class="flex items-center gap-4 border-b border-edge pb-4">
                    <x-avatar :user="$owner" />
                    <h3 class="flex-1 text-xl">{{ $title }}</h3>
                    <p class="text-3xl font-semibold tabular-nums">{{ $comparison[$group]->count() }}<span class="sr-only"> achievements</span></p>
                </div>

                @if ($comparison[$group]->isEmpty())
                    <p class="py-4 text-ink-2">{{ $emptyText }}</p>
                @else
                    <ul>
                        @foreach ($comparison[$group]->take($previewSize) as $achievement)
                            <x-achievement-row wire:key="achievement-{{ $achievement->id }}" :achievement="$achievement" />
                        @endforeach
                    </ul>
                    @if ($comparison[$group]->count() > $previewSize)
                        <details wire:key="more-{{ $group }}" wire:ignore.self>
                            <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold tabular-nums hover:text-ink-2 active:text-muted">Show {{ $comparison[$group]->count() - $previewSize }} more</summary>
                            <ul class="border-t border-rule">
                                @foreach ($comparison[$group]->skip($previewSize) as $achievement)
                                    <x-achievement-row wire:key="achievement-{{ $achievement->id }}" :achievement="$achievement" />
                                @endforeach
                            </ul>
                        </details>
                    @endif
                @endif
            </div>
        @endforeach
    </div>

    @if ($comparison['both']->isNotEmpty() || $comparison['neither']->isNotEmpty())
        <div class="divide-y divide-rule border-y border-rule">
            @foreach (['both' => 'Both of you', 'neither' => 'Neither of you'] as $group => $title)
                @if ($comparison[$group]->isNotEmpty())
                    <details wire:key="shared-{{ $group }}" wire:ignore.self>
                        <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold tabular-nums hover:text-ink-2 active:text-muted">{{ $title }} ({{ $comparison[$group]->count() }})</summary>
                        <ul class="grid gap-x-10 border-t border-rule lg:grid-cols-2">
                            @foreach ($comparison[$group] as $achievement)
                                <x-achievement-row wire:key="achievement-{{ $achievement->id }}" :achievement="$achievement" :always-colored="$alwaysColored" :is-dated="false" />
                            @endforeach
                        </ul>
                    </details>
                @endif
            @endforeach
        </div>
    @endif
</section>
