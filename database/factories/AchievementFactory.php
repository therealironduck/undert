<?php

namespace Database\Factories;

use App\Models\Achievement;
use App\Models\SteamGame;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Achievement>
 */
class AchievementFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'steam_game_id' => SteamGame::factory(),
            'display_name'  => fake()->words(3, true),
            'name'          => fake()->unique()->word(),
            'hidden'        => fake()->boolean(),
            'description'   => fake()->sentence(),
            'icon'          => fake()->imageUrl(),
            'icon_gray'     => fake()->imageUrl(),
        ];
    }
}
