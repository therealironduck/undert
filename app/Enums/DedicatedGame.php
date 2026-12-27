<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Games with their own page and their own way to roll achievements.
 */
enum DedicatedGame: string
{
    case Isaac = 'isaac';

    public static function tryFromAppId(int $appId): ?self
    {
        return array_find(self::cases(), fn (self $game): bool => $game->appId() === $appId);
    }

    public function appId(): int
    {
        return match ($this) {
            self::Isaac => 250900,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Isaac => 'Isaac',
        };
    }

    public function routeName(): string
    {
        return 'games.'.$this->value;
    }

    /** The path on the games disk. */
    public function achievementsPath(): string
    {
        return $this->value.'.json';
    }
}
