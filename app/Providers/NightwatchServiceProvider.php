<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Nightwatch\Facades\Nightwatch;
use Laravel\Nightwatch\Records\Exception;
use Laravel\Nightwatch\Records\OutgoingRequest;
use Laravel\Nightwatch\Records\Request;

class NightwatchServiceProvider extends ServiceProvider
{
    private const array IP_HEADERS = [
        'cf-connecting-ip',
        'client-ip',
        'forwarded',
        'true-client-ip',
        'x-client-ip',
        'x-cluster-client-ip',
        'x-forwarded-for',
        'x-real-ip',
    ];

    public function boot(): void
    {
        Nightwatch::redactOutgoingRequests(function (OutgoingRequest $request): void {
            $request->url = $this->withoutQuery($request->url);
        });

        Nightwatch::redactRequests(function (Request $request): void {
            $request->url = $this->withoutQuery($request->url);
            $request->ip = '';

            foreach (self::IP_HEADERS as $header) {
                $request->headers->remove($header);
            }

            if ($request->headers->has('referer')) {
                $request->headers->set('referer', $this->withoutQuery((string) $request->headers->get('referer')));
            }
        });

        Nightwatch::redactExceptions(function (Exception $exception): void {
            $exception->message = preg_replace('/(?<!\d)7656119\d{10}(?!\d)/', '[steam-id]', $exception->message) ?? '';
        });
    }

    private function withoutQuery(string $url): string
    {
        return explode('?', $url, 2)[0];
    }
}
