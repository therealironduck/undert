@props(['game', 'partner' => null, 'label' => 'Play together', 'iconOnly' => false])

<button type="button" x-data x-on:click="$dispatch('open-game-connection', { gameId: {{ $game->id }} })" aria-haspopup="dialog" aria-label="{{ $partner ? 'Playing '.$game->name.' with '.$partner->name : $label.': '.$game->name }}" @if ($iconOnly) title="{{ $partner ? 'Playing with '.$partner->name : $label }}" @endif {{ $attributes->class(['btn', 'btn-text btn-icon' => $iconOnly, 'min-w-0 max-w-56' => ! $iconOnly]) }}>
    @if ($partner)
        <x-players class="size-5 text-ink" />
    @elseif ($iconOnly)
        <x-player-add class="size-5" />
    @endif
    @unless ($iconOnly)
        <span class="truncate leading-normal">{{ $partner?->name ?? $label }}</span>
    @endunless
</button>
