<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RoleController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;

// Route::get('/user', function (Request $request) {
//     return $request->user();
// })->middleware('auth:sanctum');


// could have made UserController an api resource controller 
Route::name('api.')->group(function () {

    // User routes for api/v1/users endpoint 
    // Route::prefix('v1/users')->name('v1.users.')->group(function () {
    //     Route::get("/", [UserController::class, "index"])
    //     ->name("index");
        
    //     Route::get("/{id}", [UserController::class, "show"])
    //     ->name("show");
        
    //     Route::post("/", [UserController::class, "store"])
    //     ->name("store");

    //     Route::put("/{id}", [UserController::class, "update"])
    //     ->name("update");

    //     Route::delete("/{id}", [UserController::class, "destroy"])
    //     ->name("destroy");
    // });
    // Route::name("v1.")->group( function() {
    Route::prefix("v1")->name("v1.")->group(function() {

        Route::post("login", [AuthController::class, "login"])->name("login");
        Route::post("register", [AuthController::class, "register"])->name("register");

        Route::get('auth/{provider}/redirect', [AuthController::class, 'redirectToProvider']);
        Route::get('auth/{provider}/callback', [AuthController::class, 'handleProviderCallback']);

        Route::apiResource("products", ProductController::class)->only(["index", "show"]);
        
        Route::post("orders", [OrderController::class, "store"])->name("orders.store");

        Route::get('auth/{provider}/redirect', [AuthController::class, 'redirectToProvider'])
            ->name('auth.social.redirect');
        Route::get('auth/{provider}/callback', [AuthController::class, 'handleProviderCallback'])
            ->name('auth.social.callback');

        Route::prefix('payments')->group(function () {
            Route::post('stripe/intent', [PaymentController::class, 'createStripeIntent']);
            Route::post('paypal/create', [PaymentController::class, 'createPaypalOrder']);
            Route::post('paypal/capture', [PaymentController::class, 'capturePaypalOrder']);
            Route::post('razorpay/order', [PaymentController::class, 'createRazorpayOrder']);
            Route::post('razorpay/verify', [PaymentController::class, 'verifyRazorpaySignature']);
        });
        
        Route::middleware("auth:api")->group(function() {
            // Route::apiResource("products", ProductController::class);
            Route::apiResource("products", ProductController::class)->except(["index", "show"]);

            Route::post("logout", [AuthController::class, "logout"])->name("logout");
            
            Route::get("user", [UserController::class, "userProfile"])->name("user.profile");
            Route::put("user/info", [UserController::class, "updateInfo"])->name("user.update.info");
            Route::put("user/password", [UserController::class, "updatePassword"])->name("user.update.password");
            
            Route::post("upload", [ImageController::class,"upload"])->name("upload");
            
            Route::apiResource("users", UserController::class);
            Route::apiResource("roles", RoleController::class);

            Route::get("chart", [DashboardController::class,"chart"])->name("dashboard.chart");

            Route::get("orders/export-csv", [OrderController::class,"export_csv"])->name("export.csv");
            Route::apiResource("orders", OrderController::class)->only("index", "show", "store");
            
            Route::apiResource("permissions", PermissionController::class)->only("index");

        });
    
    });

});


