<?php

declare(strict_types=1);

namespace App\Steam;

final readonly class SteamAchievementDto
{
    public function __construct(
        public string $name,
        public string $displayName,
        public bool $hidden,
        public ?string $description,
        public string $icon,
        public string $iconGray,
    ) {}
}
