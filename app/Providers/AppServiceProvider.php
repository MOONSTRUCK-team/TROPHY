<?php

namespace App\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('production')) {
            $publicUrl = rtrim((string) config('app.url'), '/');
            URL::forceRootUrl($publicUrl);
            URL::forceScheme(parse_url($publicUrl, PHP_URL_SCHEME));
        }
        if ($this->app->runningInConsole()) {
            DevCommands::artisan('queue:listen database --queue=account-mail,default --tries=3 --timeout=60', 'queue');
        }
        Event::listen(Login::class, function ($event) {
            if (request()->hasSession()) {
                request()->session()->put('credential_version', (int) $event->user->credential_version);
            }
        });
    }
}
