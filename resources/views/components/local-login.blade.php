<?php

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $search = '';

    /** The picker lists every account, so it must never answer outside the local environment. */
    public function boot(): void
    {
        abort_unless(app()->environment('local'), 404);
    }

    /** @return Collection<int, User> */
    #[Computed]
    public function users(): Collection
    {
        return User::query()
            ->searchName($this->search)
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }
};
?>

<div x-data>
    <button type="button" x-on:click="$refs.userPicker.showModal()" aria-haspopup="dialog" class="flex min-h-10 w-full cursor-pointer items-center justify-center text-sm text-ink-2 underline hover:text-ink active:text-muted">Sign in as a user (local only)</button>

    {{-- The browser owns the dialog's open attribute, so Livewire must not morph it away. --}}
    <dialog x-ref="userPicker" wire:ignore.self x-on:close="$wire.set('search', '')" x-on:click.self="$el.close()" aria-labelledby="user-picker-title" class="m-auto h-[min(40rem,85dvh)] w-[calc(100%-2.5rem)] max-w-lg flex-col overflow-hidden rounded-card border border-edge bg-paper-2 text-ink backdrop:bg-paper/80 open:flex">
        <div class="flex flex-col gap-4 border-b border-rule p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 id="user-picker-title" class="truncate text-2xl">Select a user</h2>
                <button type="button" x-on:click="$refs.userPicker.close()" class="btn btn-text shrink-0">Close</button>
            </div>
            <input type="search" autofocus autocomplete="off" wire:model.live.debounce.350ms="search" aria-label="Search users by name" placeholder="Search users by name" class="field">
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-2" wire:loading.class="opacity-60" wire:target="search">
            @if ($this->users->isEmpty())
                <p class="p-3 text-sm text-muted">{{ trim($search) !== '' ? 'No matching users. Try a different search.' : 'No users yet. Sign in with Steam first.' }}</p>
            @else
                <ul>
                    @foreach ($this->users as $user)
                        <li wire:key="selectable-user-{{ $user->id }}">
                            <a href="{{ route('auth.local', $user) }}" class="flex w-full items-center gap-4 rounded-control p-2 text-left font-semibold hover:bg-paper-3 focus-visible:-outline-offset-2 active:bg-rule">
                                @if ($user->avatar)
                                    <img src="{{ $user->avatarUrl() }}" alt="" width="48" height="48" loading="lazy" class="size-12 shrink-0 rounded-image bg-paper-3 object-cover">
                                @else
                                    <span class="size-12 shrink-0 rounded-image bg-paper-3" aria-hidden="true"></span>
                                @endif
                                <span class="flex min-w-0 flex-col gap-1">
                                    <span class="break-words">{{ $user->name }}</span>
                                    <span class="text-sm font-normal text-muted tabular-nums">{{ $user->steam_id }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </dialog>
</div>
