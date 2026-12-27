<?php

declare(strict_types=1);

use App\Games\WeightedPicker;
use Random\Engine\Mt19937;
use Random\Randomizer;

it('picks an achievement as often as its weight says', function (): void {
    $picker = new WeightedPicker(new Randomizer(new Mt19937(1)));
    $picks = [10 => 0, 20 => 0, 30 => 0];

    for ($roll = 0; $roll < 9000; $roll++) {
        $picks[$picker->pick([10 => 1, 20 => 3, 30 => 5])]++;
    }

    expect($picks[10])->toBeBetween(900, 1100);
    expect($picks[20])->toBeBetween(2850, 3150);
    expect($picks[30])->toBeBetween(4850, 5150);
});
