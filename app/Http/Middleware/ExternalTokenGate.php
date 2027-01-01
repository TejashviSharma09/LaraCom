<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
final class ExternalTokenGate {
    public function handle(Request $r,Closure $next) {
        // The previous phases deliberately did not support delegated Passport routes.
        abort_unless(config('external_api.enabled') && $r->routeIs('passport.token'),404);
        $id=$r->getUser()??$r->input('client_id');
        abort_unless(is_string($id)&&in_array($id,config('external_api.client_ids',[]),true),401);
        abort_unless($r->input('grant_type')==='client_credentials' && $r->input('scope')==='catalog:read',400);
        return $next($r);
    }
}
