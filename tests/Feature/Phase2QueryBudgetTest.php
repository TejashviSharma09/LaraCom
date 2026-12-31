<?php
namespace Tests\Feature;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase2QueryBudgetTest extends TestCase
{
    use RefreshDatabase;
    private function queries(callable $request):int
    {
        DB::flushQueryLog();DB::enableQueryLog();
        try {$request();return count(DB::getQueryLog());}
        finally {DB::disableQueryLog();DB::flushQueryLog();}
    }
    public function test_catalog_query_count_does_not_scale_with_results():void
    {
        Product::factory()->create();
        $small=$this->queries(fn()=>$this->getJson('/api/v1/products')->assertOk());
        Product::factory()->count(14)->create();
        $large=$this->queries(fn()=>$this->getJson('/api/v1/products')->assertOk()->assertJsonCount(15,'data'));
        $this->assertLessThanOrEqual($small+2,$large);
        $this->assertLessThanOrEqual(15,$large);
        $this->getJson('/api/v1/products?sort=unsupported')->assertUnprocessable();
    }
    public function test_owner_order_query_count_does_not_scale_with_results():void
    {
        $user=User::factory()->create();$user->markEmailAsVerified();
        $this->actingAs($user,'web');
        $one=Order::factory()->create(['user_id'=>$user->id]);
        $one->orderItems()->create(['product_title'=>'Fixture','price'=>'1.00','quantity'=>1]);
        $small=$this->queries(fn()=>$this->getJson('/api/v1/user/orders')->assertOk());
        foreach(Order::factory()->count(14)->create(['user_id'=>$user->id]) as $order) {
            $order->orderItems()->create(['product_title'=>'Fixture','price'=>'1.00','quantity'=>1]);
        }
        $large=$this->queries(fn()=>$this->getJson('/api/v1/user/orders')->assertOk()->assertJsonCount(15,'data'));
        $this->assertLessThanOrEqual($small+3,$large);
        $this->assertLessThanOrEqual(20,$large);
    }
}
