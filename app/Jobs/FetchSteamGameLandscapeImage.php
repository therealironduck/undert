<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\SteamGame;
use App\Steam\Steam;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

#[Tries(3)]
#[Backoff([30, 120])]
#[Timeout(20)]
#[FailOnTimeout]
class FetchSteamGameLandscapeImage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(public int $gameId) {}

    public function uniqueId(): string
    {
        return (string) $this->gameId;
    }

    public function handle(): void
    {
        $game = SteamGame::query()->find($this->gameId);

        if ($game === null || $game->landscape_image !== null || ($game->landscape_image_checked_at !== null && now()->subDay()->lessThan($game->landscape_image_checked_at))) {
            return;
        }

        $game->update([
            'landscape_image'            => Steam::getGameLandscapeImage($game),
            'landscape_image_checked_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        SteamGame::query()
            ->whereKey($this->gameId)
            ->whereNull('landscape_image')
            ->update(['landscape_image_checked_at' => now()]);
    }
}
