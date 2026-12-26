<?php

namespace Database\Factories;

use App\Models\GameConnection;
use App\Models\SteamGame;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GameConnection>
 */
class GameConnectionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'steam_game_id' => SteamGame::factory(),
            'requester_id'  => User::factory(),
            'recipient_id'  => User::factory(),
        ];
    }

    public function accepted(): static
    {
        return $this->state(['accepted_at' => now()]);
    }
}
