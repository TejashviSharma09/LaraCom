<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ProductionTelemetry
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('operations.telemetry_enabled')) {
            return $next($request);
        }

        $start = hrtime(true);
        // Generate locally; do not trust arbitrary client-supplied IDs.
        $id = (string) Str::uuid();
        $request->attributes->set('request_id', $id);
        $status = 500;
        try {
            $response = $next($request);
            $status = $response->getStatusCode();
            $response->headers->set('X-Request-ID', $id);

            return $response;
        } catch (Throwable $e) {
            $status = $e instanceof HttpExceptionInterface
                ? $e->getStatusCode() : 500;
            throw $e;
        } finally {
            // Fixed fields only: no raw URI, input, user, IP, query string, headers or exception text.
            try {
                Log::channel('telemetry')->info('http_request', [
                    'request_id' => $id,
                    'method' => $request->method(),
                    'route' => $request->route()?->uri() ?? 'unmatched',
                    'status' => $status,
                    'duration_ms' => round((hrtime(true) - $start) / 1e6, 2),
                ]);
            } catch (Throwable) {
                // Do not turn a committed business operation into an apparent client failure.
            }
        }
    }
}
