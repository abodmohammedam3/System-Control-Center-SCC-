<?php

namespace App\Providers;

use App\Modules\IAM\Services\PermissionRegistrar;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        PermissionRegistrar::register();

        RateLimiter::for('login', function (Request $request) {
            $identity = (string) $request->input('email', 'guest').'|'.(string) $request->ip();

            return [
                Limit::perMinute(10)->by($identity),
            ];
        });
    }
}
