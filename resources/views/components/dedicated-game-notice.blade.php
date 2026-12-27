@props(['game'])

<p class="max-w-prose text-lg text-ink-2">{{ $game->name }} has its own page.{{ $game->pivot->focused_at === null ? '' : ' You can safely remove it from focus.' }}</p>
