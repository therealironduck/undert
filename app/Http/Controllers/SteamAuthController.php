<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\FetchUserSteamGames;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as TwoUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class SteamAuthController extends Controller
{
    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('steam')->redirect();
    }

    public function callback(): RedirectResponse
    {
        /** @var TwoUser */
        $steamUser = Socialite::driver('steam')->user();

        $user = User::updateOrCreate([
            'steam_id' => $steamUser->id,
        ], [
            'name'        => $steamUser->nickname,
            'avatar'      => $steamUser->avatar,
            'profile_url' => $steamUser->getRaw()['profileurl'],
        ]);

        Auth::login($user);
        FetchUserSteamGames::dispatch($user);

        return redirect('/dashboard');
    }
}
