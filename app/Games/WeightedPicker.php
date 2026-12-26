<?php

declare(strict_types=1);

namespace App\Games;

use Random\Randomizer;

final readonly class WeightedPicker
{
    public function __construct(private Randomizer $randomizer = new Randomizer) {}

    /**
     * Picks one key, where a weight of 5 is five times as likely as a weight of 1.
     *
     * @param  non-empty-array<int, int<1, max>>  $weights
     */
    public function pick(array $weights): int
    {
        $remaining = $this->randomizer->getInt(1, array_sum($weights));

        return (int) array_find_key($weights, function (int $weight) use (&$remaining): bool {
            $remaining -= $weight;

            return $remaining <= 0;
        });
    }
}
