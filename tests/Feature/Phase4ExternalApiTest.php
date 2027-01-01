<?php
namespace Tests\Feature;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\{ClientRepository,Token};
use Tests\TestCase;
class Phase4ExternalApiTest extends TestCase {
    use RefreshDatabase;
    public function test_real_machine_token_scope_revocation_and_allowlist(): void {
        $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key,$private);$public=openssl_pkey_get_details($key)['key'];
        config(['passport.private_key'=>$private,'passport.public_key'=>$public,'external_api.enabled'=>true]);
        $client=app(ClientRepository::class)->createClientCredentialsGrantClient('Integration fixture');
        $secret=$client->plainSecret;
        config(['external_api.client_ids'=>[$client->id]]);
        $this->getJson('/api/external/v1/catalog')->assertUnauthorized();
        $this->postJson('/oauth/token',['grant_type'=>'password','client_id'=>$client->id,'client_secret'=>$secret,'scope'=>'catalog:read'])->assertStatus(400);
        $this->postJson('/oauth/token',['grant_type'=>'client_credentials','client_id'=>$client->id,'client_secret'=>$secret,'scope'=>'wrong'])->assertStatus(400);
        $response=$this->postJson('/oauth/token',['grant_type'=>'client_credentials','client_id'=>$client->id,'client_secret'=>$secret,'scope'=>'catalog:read'])->assertOk();
        $bearer=$response->json('access_token');$this->assertNotEmpty($bearer);
        $p=Product::factory()->create();$p->forceFill(['status'=>'published'])->save();
        Product::factory()->create()->forceFill(['status'=>'draft'])->save();
        $this->withToken($bearer)->getJson('/api/external/v1/catalog')->assertOk()->assertJsonPath('total',1);
        config(['external_api.client_ids'=>[]]);$this->withToken($bearer)->getJson('/api/external/v1/catalog')->assertForbidden();
        config(['external_api.client_ids'=>[$client->id]]);
        Token::where('client_id',$client->id)->update(['revoked'=>true]);
        $this->withToken($bearer)->getJson('/api/external/v1/catalog')->assertUnauthorized();
    }
    public function test_disabled_external_api_rejects_without_keys(): void {
        config(['external_api.enabled'=>false,'passport.private_key'=>null,'passport.public_key'=>null]);
        $this->getJson('/api/external/v1/catalog')->assertNotFound();
        $this->postJson('/oauth/token',['grant_type'=>'client_credentials','scope'=>'catalog:read'])->assertNotFound();
    }
}
