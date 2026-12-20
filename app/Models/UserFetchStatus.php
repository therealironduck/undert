<?php

namespace App\Models;

enum UserFetchStatus: string
{
    case Pending = 'pending';
    case Fetching = 'fetching';
    case Done = 'done';
    case Failed = 'failed';
}
