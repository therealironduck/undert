<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Steam\SteamImageCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(): View
    {
        return view('pages.settings.profile');
    }

    public function destroy(Request $request, SteamImageCache $images): RedirectResponse
    {
        /** @var User */
        $user = $request->user();

        Auth::logout();

        $user->delete();

        if ($user->avatar !== null) {
            $images->forget($user->avatar);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
