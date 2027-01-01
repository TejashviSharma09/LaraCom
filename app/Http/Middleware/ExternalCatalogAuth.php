<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\{Client,Token};
use League\OAuth2\Server\{ResourceServer,Exception\OAuthServerException};
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
final class ExternalCatalogAuth {
    public function handle(Request $r,Closure $next) {
        abort_unless(config('external_api.enabled'),404);
        abort_unless($r->bearerToken(),401);
        try { $psr=app(ResourceServer::class)->validateAuthenticatedRequest((new PsrHttpFactory)->createRequest($r)); }
        catch(OAuthServerException) { abort(401,'Invalid bearer token.'); }
        $id=$psr->getAttribute('oauth_client_id');$tokenId=$psr->getAttribute('oauth_access_token_id');
        abort_unless(is_string($id)&&in_array($id,config('external_api.client_ids',[]),true),403);
        $client=Client::find($id);$token=Token::find($tokenId);
        abort_unless($client && !$client->revoked && $client->hasGrantType('client_credentials') && $client->confidential()
            && $token && !$token->revoked && $token->user_id===null && (string)$token->client_id===$id && $token->expires_at?->isFuture()
            && in_array('catalog:read',$psr->getAttribute('oauth_scopes',[]),true)
            && in_array('catalog:read',$token->scopes??[],true),403);
        return $next($r);
    }
}
