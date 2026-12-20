<?php

namespace Database\Factories;

use App\Models\SteamGame;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SteamGame>
 */
class SteamGameFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'app_id' => fake()->unique()->numberBetween(0),
            'name'   => fake()->word(),
        ];
    }
}
