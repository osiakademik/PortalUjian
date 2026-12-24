<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        RateLimiter::for('participant-sync', function (Request $request) {
            return Limit::perMinute(600)->by($request->ip());
        });

        RateLimiter::for('participant-login', function (Request $request) {
            $username = strtolower((string) $request->input('username', ''));

            return Limit::perMinute(15)->by($username.'|'.$request->ip());
        });

        RateLimiter::for('exam-autosave', function (Request $request) {
            $key = (string) ($request->user('participant')?->id ?: $request->ip());

            return Limit::perMinute(120)->by($key);
        });
    }
}
