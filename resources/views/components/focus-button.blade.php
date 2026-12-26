@props(['game', 'isFull'])

@php
    [$label, $action] = match (true) {
        $game->pivot->focused_at !== null => ['Remove from focus', 'removeFromFocus('.$game->id.')'],
        $isFull => ['Swap into focus', "\$dispatch('open-focus-swap', { gameId: ".$game->id.' })'],
        default => ['Add to focus', 'addToFocus('.$game->id.')'],
    };
@endphp

{{-- One button for every state that is never really disabled, so the keyboard focus stays on it. Repeating an action does no harm. --}}
<button type="button" wire:click="{{ $action }}" wire:loading.attr="aria-disabled" @if ($isFull && $game->pivot->focused_at === null) aria-haspopup="dialog" @endif aria-label="{{ $label }}: {{ $game->name }}" {{ $attributes->class(['btn']) }}>{{ $label }}</button>
