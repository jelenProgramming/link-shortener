<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Render ends https at its proxy, so the request reaches php as plain http.
        // without this short_url would come out as http://
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
