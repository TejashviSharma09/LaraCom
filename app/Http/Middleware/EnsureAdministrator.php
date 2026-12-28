<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAdministrator
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            $request->user()?->role?->name === 'Admin',
            403
        );

        return $next($request);
    }
}
