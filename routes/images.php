<?php

declare(strict_types=1);

use App\Http\Controllers\SteamImageController;
use Illuminate\Support\Facades\Route;

/*
 * These routes only accept links signed by the app and never start a session.
 */
Route::controller(SteamImageController::class)->prefix('images')->name('images.')->group(function (): void {
    Route::get('user/{user:steam_id}', 'user')->name('user');
    Route::get('games/cover/{game:app_id}', 'gameCover')->name('games.cover');
    Route::get('games/landscape/{game:app_id}', 'gameLandscape')->name('games.landscape');
    Route::get('games/icon/{game:app_id}', 'gameIcon')->name('games.icon');
    Route::get('achievements/unlocked/{achievement}', 'unlockedAchievement')->name('achievements.unlocked');
    Route::get('achievements/locked/{achievement}', 'lockedAchievement')->name('achievements.locked');
});
