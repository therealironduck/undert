<?php

declare(strict_types=1);

namespace App\Steam;

final readonly class SteamPlayerAchievementDto
{
    public function __construct(
        public string $name,
        public bool $achieved,
        public ?int $unlockTime,
    ) {}
}
