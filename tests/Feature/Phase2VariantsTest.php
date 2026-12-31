<?php
namespace Tests\Feature;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2VariantsTest extends TestCase
{
    use RefreshDatabase;
    public function test_default_backfill_is_idempotent_and_does_not_modify_product(): void
    {
        $product = Product::factory()->create(['price'=>'12.34']);
        $original = $product->fresh()->getAttributes();
        $this->artisan('laracom:backfill-default-variants')->assertSuccessful();
        $this->assertDatabaseCount('product_variants',0);
        $this->artisan('laracom:backfill-default-variants',['--apply'=>true,'--confirm'=>true])->assertSuccessful();
        $this->artisan('laracom:backfill-default-variants',['--apply'=>true,'--confirm'=>true])->assertSuccessful();
        $this->assertDatabaseCount('product_variants',1);
        $this->assertDatabaseHas('product_variants',['product_id'=>$product->id,'sku'=>'LEGACY-P'.$product->id,'price_minor'=>1234]);
        $this->assertSame($original,$product->fresh()->getAttributes());
    }
    public function test_variant_combination_and_translation_are_scoped(): void
    {
        $user=User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);
        $user->markEmailAsVerified();
        $this->actingAs($user,'web');
        $product=Product::factory()->create();
        $attribute=$this->postJson('/api/v1/attributes',['code'=>'color','name'=>'Color'])->assertCreated()->json('id');
        $option=$this->postJson("/api/v1/attributes/$attribute/options",['code'=>'red','name'=>'Red'])->assertCreated()->json('id');
        $other=$this->postJson("/api/v1/attributes/$attribute/options",['code'=>'blue','name'=>'Blue'])->assertCreated()->json('id');
        $route='/api/v1/catalog/products/'.$product->id.'/variants';
        $this->postJson($route,['sku'=>'RED','price_minor'=>1234,'option_ids'=>[$option,$other]])->assertUnprocessable();
        $this->postJson($route,['sku'=>'RED','price_minor'=>1234,'option_ids'=>[$option]])->assertCreated();
        $this->postJson($route,['sku'=>'RED-2','price_minor'=>1234,'option_ids'=>[$option]])->assertUnprocessable();
        $this->putJson('/api/v1/catalog/products/'.$product->id.'/translations/fr',['name'=>'Rouge'])->assertCreated();
        $this->putJson('/api/v1/catalog/products/'.$product->id.'/translations/fr',['name'=>'Rouge'])->assertOk();
        $this->assertDatabaseCount('product_translations',1);
        $this->getJson('/api/v1/products/'.$product->id.'?locale=fr')->assertOk()->assertJsonPath('data.title','Rouge');
        $this->getJson('/api/v1/products/'.$product->id.'?locale=hi')->assertOk()->assertJsonPath('data.title',$product->title);
    }
}
