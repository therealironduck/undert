<?php

declare(strict_types=1);

use App\Http\Controllers\SteamAuthController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(Auth::check() ? 'dashboard' : 'login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

Route::middleware(['guest'])->name('auth.')->group(function (): void {
    Route::get('/auth/redirect', [SteamAuthController::class, 'redirect'])->name('redirect');
    Route::get('/auth/callback', [SteamAuthController::class, 'callback'])->name('callback');
});
