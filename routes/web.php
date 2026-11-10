<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as TwoUser;

Route::get('/', function () {
    return redirect()->route(Auth::check() ? 'dashboard' : 'login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

Route::middleware(['guest'])->name('auth.')->group(function (): void {
    Route::get('/auth/redirect', function () {
        return Socialite::driver('steam')->redirect();
    })->name('redirect');

    Route::get('/auth/callback', function () {
        $user = Socialite::driver('steam')->user();
        assert($user instanceof TwoUser);

        $uwu = User::updateOrCreate([
            'steam_id' => $user->id,
        ], [
            'name'        => $user->nickname,
            'avatar'      => $user->avatar,
            'profile_url' => $user->getRaw()['profileurl'],
        ]);

        Auth::login($uwu);

        return redirect('/dashboard');
    })->name('callback');
});
