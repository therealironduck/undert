<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Achievement;
use App\Models\SteamGame;
use App\Models\User;
use App\Steam\SteamImageCache;
use Illuminate\Http\Client\HttpClientException;
use Symfony\Component\HttpFoundation\Response;

class SteamImageController extends Controller
{
    public function __construct(private readonly SteamImageCache $images) {}

    public function user(User $user): Response
    {
        return $this->respond($user->avatar);
    }

    public function gameCover(SteamGame $game): Response
    {
        return $this->respond($game->steamCoverUrl());
    }

    public function gameLandscape(SteamGame $game): Response
    {
        return $this->respond($game->landscape_image);
    }

    public function gameIcon(SteamGame $game): Response
    {
        return $this->respond($game->image);
    }

    public function unlockedAchievement(Achievement $achievement): Response
    {
        return $this->respond($achievement->icon);
    }

    public function lockedAchievement(Achievement $achievement): Response
    {
        return $this->respond($achievement->icon_gray);
    }

    private function respond(?string $steamUrl): Response
    {
        try {
            $path = $this->images->path($steamUrl ?? '');
        } catch (HttpClientException) {
            return response()->noContent(Response::HTTP_BAD_GATEWAY)->header('Cache-Control', 'no-store');
        }

        if ($path === null) {
            return response()->noContent(Response::HTTP_NOT_FOUND)->header('Cache-Control', 'public, max-age=3600');
        }

        return response()->file($path, [
            'Cache-Control'          => 'public, max-age=2592000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
