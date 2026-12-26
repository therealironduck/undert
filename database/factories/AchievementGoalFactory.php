<?php

namespace Database\Factories;

use App\Models\Achievement;
use App\Models\AchievementGoal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AchievementGoal>
 */
class AchievementGoalFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id'        => User::factory(),
            'achievement_id' => Achievement::factory(),
            'steam_game_id'  => fn (array $attributes) => Achievement::query()->whereKey($attributes['achievement_id'])->value('steam_game_id'),
            'slot'           => 1,
        ];
    }
}
