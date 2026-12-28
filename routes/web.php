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

// Catch all non-API routes and send them to the React SPA.
Route::get('/{any}', fn () => view('layouts.app'))->where('any', '^(?!api).*$');
