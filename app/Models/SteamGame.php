<?php

namespace App\Models;

use Database\Factories\SteamGameFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SteamGame extends Model
{
    /** @use HasFactory<SteamGameFactory> */
    use HasFactory;
}
