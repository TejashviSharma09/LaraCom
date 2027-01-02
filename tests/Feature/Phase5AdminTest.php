<?php

namespace Tests\Feature;

use App\Models\{Order, Product, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase5AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_analytics_counts_refunds_once_and_separates_sandbox(): void
    {
        $customer = User::factory()->create(['role_id'=>Role::customer()->id]);
        $customer->markEmailAsVerified();
        $admin = User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);
        $admin->markEmailAsVerified();
        $day = '2026-12-30';
        $order = Order::factory()->create(['user_id'=>$customer->id,'status'=>'paid','total_minor'=>1000,'currency'=>'USD','created_at'=>$day.' 09:00:00']);
        $attempt = $order->paymentAttempt()->create(['reference'=>(string) Str::uuid(),'gateway'=>'stripe','environment'=>'sandbox','status'=>'succeeded','amount_minor'=>1000,'currency'=>'USD','pricing_snapshot'=>[]]);
        foreach ([100, 200] as $amount) {
            $attempt->refunds()->create(['reference'=>(string) Str::uuid(),'operation_key'=>(string) Str::uuid(),'amount_minor'=>$amount,'currency'=>'USD','status'=>'succeeded','reason'=>'test']);
        }
        $url = '/api/v1/staff/analytics?from='.$day.'&to='.$day.'&currency=USD&timezone=UTC&environment=';
        $this->actingAs($customer,'web')->getJson($url.'sandbox')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin,'web')->getJson($url.'sandbox')->assertOk()
            ->assertJsonPath('data.daily.0.gross_minor',1000)
            ->assertJsonPath('data.daily.0.refund_minor',300)
            ->assertJsonPath('data.daily.0.net_minor',700)
            ->assertJsonPath('data.gateways.0.value',1);
        $this->getJson($url.'live')->assertOk()->assertJsonPath('data.daily.0.gross_minor',0);
        $this->getJson('/api/v1/staff/analytics?from=2025-01-01&to=2026-12-30&currency=USD&timezone=UTC&environment=sandbox')->assertUnprocessable();
    }

    public function test_draft_staff_detail_is_permission_gated(): void
    {
        $p=Product::factory()->create(['status'=>'draft']);
        $customer=User::factory()->create(['role_id'=>Role::customer()->id]);$customer->markEmailAsVerified();
        $admin=User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);$admin->markEmailAsVerified();
        $path='/api/v1/catalog/staff/products/'.$p->id;
        $this->getJson('/api/v1/products/'.$p->id)->assertNotFound();
        $this->actingAs($customer,'web')->getJson($path)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin,'web')->getJson($path)->assertOk()->assertJsonPath('data.status','draft');
    }
}
