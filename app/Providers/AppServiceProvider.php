<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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

            return Limit::perMinute(10)->by($username.'|'.$request->ip());
        });

        RateLimiter::for('admin-login', function (Request $request) {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute(5)->by($email.'|'.$request->ip())
                ->response(function (Request $request, array $headers) {
                    return response('Terlalu banyak percobaan login. Silakan coba lagi dalam 1 menit.', 429, $headers);
                });
        });

        RateLimiter::for('exam-autosave', function (Request $request) {
            $key = (string) ($request->user('participant')?->id ?: $request->ip());

            return Limit::perMinute(120)->by($key);
        });

        RateLimiter::for('exam-ping', function (Request $request) {
            $key = (string) ($request->user('participant')?->id ?: $request->ip());

            return Limit::perMinute(12)->by($key);
        });

        RateLimiter::for('exam-submit', function (Request $request) {
            $key = (string) ($request->user('participant')?->id ?: $request->ip());

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('monitoring-data', function (Request $request) {
            $key = (string) ($request->user('web')?->id ?: $request->ip());

            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('dashboard-data', function (Request $request) {
            $key = (string) ($request->user('web')?->id ?: $request->ip());

            return Limit::perMinute(20)->by($key);
        });

        Gate::policy(User::class, UserPolicy::class);

        Gate::define('manage-exams', fn (User $user): bool => $user->isAdmin());
        Gate::define('view-audit-logs', fn (User $user): bool => $user->isAdmin());
        Gate::define('reset-participant-session', fn (User $user): bool => $user->isAdmin());
        Gate::define('force-finish-session', fn (User $user): bool => $user->isAdmin());
        Gate::define('export-results', fn (User $user): bool => $user->hasRole(User::ROLE_ADMIN, User::ROLE_PANITIA));
    }
}
