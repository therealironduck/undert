<?php

namespace App\Enums;

enum UserFetchStatus: string
{
    case Pending = 'pending';
    case Fetching = 'fetching';
    case Done = 'done';
    case Failed = 'failed';

    public function isInProgress(): bool
    {
        return $this === self::Pending || $this === self::Fetching;
    }
}
