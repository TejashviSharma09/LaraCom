<?php

namespace App\Providers;

use App\Models\User;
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

        \Gate::before(function (?User $user, string $ability) {
            $user = $user ?: auth('api')->user();
            if ($user && ((int) $user->role_id === 1 || strtolower($user->role?->name ?? '') === 'admin')) {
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
