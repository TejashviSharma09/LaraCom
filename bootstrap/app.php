<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Exceptions\CheckoutConflict;
use App\Exceptions\InvalidCart;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\ProductionTelemetry::class);
        // First-party API routes explicitly use the web middleware group.
        $middleware->redirectGuestsTo('/login');
        $middleware->trustHosts(
            at: fn () => ['^'.preg_quote(parse_url(config('app.url'), PHP_URL_HOST) ?: 'localhost', '/').'$'],
            subdomains: false
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (InvalidCart $e) => response()->json(['message' => $e->getMessage()], 422));
        $exceptions->render(fn (CheckoutConflict $e) => response()->json(['message' => $e->getMessage()], 409));
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e) {
            // if ($request->is('admin/*')) {
            //     return true;
            // }
            return $request->is('api/*') || $request->expectsJson();

            // return response([
            //     "error" => $e->getMessage()
            // ], $e->getCode() ? $e->getCode() : 400); 

        });
    })->create();
