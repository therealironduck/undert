<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Jobs\FetchUserSteamGames;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as TwoUser;
use SocialiteProviders\Steam\Provider as SteamProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class SteamAccountController extends Controller
{
    public function redirect(): SymfonyRedirectResponse
    {
        $provider = Socialite::driver('steam');

        if ($provider instanceof SteamProvider) {
            $provider->redirectUrl(route('profile.steam.callback'));
        }

        return $provider->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $provider = Socialite::driver('steam');

        if ($provider instanceof SteamProvider) {
            $provider->redirectUrl(route('profile.steam.callback')); // @codeCoverageIgnore
        }

        /** @var TwoUser $steamUser */
        $steamUser = $provider->user();

        /** @var User $user */
        $user = $request->user();

        if (! is_string($steamUser->id) || $steamUser->id !== (string) $user->steam_id) {
            return redirect()->route('profile.edit')
                ->with('error', 'That Steam account does not match your attached account.');
        }

        $user->update([
            'name'        => $steamUser->nickname,
            'avatar'      => $steamUser->avatar,
            'profile_url' => $steamUser->getRaw()['profileurl'],
        ]);

        FetchUserSteamGames::dispatch($user);

        return redirect()->route('profile.edit')
            ->with('status', 'Steam account refreshed. Your games are updating.');
    }
}
