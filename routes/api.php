<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureAdministrator;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::apiResource('products', ProductController::class)->only(['index', 'show']);

    // Existing checkout implementation is out of scope for Task 2.
    Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
    Route::prefix('payments')->group(function (): void {
        Route::post('stripe/intent', [PaymentController::class, 'createStripeIntent']);
        Route::post('paypal/create', [PaymentController::class, 'createPaypalOrder']);
        Route::post('paypal/capture', [PaymentController::class, 'capturePaypalOrder']);
        Route::post('razorpay/order', [PaymentController::class, 'createRazorpayOrder']);
        Route::post('razorpay/verify', [PaymentController::class, 'verifyRazorpaySignature']);
    });

    Route::get('auth/{provider}/redirect', [AuthController::class, 'socialUnavailable'])->name('auth.social.redirect');
    Route::get('auth/{provider}/callback', [AuthController::class, 'socialUnavailable'])->name('auth.social.callback');

    // Explicit web middleware: session and CSRF are mandatory for these first-party routes,
    // irrespective of whether a client sends an Origin/Referer header.
    Route::middleware('web')->group(function (): void {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register')->name('register');
        Route::post('forgot-password', [PasswordResetController::class, 'send'])->middleware('throttle:password-reset');
        Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset');

        Route::middleware(['auth:sanctum', \Laravel\Sanctum\Http\Middleware\AuthenticateSession::class])->group(function (): void {
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('user', [UserController::class, 'userProfile'])->name('user.profile');
            Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])
                ->middleware('throttle:6,1');

            Route::middleware('verified')->group(function (): void {
                Route::put('user/info', [UserController::class, 'updateInfo'])->middleware('throttle:6,1')->name('user.update.info');
                Route::put('user/password', [UserController::class, 'updatePassword'])->middleware('throttle:6,1')->name('user.update.password');

                Route::apiResource('products', ProductController::class)->except(['index', 'show']);
                Route::post('upload', [ImageController::class, 'upload'])->name('upload');
                Route::apiResource('users', UserController::class)->only(['index', 'show']);
                Route::apiResource('roles', RoleController::class)->only(['index', 'show']);

                // Temporary privilege boundary until fine-grained RBAC policies in Task 3.
                Route::middleware(EnsureAdministrator::class)->group(function (): void {
                    Route::apiResource('users', UserController::class)->only(['store', 'update', 'destroy']);
                    Route::apiResource('roles', RoleController::class)->only(['store', 'update', 'destroy']);
                    Route::apiResource('permissions', PermissionController::class)->only(['index']);
                });

                Route::get('chart', [DashboardController::class, 'chart'])->name('dashboard.chart');
                Route::get('orders/export-csv', [OrderController::class, 'export_csv'])->name('export.csv');
                Route::apiResource('orders', OrderController::class)->only(['index', 'show']);
            });
        });
    });
});
