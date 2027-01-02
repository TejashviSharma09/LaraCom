<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogTaxonomyController;
use App\Http\Controllers\VariantCatalogController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\AddressController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::apiResource('products', ProductController::class)->only(['index', 'show'])->middleware(\App\Http\Middleware\ResolveLocale::class);
    Route::get('settings/public',[\App\Http\Controllers\SettingsController::class,'publicOptions'])->middleware(\App\Http\Middleware\ResolveLocale::class);
    Route::get('attributes', [VariantCatalogController::class, 'attributes']);
    Route::get('brands', [CatalogTaxonomyController::class, 'brands']);
    Route::get('categories', [CatalogTaxonomyController::class, 'categories'])->middleware(\App\Http\Middleware\ResolveLocale::class);
    Route::post('webhooks/twilio/status',[\App\Http\Controllers\TwilioStatusController::class,'receive'])->middleware('throttle:120,1');
    Route::post('webhooks/payments/{gateway}', [\App\Http\Controllers\PaymentWebhookController::class, 'receive'])->middleware('throttle:120,1');
    Route::post('checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:checkout');

    // Temporary containment: old payment URLs cannot execute any payment operation.
    foreach (['stripe/intent', 'paypal/create', 'paypal/capture', 'razorpay/order', 'razorpay/verify'] as $path) {
        Route::post('payments/'.$path, [PaymentController::class, 'unavailable'])->middleware('throttle:checkout');
    }

    Route::middleware('web')->group(function (): void {
        Route::get('cart', [CartController::class, 'show']);
        Route::post('cart/merge', [CartController::class, 'merge'])->middleware('throttle:checkout');
        Route::put('cart/items/{variant}', [CartController::class, 'put'])->whereNumber('variant')->middleware('throttle:checkout');
        Route::delete('cart/items/{variant}', [CartController::class, 'remove'])->whereNumber('variant')->middleware('throttle:checkout');
        Route::post('cart/quote', [CartController::class, 'quote'])->middleware('throttle:checkout');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register')->name('register');
        Route::post('forgot-password', [PasswordResetController::class, 'send'])->middleware('throttle:password-reset');
        Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset');

        Route::get('auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])->middleware('throttle:oauth')->name('auth.social.redirect');
        Route::get('auth/{provider}/callback', [SocialAuthController::class, 'callback'])->middleware('throttle:oauth')->name('auth.social.callback');

        Route::middleware(['auth:sanctum', AuthenticateSession::class])->group(function (): void {
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('user', [UserController::class, 'userProfile'])->name('user.profile');
            Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:6,1');

            Route::middleware('verified')->group(function (): void {
                Route::middleware(\App\Http\Middleware\ResolveLocale::class)->group(function () {
                    Route::get('staff/settings',[\App\Http\Controllers\SettingsController::class,'index']);
                    Route::patch('staff/settings/{key}',[\App\Http\Controllers\SettingsController::class,'update'])->middleware('throttle:12,1');
                    Route::put('user/locale',[\App\Http\Controllers\SettingsController::class,'locale']);
                });
                Route::post('user/phone/challenge',[\App\Http\Controllers\PhoneVerificationController::class,'start'])->middleware('throttle:phone-otp');
                Route::post('user/phone/verify',[\App\Http\Controllers\PhoneVerificationController::class,'verify'])->middleware('throttle:10,1');
                Route::put('user/phone/whatsapp-preference',[\App\Http\Controllers\PhoneVerificationController::class,'preference'])->middleware('throttle:6,1');
                Route::put('user/info', [UserController::class, 'updateInfo'])->middleware('throttle:6,1')->name('user.update.info');
                Route::put('user/password', [UserController::class, 'updatePassword'])->middleware('throttle:6,1')->name('user.update.password');
                Route::get('user/orders', [OrderController::class, 'mine']);
                Route::get('user/social-accounts', [SocialAuthController::class, 'index']);
                Route::post('user/social-accounts/{provider}/link', [SocialAuthController::class, 'link'])->middleware('throttle:oauth');
                Route::delete('user/social-accounts/{socialAccount}', [SocialAuthController::class, 'unlink'])->middleware('throttle:6,1');

                Route::get('catalog/staff/products', [ProductController::class, 'staff'])->name('catalog.staff');
                Route::get('catalog/staff/products/{product}', [ProductController::class, 'staffDetail'])->name('catalog.staff.detail');
                Route::patch('catalog/products/{product}/status', [ProductController::class, 'transition'])->name('catalog.transition');
                Route::apiResource('addresses', AddressController::class)->except(['show']);
                Route::get('coupons', [CouponController::class, 'index']);
                Route::post('coupons', [CouponController::class, 'store']);
                Route::delete('coupons/{coupon}', [CouponController::class, 'archive']);
                Route::get('catalog/inventory/{variant}', [InventoryController::class, 'show']);
                Route::post('catalog/inventory/{variant}/adjust', [InventoryController::class, 'adjust'])->middleware('throttle:checkout');
                Route::post('attributes', [VariantCatalogController::class, 'storeAttribute']);
                Route::post('attributes/{attribute}/options', [VariantCatalogController::class, 'storeOption']);
                Route::post('catalog/products/{product}/variants', [VariantCatalogController::class, 'storeVariant']);
                Route::patch('catalog/products/{product}/variants/{variant}', [VariantCatalogController::class, 'updateVariant']);
                Route::put('catalog/products/{product}/translations/{locale}', [VariantCatalogController::class, 'translation']);
                Route::put('categories/{category}/translations/{locale}', [VariantCatalogController::class, 'categoryTranslation']);
                Route::post('catalog/products/{product}/media', [VariantCatalogController::class, 'uploadMedia']);
                Route::delete('catalog/products/{product}/media/{media}', [VariantCatalogController::class, 'deleteMedia']);
                Route::post('brands', [CatalogTaxonomyController::class, 'storeBrand']);
                Route::put('brands/{brand}', [CatalogTaxonomyController::class, 'updateBrand']);
                Route::delete('brands/{brand}', [CatalogTaxonomyController::class, 'archiveBrand']);
                Route::post('categories', [CatalogTaxonomyController::class, 'storeCategory']);
                Route::put('categories/{category}', [CatalogTaxonomyController::class, 'updateCategory']);
                Route::delete('categories/{category}', [CatalogTaxonomyController::class, 'archiveCategory']);
                Route::apiResource('products', ProductController::class)->except(['index', 'show']);
                Route::post('upload', [ImageController::class, 'upload'])->middleware('throttle:10,1')->name('upload');
                Route::apiResource('users', UserController::class);
                Route::apiResource('roles', RoleController::class);
                Route::apiResource('permissions', PermissionController::class)->only('index');
                Route::get('chart', [DashboardController::class, 'chart'])->name('dashboard.chart');
                Route::get('staff/analytics', \App\Http\Controllers\StaffAnalyticsController::class)->middleware('throttle:20,1');

                Route::post('staff/transfers/{kind}', [\App\Http\Controllers\CommerceTransferController::class, 'store'])->whereIn('kind',['import','export'])->middleware('throttle:6,1');
                Route::get('staff/transfers/{transfer}', [\App\Http\Controllers\CommerceTransferController::class, 'show'])->whereNumber('transfer');
                Route::get('staff/transfers/{transfer}/download', [\App\Http\Controllers\CommerceTransferController::class, 'download'])->whereNumber('transfer');
                Route::get('staff/transfers/{transfer}/errors', [\App\Http\Controllers\CommerceTransferController::class, 'errors'])->whereNumber('transfer');
                Route::post('staff/transfers/{transfer}/cancel', [\App\Http\Controllers\CommerceTransferController::class, 'cancel'])->whereNumber('transfer');
                Route::get('orders/export-csv', [OrderController::class, 'exportCsv'])->name('export.csv');
                Route::post('checkout/orders', [\App\Http\Controllers\AtomicCheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.orders');
                Route::post('checkout/orders/{order}/payment', [\App\Http\Controllers\SandboxPaymentController::class, 'initialize'])->whereNumber('order')->middleware('throttle:checkout');
                Route::post('checkout/orders/{order}/paypal/capture', [\App\Http\Controllers\SandboxPaymentController::class, 'capture'])->whereNumber('order')->middleware('throttle:checkout');
                Route::get('checkout/orders/{order}/payment', [\App\Http\Controllers\CommerceOperationsController::class, 'status'])->whereNumber('order')->middleware('throttle:checkout');
                Route::post('checkout/orders/{order}/cancel', [\App\Http\Controllers\CommerceOperationsController::class, 'cancel'])->whereNumber('order')->middleware('throttle:checkout');
                Route::post('staff/orders/{order}/refunds', [\App\Http\Controllers\CommerceOperationsController::class, 'refund'])->whereNumber('order')->middleware('throttle:checkout');
                Route::post('staff/orders/{order}/fulfill', [\App\Http\Controllers\CommerceOperationsController::class, 'fulfill'])->whereNumber('order')->middleware('throttle:checkout');
                Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:checkout')->name('orders.store');
                Route::apiResource('orders', OrderController::class)->only(['index', 'show']);
            });
        });
    });
});

Route::get('external/v1/catalog',[\App\Http\Controllers\ExternalCatalogController::class,'index'])->middleware(['throttle:60,1',\App\Http\Middleware\ExternalCatalogAuth::class]);
