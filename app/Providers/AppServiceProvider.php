<?php

namespace App\Providers;

use App\Contracts\CartPricing;
use App\Domain\Events\{InventoryLow, OrderPaid, OrderShipped, UserRegistered};
use App\Domain\Listeners\{RecordDomainAudit, RecordOrderInvoice, RecordReceiptIntent, RecordShipmentIntent, RecordStockAlert};
use App\Models\{Product, ProductVariant};
use App\Observers\CatalogObserver;
use Illuminate\Support\Facades\Event;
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
        $this->app->bind(\App\Contracts\PhoneTransport::class, \App\Services\Notifications\TwilioTransport::class);
        $this->app->bind(\App\Contracts\StoreSettings::class, \App\Services\Settings\DatabaseStoreSettings::class);
        $this->app->bind(\App\Contracts\CartEstimateRules::class, \App\Services\ConfiguredCartEstimateRules::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

        // Explicit registration: these listeners live outside Laravel's default app/Listeners discovery.
        Event::listen(OrderPaid::class, RecordOrderInvoice::class);
        Event::listen(OrderPaid::class, RecordReceiptIntent::class);
        Event::listen(OrderShipped::class, RecordShipmentIntent::class);
        Event::listen(InventoryLow::class, RecordStockAlert::class);
        foreach ([OrderPaid::class, OrderShipped::class, InventoryLow::class, UserRegistered::class] as $event) {
            Event::listen($event, RecordDomainAudit::class);
        }
        foreach ([Product::class, ProductVariant::class, \App\Models\Inventory::class,
            \App\Models\Brand::class, \App\Models\Category::class, \App\Models\CategoryTranslation::class,
            \App\Models\ProductTranslation::class, \App\Models\ProductMedia::class,
            \App\Models\AttributeOption::class, \App\Models\CatalogAttribute::class] as $model) {
            $model::observe(CatalogObserver::class);
        }

        // Horizon's default local bypass is deliberately replaced for every environment.
        Gate::define('viewHorizon', fn (?User $user): bool => $user !== null && $user->hasVerifiedEmail() && $user->isAdministrator());
        \Laravel\Horizon\Horizon::auth(fn ($request): bool =>
            config('horizon.enabled') && Gate::forUser($request->user('web'))->allows('viewHorizon'));

        if (app()->environment(['staging', 'production'])) { Passport::loadKeysFrom(storage_path('keys')); }
        Passport::tokensCan(['catalog:read'=>'Read the published external catalog']);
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

        RateLimiter::for('phone-otp', fn (Request $request) => [
            Limit::perHour(20)->by('otp-ip:'.$request->ip()),
            Limit::perHour(5)->by('otp-user:'.$request->user()?->id),
            Limit::perHour(5)->by('otp-recipient:'.hash_hmac('sha256',is_string($request->input('phone'))?$request->input('phone'):'invalid',(string)config('app.key'))),
        ]);
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(15)->by('checkout:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('oauth', fn (Request $request) => Limit::perMinute(15)->by('oauth:'.$request->ip()));

        Gate::define('access-admin', fn (User $user): bool => $user->canAccessAdmin());
        Gate::define('view-revenue', fn (User $user): bool => $user->hasAccess(\App\Enums\PermissionName::ViewOrders));
        // Resource policies are discovered automatically under App\Policies.
    }
}
