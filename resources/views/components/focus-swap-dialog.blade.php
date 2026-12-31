<?php

use App\Models\SteamGame;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public ?int $gameId = null;

    public function open(int $gameId): void
    {
        $this->close();
        $this->gameId = $gameId;
    }

    public function close(): void
    {
        $this->reset();
        $this->resetErrorBag();
    }

    /** The game that is waiting for a focus slot. */
    #[Computed]
    public function game(): ?SteamGame
    {
        return $this->gameId === null ? null : auth()->user()->steamGames()->findOrFail($this->gameId);
    }

    /** @return Collection<int, SteamGame> */
    #[Computed]
    public function focusedGames(): Collection
    {
        return auth()->user()->steamGames()
            ->wherePivotNotNull('focused_at')
            ->orderByPivot('focused_at')
            ->get();
    }

    public function swapWith(int $replacedGameId): void
    {
        $this->resetErrorBag();

        abort_if($this->gameId === null, 404);

        if (auth()->user()->focusGame($this->gameId, $replacedGameId)) {
            $this->dispatch('focus-swapped');
        } else {
            $this->addError('focus', 'That game already left focus. Choose another one.');
        }

        unset($this->focusedGames);
    }

    /** Frees a slot without filling it with the waiting game. */
    public function removeFromFocus(int $gameId): void
    {
        auth()->user()->unfocusGame($gameId);
        $this->dispatch('focus-swapped');

        unset($this->focusedGames);
    }
};
?>

<div class="contents" x-data x-on:open-focus-swap.window="$refs.focusSwapDialog.showModal(); $wire.open($event.detail.gameId)" x-on:focus-swapped.window="$refs.focusSwapDialog.close()">
    {{-- The browser owns the dialog's open attribute, so Livewire must not morph it away. --}}
    <dialog x-ref="focusSwapDialog" wire:ignore.self x-on:close="$wire.close()" x-on:click.self="$el.close()" aria-labelledby="focus-swap-title" class="m-auto max-h-[85dvh] w-[calc(100%-2.5rem)] max-w-lg flex-col overflow-hidden rounded-card border border-edge bg-paper-2 text-ink backdrop:bg-paper/80 open:flex">
        <div class="flex items-start justify-between gap-3 border-b border-rule p-5">
            <div class="flex min-w-0 flex-col gap-1">
                <h2 id="focus-swap-title" class="text-2xl">Swap into focus</h2>
                @if ($this->game)
                    <p class="break-words text-ink-2">Choose the game that makes room for <span class="font-semibold text-ink">{{ $this->game->name }}</span>, or remove one to free its slot.</p>
                @endif
            </div>
            <button type="button" x-on:click="$refs.focusSwapDialog.close()" class="btn btn-text shrink-0">Close</button>
        </div>

        <div class="flex min-h-40 flex-col gap-2 overflow-y-auto overscroll-contain p-2">
            @error('focus')
                <p role="alert" class="px-3 pt-3 text-sm text-error">{{ $message }}</p>
            @enderror

            @if ($gameId === null)
                <div role="status" class="flex items-center gap-3 p-3 text-sm text-ink-2">
                    <x-spinner class="size-4" />
                    <span>Loading…</span>
                </div>
            @else
                <ul>
                    @foreach ($this->focusedGames as $game)
                        <li wire:key="focused-game-{{ $game->id }}" class="flex items-center gap-1">
                            <button type="button" wire:click="swapWith({{ $game->id }})" wire:loading.attr="disabled" wire:target="swapWith, removeFromFocus" aria-label="Swap out {{ $game->name }}" class="flex min-w-0 flex-1 cursor-pointer items-center gap-4 rounded-control p-2 text-left font-semibold hover:bg-paper-3 focus-visible:-outline-offset-2 active:bg-rule disabled:cursor-not-allowed disabled:opacity-55">
                                <x-fallback-image :cover="[$game->coverUrl()]" :contain="[$game->iconUrl(), asset('images/game-placeholder.svg')]" class="aspect-[2/3] w-12 shrink-0 rounded-image bg-paper-3" />
                                <span class="min-w-0 flex-1 break-words">{{ $game->name }}</span>
                                <x-swap class="mr-2 size-5 text-muted" />
                            </button>
                            <button type="button" wire:click="removeFromFocus({{ $game->id }})" wire:loading.attr="disabled" wire:target="swapWith, removeFromFocus" aria-label="Remove from focus: {{ $game->name }}" title="Remove from focus" class="btn btn-text mx-0 shrink-0">Remove</button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </dialog>
</div>
