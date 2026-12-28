<?php

namespace App\Providers;

use App\Models\User;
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
        //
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

        \Gate::before(function (?User $user, string $ability) {
            if ($user?->role?->name === 'Admin') {
                return true;
            }
            return null; // Fall through to specific Gate::define rules
        });
        
        \Gate::define("view", function(?User $user, $arguments){
            if (!$user) {
                return false;
            }
            // return true;

            // \Log::debug('Checking permission', [
            //     'arguments' => $arguments,
            //     'permission' => "view_{$arguments}",
            //     'permissions' => $user->permissions()->all(),
            //     'result' => $user->permissions()->contains("view_{$arguments}"),
            // ]);
            
            return $user->hasAccess("view_{$arguments}") || $user->hasAccess("edit_{$arguments}");
        });

        \Gate::define("edit", function(User $user, $arguments){
            return $user->hasAccess("edit_{$arguments}");
        });
    }
}
