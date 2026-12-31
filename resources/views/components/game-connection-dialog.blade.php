<?php

use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public ?int $gameId = null;

    #[Locked]
    public bool $isConfirmingDisconnect = false;

    #[Locked]
    public bool $hasSteamFailed = false;

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return ['echo-private:App.Models.User.'.auth()->id().',GameConnectionChanged' => '$refresh'];
    }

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

    #[Computed]
    public function game(): ?SteamGame
    {
        return $this->gameId === null ? null : auth()->user()->steamGames()->findOrFail($this->gameId);
    }

    /** The accepted connection, or else the request this player has sent. */
    #[Computed]
    public function connection(): ?GameConnection
    {
        return GameConnection::query()
            ->with(['requester', 'recipient'])
            ->where('steam_game_id', $this->gameId)
            ->where(fn ($connections) => $connections
                ->where('requester_id', auth()->id())
                ->orWhere(fn ($received) => $received->where('recipient_id', auth()->id())->accepted()))
            ->first();
    }

    /** @return Collection<int, GameConnection> */
    #[Computed]
    public function receivedRequests(): Collection
    {
        return GameConnection::query()
            ->with('requester')
            ->pending()
            ->where('steam_game_id', $this->gameId)
            ->where('recipient_id', auth()->id())
            ->oldest('id')
            ->get();
    }

    /**
     * Friends who can be asked, or null when Steam did not share the friends list.
     *
     * @return Collection<int, User>|null
     */
    #[Computed]
    public function friends(): ?Collection
    {
        $this->hasSteamFailed = false;

        try {
            return auth()->user()
                ->steamFriendsWithGame($this->gameId)
                ?->except($this->receivedRequests->pluck('requester_id')->all());
        } catch (ConnectionException|RequestException|UnexpectedValueException $exception) {
            report($exception);
            $this->hasSteamFailed = true;

            return null;
        }
    }

    /** @return array<int, int> */
    #[Computed]
    public function connectedPlayerIds(): array
    {
        return GameConnection::query()
            ->accepted()
            ->where('steam_game_id', $this->gameId)
            ->where(fn ($connections) => $connections
                ->whereIn('requester_id', $this->friends->modelKeys())
                ->orWhereIn('recipient_id', $this->friends->modelKeys()))
            ->get()
            ->flatMap(fn (GameConnection $connection): array => $connection->playerIds())
            ->all();
    }

    #[Computed]
    public function isInPartnersFocus(): bool
    {
        return $this->connection->partnerOf(auth()->user())
            ->steamGames()
            ->whereKey($this->gameId)
            ->wherePivotNotNull('focused_at')
            ->exists();
    }

    public function ask(int $friendId): void
    {
        $this->resetErrorBag();

        // An expired friends list is loaded from Steam again, which can fail.
        if ($this->friends === null) {
            return;
        }

        if (! auth()->user()->requestGameConnection($this->gameId, $friendId)) {
            $this->addError('connection', 'This player can no longer be asked for this game.');
        }

        $this->refreshConnection();
    }

    public function accept(int $connectionId): void
    {
        $this->resetErrorBag();

        if (! auth()->user()->acceptGameConnection($connectionId)) {
            $this->addError('connection', 'This request is no longer open.');
        } elseif (! auth()->user()->focusGame($this->gameId)) {
            $this->dispatch('open-focus-swap', gameId: $this->gameId);
        }

        $this->refreshConnection();
    }

    /** Declines or withdraws a request, or disconnects the game. */
    public function remove(int $connectionId): void
    {
        $this->resetErrorBag();
        auth()->user()->removeGameConnection($connectionId);
        $this->refreshConnection();
    }

    public function reloadFriends(): void
    {
        unset($this->friends);
    }

    public function confirmDisconnect(bool $isConfirming = true): void
    {
        $this->isConfirmingDisconnect = $isConfirming;
        $this->dispatch('connection-step-changed', focus: $isConfirming ? 'cancel-disconnect' : 'disconnect');
    }

    private function refreshConnection(): void
    {
        $this->isConfirmingDisconnect = false;
        unset($this->connection, $this->receivedRequests, $this->friends);
        $this->dispatch('game-connection-changed');
        $this->dispatch('connection-step-changed', focus: 'connection-status');
    }
};
?>

<div class="contents" x-data x-on:open-game-connection.window="$refs.connectionDialog.showModal(); $wire.open($event.detail.gameId)" x-on:open-focus-swap.window="$refs.connectionDialog.close()" x-on:connection-step-changed.window="setTimeout(() => $root.querySelector(`[data-step=${$event.detail.focus}]`)?.focus())">
    {{-- Each step removes the button that was pressed, so the focus moves on to what replaced it. --}}
    {{-- The browser owns the dialog's open attribute, so Livewire must not morph it away. --}}
    <dialog x-ref="connectionDialog" wire:ignore.self x-on:close="$wire.close()" x-on:click.self="$el.close()" aria-labelledby="game-connection-title" class="m-auto max-h-[85dvh] w-[calc(100%-2.5rem)] max-w-lg flex-col overflow-hidden rounded-card border border-edge bg-paper-2 text-ink backdrop:bg-paper/80 open:flex">
        <div class="flex items-start justify-between gap-3 border-b border-rule p-5">
            <div class="flex min-w-0 flex-col gap-1">
                <h2 id="game-connection-title" class="text-2xl">Play together</h2>
                @if ($this->game)
                    <p class="break-words text-ink-2">{{ $this->game->name }}</p>
                @endif
            </div>
            <button type="button" x-on:click="$refs.connectionDialog.close()" class="btn btn-text shrink-0">Close</button>
        </div>

        <div data-step="connection-status" tabindex="-1" class="flex min-h-40 flex-col gap-6 overflow-y-auto overscroll-contain p-5 focus-visible:-outline-offset-4">
            @error('connection')
                <p role="alert" class="text-sm text-error">{{ $message }}</p>
            @enderror

            <p wire:loading.flex wire:target="ask, reloadFriends" role="status" class="items-center gap-3 text-sm text-ink-2"><x-spinner class="size-4" />Waiting for Steam…</p>

            @if ($gameId === null)
                <div role="status" class="flex items-center gap-3 text-sm text-ink-2">
                    <x-spinner class="size-4" />
                    <span>Loading…</span>
                </div>
            @elseif ($this->connection?->accepted_at !== null)
                @php($partner = $this->connection->partnerOf(auth()->user()))
                <div class="flex items-center gap-4">
                    <x-avatar :user="$partner" class="size-16" />
                    <div class="flex min-w-0 flex-col gap-1">
                        <p class="text-lg font-semibold break-words">{{ $partner->name }}</p>
                        <p class="text-sm text-muted">Connected since {{ $this->connection->accepted_at->format('j F Y') }}</p>
                    </div>
                </div>

                <dl class="flex flex-col divide-y divide-rule border-y border-rule text-sm">
                    @foreach ([['You', $this->game->pivot->focused_at !== null], [$partner->name, $this->isInPartnersFocus]] as [$name, $isInFocus])
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="min-w-0 break-words text-muted">{{ $name }}</dt>
                            <dd class="shrink-0 font-semibold">{{ $isInFocus ? 'In focus' : 'Not in focus' }}</dd>
                        </div>
                    @endforeach
                </dl>

                @if ($this->game->dedicatedGame() === null && ($this->game->pivot->focused_at === null || ! $this->isInPartnersFocus))
                    <p class="text-sm text-ink-2">You can roll achievements together once you both have this game in focus.</p>
                @endif

                @if ($isConfirmingDisconnect)
                    <div wire:key="confirm-disconnect" class="flex flex-col gap-4">
                        <p>Disconnect from {{ $partner->name }}? Your shared achievement is removed, and you each go back to your own.</p>
                        <div class="flex flex-wrap justify-end gap-3">
                            <button type="button" wire:click="confirmDisconnect(false)" data-step="cancel-disconnect" class="btn">Cancel</button>
                            <button type="button" wire:click="remove({{ $this->connection->id }})" wire:loading.attr="disabled" class="btn btn-danger-fill">Disconnect</button>
                        </div>
                    </div>
                @else
                    <div wire:key="connection-actions" class="flex flex-wrap items-center justify-between gap-3">
                        <a href="{{ $partner->profile_url }}" target="_blank" rel="noopener noreferrer" class="flex min-h-10 items-center text-sm font-semibold underline hover:text-ink-2 active:text-muted pointer-coarse:min-h-11">View on Steam</a>
                        <button type="button" wire:click="confirmDisconnect" data-step="disconnect" class="btn btn-danger">Disconnect</button>
                    </div>
                @endif
            @else
                @if ($this->receivedRequests->isNotEmpty())
                    <section class="flex flex-col gap-3" aria-labelledby="received-requests-title">
                        <h3 id="received-requests-title" class="font-body text-sm tracking-normal text-muted">Wants to play with you</h3>
                        <ul class="flex flex-col gap-4">
                            @foreach ($this->receivedRequests as $request)
                                <li wire:key="received-request-{{ $request->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-3">
                                    <x-avatar :user="$request->requester" />
                                    <span class="min-w-0 flex-1 basis-32 font-semibold break-words">{{ $request->requester->name }}</span>
                                    <span class="flex gap-2">
                                        <button type="button" wire:click="remove({{ $request->id }})" wire:loading.attr="disabled" aria-label="Decline {{ $request->requester->name }}" class="btn">Decline</button>
                                        @if ($this->game->dedicatedGame() === null)
                                            <button type="button" wire:click="accept({{ $request->id }})" wire:loading.attr="disabled" aria-label="Accept {{ $request->requester->name }}" class="btn btn-primary">Accept</button>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if ($this->connection)
                    <div wire:key="sent-request" class="flex flex-wrap items-center gap-x-4 gap-y-3">
                        <x-avatar :user="$this->connection->recipient" />
                        <div class="flex min-w-0 flex-1 basis-40 flex-col gap-1">
                            <p class="font-semibold break-words">{{ $this->connection->recipient->name }}</p>
                            <p class="text-sm text-muted">Waiting for an answer</p>
                        </div>
                        <button type="button" wire:click="remove({{ $this->connection->id }})" wire:loading.attr="disabled" class="btn">Cancel request</button>
                    </div>
                @elseif ($this->game->dedicatedGame() !== null)
                    <p class="text-ink-2">This game has its own page, where everyone rolls their own achievements.</p>
                @elseif ($this->friends === null && $this->hasSteamFailed)
                    <div role="alert" class="flex flex-col items-start gap-4">
                        <p class="text-error">Your friends could not be loaded from Steam.</p>
                        <button type="button" wire:click="reloadFriends" wire:loading.attr="disabled" class="btn">Try again</button>
                    </div>
                @elseif ($this->friends === null)
                    <div class="flex flex-col items-start gap-4">
                        <p class="text-ink-2">Steam does not share your friends list. Set it to public in your Steam privacy settings, or let your friend send you the request.</p>
                        <button type="button" wire:click="reloadFriends" wire:loading.attr="disabled" class="btn">Check again</button>
                    </div>
                @elseif ($this->friends->isEmpty() && $this->receivedRequests->isEmpty())
                    <p class="text-ink-2">None of your Steam friends on Undert have this game in their library yet.</p>
                @elseif ($this->friends->isNotEmpty())
                    <section class="flex flex-col gap-3" aria-labelledby="friends-title">
                        <h3 id="friends-title" class="font-body text-sm tracking-normal text-muted">Steam friends who have this game</h3>
                        <ul class="flex flex-col gap-4">
                            @foreach ($this->friends as $friend)
                                <li wire:key="friend-{{ $friend->id }}" class="flex items-center gap-4">
                                    <x-avatar :user="$friend" />
                                    <span class="min-w-0 flex-1 font-semibold break-words">{{ $friend->name }}</span>
                                    @if (in_array($friend->id, $this->connectedPlayerIds, true))
                                        <span class="shrink-0 text-sm text-muted">Already connected</span>
                                    @else
                                        <button type="button" wire:click="ask({{ $friend->id }})" wire:loading.attr="disabled" aria-label="Ask {{ $friend->name }} to play together" class="btn shrink-0">Ask</button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endif
        </div>
    </dialog>
</div>
