<?php

declare(strict_types=1);

namespace App\Events;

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

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.'.$this->userId);
    }
}
