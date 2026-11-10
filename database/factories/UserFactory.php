<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name'           => fake()->name(),
            'steam_id'       => fake()->unique()->numberBetween(10000000000000000, 99999999999999999),
            'avatar'         => null,
            'profile_url'    => fake()->url(),
            'remember_token' => Str::random(10),
        ];
    }
}
