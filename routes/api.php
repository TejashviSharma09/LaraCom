<?php

use App\Http\Controllers\AuthController;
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
    Route::apiResource('products', ProductController::class)->only(['index', 'show']);
    Route::post('checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:checkout');

    // Temporary containment: old payment URLs cannot execute any payment operation.
    foreach (['stripe/intent', 'paypal/create', 'paypal/capture', 'razorpay/order', 'razorpay/verify'] as $path) {
        Route::post('payments/'.$path, [PaymentController::class, 'unavailable'])->middleware('throttle:checkout');
    }

    Route::middleware('web')->group(function (): void {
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
                Route::put('user/info', [UserController::class, 'updateInfo'])->middleware('throttle:6,1')->name('user.update.info');
                Route::put('user/password', [UserController::class, 'updatePassword'])->middleware('throttle:6,1')->name('user.update.password');
                Route::get('user/orders', [OrderController::class, 'mine']);
                Route::get('user/social-accounts', [SocialAuthController::class, 'index']);
                Route::post('user/social-accounts/{provider}/link', [SocialAuthController::class, 'link'])->middleware('throttle:oauth');
                Route::delete('user/social-accounts/{socialAccount}', [SocialAuthController::class, 'unlink'])->middleware('throttle:6,1');

                Route::apiResource('products', ProductController::class)->except(['index', 'show']);
                Route::post('upload', [ImageController::class, 'upload'])->middleware('throttle:10,1')->name('upload');
                Route::apiResource('users', UserController::class);
                Route::apiResource('roles', RoleController::class);
                Route::apiResource('permissions', PermissionController::class)->only('index');
                Route::get('chart', [DashboardController::class, 'chart'])->name('dashboard.chart');

                Route::get('orders/export-csv', [OrderController::class, 'exportCsv'])->name('export.csv');
                Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:checkout')->name('orders.store');
                Route::apiResource('orders', OrderController::class)->only(['index', 'show']);
            });
        });
    });
});
