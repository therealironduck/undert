<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\GameConnection;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An achievement fetch for a focused game has finished, whether it succeeded or gave up.
 */
class UserAchievementsFetched implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(public int $userId, public int $gameId) {}

    /**
     * A connected partner sees this progress on their own dashboard.
     *
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $connection = GameConnection::query()
            ->accepted()
            ->where('steam_game_id', $this->gameId)
            ->whereAny(['requester_id', 'recipient_id'], $this->userId)
            ->first();

        return array_map(
            fn (int $userId): PrivateChannel => new PrivateChannel('App.Models.User.'.$userId),
            $connection?->playerIds() ?? [$this->userId],
        );
    }
}
