<?php

namespace App\Enums;

enum AchievementProgressStatus
{
    case Pending;
    case Unavailable;
    case Empty;
    case Available;
}
