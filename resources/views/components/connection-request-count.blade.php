<?php

use App\Models\GameConnection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return [
            'echo-private:App.Models.User.'.auth()->id().',GameConnectionChanged' => '$refresh',
            'game-connection-changed' => '$refresh',
        ];
    }

    #[Computed]
    public function requestCount(): int
    {
        return GameConnection::query()->pending()->where('recipient_id', auth()->id())->count();
    }
};
?>

<div class="contents">
    <x-live-refresh :waiting="false" />

    @if ($this->requestCount > 0)
        <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-accent px-1.5 text-xs leading-none text-accent-ink tabular-nums max-sm:absolute max-sm:-top-1 max-sm:-right-1 sm:ml-1.5">{{ $this->requestCount }}<span class="sr-only"> {{ Str::plural('request', $this->requestCount) }} to play together</span></span>
    @endif
</div>
