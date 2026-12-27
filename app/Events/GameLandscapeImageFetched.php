<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A game received its landscape image, which every player focusing the game sees on the dashboard.
 * A game with its own page shows it to every owner.
 */
class GameLandscapeImageFetched implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(public int $gameId) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        $isDedicated = SteamGame::query()->find($this->gameId)?->dedicatedGame() !== null;

        return User::query()
            ->whereHas('steamGames', fn ($games) => $games
                ->whereKey($this->gameId)
                ->unless($isDedicated, fn ($games) => $games->whereNotNull('steam_game_user.focused_at')))
            ->get(['id'])
            ->map(fn (User $user): PrivateChannel => new PrivateChannel('App.Models.User.'.$user->id))
            ->all();
    }
}
