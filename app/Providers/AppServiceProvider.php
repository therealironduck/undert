<?php

declare(strict_types=1);

namespace App\Providers;

use App\Steam\SteamProvider;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::unguard();
        $this->configureDefaults();

        Event::listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('steam', SteamProvider::class);
        });

        RateLimiter::for('steam-achievements', fn (): Limit => Limit::perMinute(30)->by('steam'));
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );
    }
}
