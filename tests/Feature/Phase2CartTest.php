<?php
namespace Tests\Feature;
use App\Actions\Catalog\DefaultVariant;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase2CartTest extends TestCase
{
    use RefreshDatabase;
    public function test_guest_reads_are_non_mutating_and_session_isolation():void
    {
        $variant=app(DefaultVariant::class)->ensure(Product::factory()->create(['price'=>'1.00']));
        $variant->inventory()->create(['on_hand'=>10,'reserved'=>0]);
        $this->getJson('/api/v1/cart')->assertOk()->assertJsonCount(0,'data.items');
        $this->assertDatabaseCount('carts',0);
        $this->withSession([\App\Actions\Cart\SessionCart::KEY=>Str::random(64)])->putJson('/api/v1/cart/items/'.$variant->id,['quantity'=>2])->assertOk();
        $this->withSession([\App\Actions\Cart\SessionCart::KEY=>Str::random(64)])->getJson('/api/v1/cart')->assertOk()->assertJsonCount(0,'data.items');
    }
    public function test_guest_cart_merges_once_and_quote_is_server_priced():void
    {
        $variant=app(DefaultVariant::class)->ensure(Product::factory()->create(['price'=>'19.99']));
        $variant->inventory()->create(['on_hand'=>10,'reserved'=>0]);
        $this->putJson('/api/v1/cart/items/'.$variant->id,['quantity'=>3])->assertOk();
        $user=User::factory()->create();$user->markEmailAsVerified();
        $this->actingAs($user,'web')->postJson('/api/v1/cart/merge')->assertOk()->assertJsonPath('data.items.0.quantity',3);
        $this->postJson('/api/v1/cart/merge')->assertOk()->assertJsonPath('data.items.0.quantity',3);
        $this->postJson('/api/v1/cart/quote',['shipping_method'=>'pickup'])->assertOk()->assertJsonPath('data.total_minor',5997)->assertJsonPath('data.payable',false);
        $this->assertDatabaseCount('cart_items',1);
        $this->assertDatabaseHas('carts',['user_id'=>$user->id]);
        $this->putJson('/api/v1/cart/items/'.$variant->id,['quantity'=>11])->assertUnprocessable();
    }
    public function test_address_is_owner_scoped_and_variant_order_snapshots():void
    {
        $variant=app(DefaultVariant::class)->ensure(Product::factory()->create(['price'=>'12.34']));
        $variant->inventory()->create(['on_hand'=>10,'reserved'=>0]);
        $user=User::factory()->create();$user->markEmailAsVerified();
        $other=User::factory()->create();$other->markEmailAsVerified();
        $data=['line1'=>'Test','city'=>'City','region'=>'CA','postal_code'=>'12345','country'=>'US'];
        $id=$this->actingAs($other,'web')->postJson('/api/v1/addresses',$data)->assertCreated()->json('id');
        $this->assertDatabaseHas('addresses',['id'=>$id,'user_id'=>$other->id]);
        // In-process feature requests reuse resolved guards; simulate a fresh client identity.
        $this->app['auth']->forgetGuards();
        $this->actingAs($user,'web')->putJson('/api/v1/addresses/'.$id,$data)->assertNotFound();
        $order=['items'=>[['variant_id'=>$variant->id,'quantity'=>2]],'checkout_key'=>(string)Str::uuid(),'first_name'=>'A','last_name'=>'B','address_id'=>$id];
        $this->postJson('/api/v1/orders',$order)->assertNotFound();
        $id=$this->postJson('/api/v1/addresses',$data)->assertCreated()->json('id');
        $order['address_id']=$id;
        $this->postJson('/api/v1/orders',$order)->assertCreated()->assertJsonPath('data.total_minor',2468);
        $this->assertDatabaseHas('order_items',['variant_id'=>$variant->id,'sku_snapshot'=>$variant->sku,'unit_price_minor'=>1234]);
        $this->deleteJson('/api/v1/addresses/'.$id)->assertNoContent();
        $this->assertDatabaseHas('orders',['shipping_address'=>'Test, City, CA, 12345, US']);
    }
    public function test_coupon_is_advisory_and_not_redeemed():void
    {
        $variant=app(DefaultVariant::class)->ensure(Product::factory()->create(['price'=>'10.00']));
        $variant->inventory()->create(['on_hand'=>10,'reserved'=>0]);
        $admin=User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);$admin->markEmailAsVerified();
        $this->actingAs($admin,'web')->postJson('/api/v1/coupons',['code'=>'TEN','kind'=>'percent','value'=>1000,'starts_at'=>now()->subDay()->toIso8601String(),'ends_at'=>now()->addDay()->toIso8601String()])->assertCreated();
        $this->putJson('/api/v1/cart/items/'.$variant->id,['quantity'=>2])->assertOk();
        config(['checkout.phase2_test_rules'=>true]);
        $this->postJson('/api/v1/cart/quote',['coupon'=>'TEN','shipping_method'=>'test_shipping'])->assertOk()->assertJsonPath('data.discount_minor',200)->assertJsonPath('data.tax_minor',90)->assertJsonPath('data.total_minor',2390);
        $this->assertDatabaseHas('coupons',['code'=>'TEN','redeemed_count'=>0]);
    }
}
