<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Support\Facades\URL;

trait HasSteamImages
{
    /**
     * Links to our own copy of a Steam image. The version changes with Steam's URL, so browsers never keep an outdated image.
     */
    private function steamImageUrl(string $routeName, ?string $steamUrl): ?string
    {
        if (blank($steamUrl)) {
            return null;
        }

        return URL::signedRoute($routeName, [$this, 'v' => hash('xxh32', $steamUrl)], absolute: false);
    }
}
