<?php

declare(strict_types=1);

use App\Steam\SteamImageCache;
use Illuminate\Support\Facades\Schedule;

Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('telescope:prune')->daily();
Schedule::call(fn (SteamImageCache $images) => $images->prune())->name('prune-steam-images')->daily();
