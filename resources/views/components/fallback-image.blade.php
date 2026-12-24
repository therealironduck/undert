@props(['cover' => [], 'contain' => []])

@php
    $images = collect($cover)->map(fn (?string $url): array => ['url' => $url, 'fit' => 'object-cover'])
        ->concat(collect($contain)->map(fn (?string $url): array => ['url' => $url, 'fit' => 'object-contain']))
        ->filter(fn (array $image): bool => filled($image['url']))
        ->values();
    $first = $images->first();
@endphp

<img src="{{ $first['url'] }}" wire:key="image-{{ md5($images->toJson()) }}" wire:ignore data-fallbacks="{{ $images->skip(1)->values()->toJson(JSON_UNESCAPED_SLASHES) }}" x-data="{ fallbacks: JSON.parse($el.dataset.fallbacks) }" x-on:error="if (fallbacks.length > 0) { const next = fallbacks.shift(); $el.classList.remove('object-cover', 'object-contain'); $el.classList.add(next.fit); $el.src = next.url }" {{ $attributes->merge(['alt' => ''])->class($first['fit']) }}>
