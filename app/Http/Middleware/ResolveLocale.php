<?php
namespace App\Http\Middleware;
use App\Contracts\StoreSettings;
use Closure;
use Illuminate\Http\Request;
final class ResolveLocale {
    public function handle(Request $request,Closure $next) {
        $allowed=['en','hi','fr'];$previous=app()->getLocale();
        $explicit=$request->query('locale')??$request->header('X-Locale');
        $preferred=$request->hasSession()?$request->user('web')?->locale:null;
        $locale=in_array($explicit,$allowed,true)?$explicit:(in_array($preferred,$allowed,true)?$preferred:null);
        $locale??=$request->getPreferredLanguage($allowed);
        // Only query the runtime setting if no language was requested.
        if (!$request->header('Accept-Language') && !$explicit && !$preferred) { $locale=app(StoreSettings::class)->get('store.locale'); }
        app()->setLocale(in_array($locale,$allowed,true)?$locale:'en');
        try { return $next($request); } finally { app()->setLocale($previous); }
    }
}
