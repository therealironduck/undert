<?php

declare(strict_types=1);

use App\Http\Controllers\SteamAuthController;
use App\Jobs\FetchUserSteamGames;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(Auth::check() ? 'dashboard' : 'login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');
    Route::livewire('library', 'pages::library')->name('library');
    Route::livewire('library/{game}', 'pages::game')->name('game.show');
});

require __DIR__.'/settings.php';

Route::middleware(['guest'])->name('auth.')->group(function (): void {
    Route::get('/auth/redirect', [SteamAuthController::class, 'redirect'])->name('redirect');
    Route::get('/auth/callback', [SteamAuthController::class, 'callback'])->name('callback');
    Route::get('/auth/local', function () {
        abort_unless(app()->environment('local'), 404);

        $user = User::query()->firstOrFail();
        Auth::login($user);
        FetchUserSteamGames::dispatch($user);

        return redirect()->route('dashboard');
    })->name('local');
});
