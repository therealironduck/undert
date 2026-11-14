<?php

declare(strict_types=1);

namespace App\Steam;

final readonly class SteamGameDto
{
    public function __construct(
        public int $appid,
        public string $name,
        public ?string $iconHash = null,
    ) {}
}
