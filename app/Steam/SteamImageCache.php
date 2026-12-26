<?php

declare(strict_types=1);

namespace App\Steam;

use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Keeps copies of Steam's images, so that visitors never have to contact Steam's servers.
 */
class SteamImageCache
{
    private const string DIRECTORY = 'steam-images';

    private const int DAYS_TO_KEEP = 30;

    private const array IMAGE_TYPES = ['image/gif', 'image/jpeg', 'image/png', 'image/webp'];

    /**
     * Returns the absolute path of the local copy, or null when Steam does not have the image.
     *
     * @throws HttpClientException
     */
    public function path(string $url): ?string
    {
        if (! $this->isSteamUrl($url)) {
            return null;
        }

        $file = $this->file($url);

        if ($this->disk()->exists($file)) {
            return $this->disk()->path($file);
        }

        $missingKey = 'steam-image-missing:'.basename($file);

        if (Cache::has($missingKey)) {
            return null;
        }

        $response = Http::connectTimeout(3)->timeout(10)->withoutRedirecting()->get($url);

        if (in_array($response->status(), [403, 404], true)) {
            Cache::put($missingKey, true, now()->addDay());

            return null;
        }

        $image = $response->throw()->body();

        if (! $response->successful() || ! in_array(new finfo(FILEINFO_MIME_TYPE)->buffer($image), self::IMAGE_TYPES, true)) {
            throw new HttpClientException('Steam did not return an image.');
        }

        // Moving the finished file into place keeps parallel requests from reading half an image.
        $temporaryFile = $file.'.'.Str::random(8);
        $this->disk()->put($temporaryFile, $image);
        $this->disk()->move($temporaryFile, $file);

        return $this->disk()->path($file);
    }

    public function forget(string $url): void
    {
        $this->disk()->delete($this->file($url));
    }

    public function prune(): void
    {
        $expiredBefore = now()->subDays(self::DAYS_TO_KEEP)->getTimestamp();

        foreach ($this->disk()->files(self::DIRECTORY) as $file) {
            if ($this->disk()->lastModified($file) < $expiredBefore) {
                $this->disk()->delete($file);
            }
        }
    }

    private function isSteamUrl(string $url): bool
    {
        return preg_match('~^https://(?:[a-z0-9-]+\.)*(?:steamstatic\.com|steampowered\.com|steamcdn-a\.akamaihd\.net)/~', $url) === 1;
    }

    private function file(string $url): string
    {
        return self::DIRECTORY.'/'.hash('sha256', $url);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
