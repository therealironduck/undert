<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Laravel\Nightwatch\Http\Middleware\Sample;
use SocialiteProviders\Steam\OpenIDValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: fn () => Route::middleware([Sample::never(), 'signed:relative', SubstituteBindings::class])
            ->group(__DIR__.'/../routes/images.php'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Steam callback URLs work only once, so a reload or a link preview of one is not an application error.
        $exceptions->report(function (OpenIDValidationException $exception): void {
            Log::warning('Steam sign-in rejected.', ['reason' => $exception->getMessage()]);
        })->stop();

        $exceptions->render(
            fn (OpenIDValidationException $exception) => redirect()
                ->route(Auth::check() ? 'profile.edit' : 'login')
                ->with('error', 'Steam could not confirm your sign-in. Please try again.'),
        );
    })->create();
