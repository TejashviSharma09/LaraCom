<?php

use Illuminate\Support\Facades\Route;

// Catch all non-API routes and send them to the React SPA
Route::get('/{any}', function () {
    return view('layouts.app');
})->where('any', '^(?!api).*$');