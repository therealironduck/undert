<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Whether a player works towards an achievement on purpose or unlocks it along the way.
 */
enum AchievementType: string
{
    case Active = 'active';
    case Passive = 'passive';

    /** A player has one active goal, with a passive one on each side. */
    public static function forSlot(int $slot): self
    {
        return $slot === 2 ? self::Active : self::Passive;
    }

    public function label(): string
    {
        return match ($this) {
            self::Active  => 'Active',
            self::Passive => 'Passive',
        };
    }
}
