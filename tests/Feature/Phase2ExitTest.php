<?php
namespace Tests\Feature;

use App\Actions\Catalog\DefaultVariant;
use App\Actions\Inventory\AdjustInventory;
use App\Actions\Inventory\ReservationService;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase2ExitTest extends TestCase
{
    use RefreshDatabase;
    public function test_hold_and_release_are_atomic_and_repeated_release_is_safe():void
    {
        $product=Product::factory()->create(['price'=>'2.00']);
        $variant=app(DefaultVariant::class)->ensure($product);
        $admin=User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);$admin->markEmailAsVerified();
        app(AdjustInventory::class)($admin,$variant,(string)Str::uuid(),5,'opening','fixture');
        $this->actingAs($admin,'web')->postJson('/api/v1/orders',['items'=>[['variant_id'=>$variant->id,'quantity'=>2]],'checkout_key'=>(string)Str::uuid(),'first_name'=>'A','last_name'=>'B','shipping_address'=>'example'])->assertCreated();
        $order=Order::where('status','pending_payment')->firstOrFail();
        $service=app(ReservationService::class);
        $reservation=$service->hold($order,$variant->id,2);
        $this->assertSame($reservation->id,$service->hold($order,$variant->id,2)->id);
        $this->assertDatabaseHas('inventories',['variant_id'=>$variant->id,'reserved'=>2,'on_hand'=>5]);
        $service->release($reservation);
        $service->release($reservation);
        $this->assertDatabaseHas('inventories',['variant_id'=>$variant->id,'reserved'=>0,'on_hand'=>5]);
        $this->assertDatabaseCount('inventory_movements',3);
        $this->assertDatabaseHas('orders',['id'=>$order->id,'status'=>'pending_payment']);
    }
    public function test_exit_report_flags_unreviewed_legacy_and_accepts_empty_schema():void
    {
        $this->artisan('laracom:phase2-exit',['--confirm-snapshot'=>true])->assertSuccessful();
        Product::factory()->create();
        $this->artisan('laracom:phase2-exit',['--confirm-snapshot'=>true])->assertFailed();
    }
}
