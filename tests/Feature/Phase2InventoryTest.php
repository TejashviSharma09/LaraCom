<?php
namespace Tests\Feature;
use App\Actions\Catalog\DefaultVariant;
use App\Actions\Inventory\AdjustInventory;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase2InventoryTest extends TestCase
{
    use RefreshDatabase;
    public function test_opening_adjustment_idempotency_and_rollback(): void
    {
        $product=Product::factory()->create(['price'=>'1.00']);
        $variant=app(DefaultVariant::class)->ensure($product);
        $user=User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);
        $user->markEmailAsVerified();
        $this->actingAs($user,'web');
        $url='/api/v1/catalog/inventory/'.$variant->id.'/adjust';
        $key=(string)Str::uuid();
        $data=['operation_key'=>$key,'delta'=>10,'reason'=>'opening'];
        $this->postJson($url,$data)->assertOk()->assertJsonPath('data.available',10);
        $this->postJson($url,$data)->assertOk()->assertJsonPath('data.available',10);
        $this->postJson($url,['operation_key'=>$key,'delta'=>11,'reason'=>'opening'])->assertUnprocessable();
        $this->postJson($url,['operation_key'=>(string)Str::uuid(),'delta'=>-11,'reason'=>'correction','note'=>'count'])->assertUnprocessable();
        $this->assertDatabaseCount('inventory_movements',1);
        $this->assertDatabaseHas('inventories',['variant_id'=>$variant->id,'on_hand'=>10,'reserved'=>0]);
        $this->postJson($url,['operation_key'=>(string)Str::uuid(),'delta'=>-2,'reason'=>'correction','note'=>'count'])->assertOk()->assertJsonPath('data.available',8);
        $this->assertSame(8,(int)$variant->inventory()->firstOrFail()->movements()->sum('on_hand_delta'));
    }

    public function test_unprivileged_inventory_write_denied(): void
    {
        $variant=app(DefaultVariant::class)->ensure(Product::factory()->create());
        $user=User::factory()->create();$user->markEmailAsVerified();
        $this->actingAs($user,'web')->postJson('/api/v1/catalog/inventory/'.$variant->id.'/adjust',[])->assertForbidden();
        $this->assertDatabaseCount('inventories',0);
    }
}
