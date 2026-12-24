@props(['cover' => [], 'contain' => []])

@php
    $images = collect($cover)->map(fn (?string $url): array => ['url' => $url, 'fit' => 'object-cover'])
        ->concat(collect($contain)->map(fn (?string $url): array => ['url' => $url, 'fit' => 'object-contain']))
        ->filter(fn (array $image): bool => filled($image['url']))
        ->values();
    $first = $images->first();
@endphp

{{-- An image can fail before Alpine listens for errors, so x-init loads it again to trigger the fallback. --}}
<img src="{{ $first['url'] }}" wire:key="image-{{ md5($images->toJson()) }}" wire:ignore data-fallbacks="{{ $images->skip(1)->values()->toJson(JSON_UNESCAPED_SLASHES) }}" x-data="{ fallbacks: JSON.parse($el.dataset.fallbacks) }" x-init="if ($el.complete && $el.naturalWidth === 0) { $el.src = $el.src }" x-on:error="if (fallbacks.length > 0) { const next = fallbacks.shift(); $el.classList.remove('object-cover', 'object-contain'); $el.classList.add(next.fit); $el.src = next.url }" {{ $attributes->merge(['alt' => ''])->class($first['fit']) }}>
