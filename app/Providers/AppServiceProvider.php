<?php

namespace App\Providers;

use App\Contracts\CartPricing;
use App\Models\User;
use App\Services\DatabaseCartPricing;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(CartPricing::class, DatabaseCartPricing::class);
        $this->app->bind(\App\Contracts\CartEstimateRules::class, \App\Services\ConfiguredCartEstimateRules::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

        Passport::tokensExpireIn(now()->addMinutes(30));
        Passport::refreshTokensExpireIn(now()->addDays(30));
        Passport::personalAccessTokensExpireIn(now()->addDays(30));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(30)->by('login-ip:'.$request->ip()),
            Limit::perMinute(5)->by('login-email:'.hash('sha256', Str::lower(is_string($request->input('email')) ? $request->input('email') : '')).'|'.$request->ip()),
        ]);
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by('register:'.$request->ip()));
        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute(10)->by('reset-ip:'.$request->ip()),
            Limit::perMinute(3)->by('reset-email:'.hash('sha256', Str::lower(is_string($request->input('email')) ? $request->input('email') : '')).'|'.$request->ip()),
        ]);

        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(15)->by('checkout:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('oauth', fn (Request $request) => Limit::perMinute(15)->by('oauth:'.$request->ip()));

        Gate::define('access-admin', fn (User $user): bool => $user->canAccessAdmin());
        Gate::define('view-revenue', fn (User $user): bool => $user->hasAccess(\App\Enums\PermissionName::ViewOrders));
        // Resource policies are discovered automatically under App\Policies.
    }
}
