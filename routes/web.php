<?php

use App\Http\Controllers\EmailVerificationController;
use Illuminate\Support\Facades\Route;

Route::view('/login', 'layouts.app')->name('login');
Route::get('/reset-password/{token}', fn () => response()->view('layouts.app')
    ->header('Referrer-Policy', 'no-referrer'))->name('password.reset');
Route::view('/verify-email', 'layouts.app')->name('verification.notice');
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['auth:web', 'signed', 'throttle:6,1'])
    ->name('verification.verify');

// Explicit history routes for the SPA. Do not swallow unknown API or OAuth endpoints.
Route::view('/', 'layouts.app');
Route::view('/cart', 'layouts.app');
Route::view('/products/{id}', 'layouts.app')->whereNumber('id');
Route::view('/forgot-password', 'layouts.app');
Route::view('/account', 'layouts.app');
Route::view('/account/orders/{id}', 'layouts.app')->whereNumber('id');
Route::view('/checkout', 'layouts.app');
Route::get('/checkout/orders/{id}', fn () => response()->view('layouts.app')->header('Referrer-Policy', 'no-referrer'))->whereNumber('id');
Route::view('/admin/{section?}', 'layouts.app')->whereIn('section', ['catalog', 'inventory', 'orders', 'analytics', 'settings', 'access']);
Route::fallback(function (\Illuminate\Http\Request $request) {
    abort_if($request->is('api', 'api/*', 'oauth/*', 'sanctum/*') || $request->expectsJson(), 404);
    return response()->view('layouts.app', [], 404);
});
