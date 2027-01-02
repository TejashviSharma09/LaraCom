<?php

namespace Tests\Feature;

use App\Enums\{OrderStatus,PaymentAttemptStatus};
use App\Models\{Order,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase3GatewayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['checkout.atomic_sandbox'=>true,'checkout.phase2_test_rules'=>true,'payments.sandbox_enabled'=>true,
            'payments.stripe.account'=>'stripe-test','payments.stripe.secret'=>'sk_test_fixture',
            'payments.paypal.account'=>'paypal-test','payments.paypal.client_id'=>'fixture','payments.paypal.secret'=>'fixture',
            'payments.razorpay.account'=>'razorpay-test','payments.razorpay.key'=>'rzp_test_fixture','payments.razorpay.secret'=>'fixture']);
        Http::preventStrayRequests();
    }

    private function order(string $gateway): Order
    {
        $user=User::factory()->create();$user->markEmailAsVerified();
        $product=\App\Models\Product::factory()->create(['price'=>'10.00']);
        $product->forceFill(['status'=>\App\Enums\ProductStatus::Published])->save();
        $variant=app(\App\Actions\Catalog\DefaultVariant::class)->ensure($product);
        $variant->inventory()->create(['on_hand'=>10,'reserved'=>0]);
        $this->actingAs($user,'web');
        $id=$this->postJson('/api/v1/checkout/orders',[
            'items'=>[['variant_id'=>$variant->id,'quantity'=>1]],'checkout_key'=>(string)Str::uuid(),
            'first_name'=>'Test','last_name'=>'User','shipping_address'=>'Example','shipping_method'=>'pickup','gateway'=>$gateway,
        ])->assertCreated()->json('data.order.id');
        $order=Order::findOrFail($id);
        return $order;
    }

    public function test_stripe_initializes_from_snapshot_and_replays_without_second_call(): void
    {
        $order=$this->order('stripe');$ref=$order->paymentAttempt->reference;
        Http::fake(['https://api.stripe.com/v1/payment_intents'=>Http::response(['id'=>'pi_test','livemode'=>false,'amount'=>1050,
            'currency'=>'usd','metadata'=>['laracom_reference'=>$ref],'client_secret'=>'pi_test_secret_fixture'])]);
        $url='/api/v1/checkout/orders/'.$order->id.'/payment';
        $this->postJson($url,['amount'=>1])->assertOk()->assertJsonPath('data.client.client_secret','pi_test_secret_fixture');
        $this->postJson($url)->assertOk()->assertJsonPath('data.status','ready');
        Http::assertSentCount(1);
        Http::assertSent(fn($r)=>$r->hasHeader('Idempotency-Key',$ref) && (int)$r['amount']===1050);
        $this->assertStringNotContainsString('pi_test_secret_fixture',(string)$order->paymentAttempt()->first()->getRawOriginal('client_session'));
        $this->assertDatabaseHas('orders',['id'=>$order->id,'status'=>'pending_payment']);
    }

    public function test_paypal_order_then_capture_is_not_paid_and_cannot_repeat(): void
    {
        $order=$this->order('paypal');
        Http::fake(['https://api-m.sandbox.paypal.com/v1/oauth2/token'=>Http::response(['access_token'=>'fixture']),
            'https://api-m.sandbox.paypal.com/v2/checkout/orders'=>Http::response(['id'=>'PAYPAL_TEST','status'=>'CREATED'],201),
            'https://api-m.sandbox.paypal.com/v2/checkout/orders/PAYPAL_TEST/capture'=>Http::response(['status'=>'COMPLETED'],201)]);
        $url='/api/v1/checkout/orders/'.$order->id;
        $this->postJson($url.'/payment')->assertOk()->assertJsonPath('data.client.order_id','PAYPAL_TEST')->assertJsonPath('data.client.paypal_client_id',config('payments.paypal.client_id'))->assertJsonMissingPath('data.client.secret');
        $this->postJson($url.'/paypal/capture')->assertAccepted()->assertJsonPath('data.status','capturing');
        $this->postJson($url.'/paypal/capture')->assertConflict();
        Http::assertSentCount(4);
        $this->assertDatabaseHas('orders',['id'=>$order->id,'status'=>'pending_payment']);
    }

    public function test_razorpay_uncertain_response_is_not_retried(): void
    {
        $order=$this->order('razorpay');
        Http::fake(['https://api.razorpay.com/v1/orders'=>Http::response([],500)]);
        $url='/api/v1/checkout/orders/'.$order->id.'/payment';
        $this->postJson($url)->assertStatus(503);
        $this->postJson($url)->assertConflict();
        Http::assertSentCount(1);
        $this->assertDatabaseHas('payment_attempts',['order_id'=>$order->id,'status'=>'uncertain']);
    }

    public function test_other_principal_and_disabled_mode_cannot_initialize(): void
    {
        $order=$this->order('stripe');
        Http::fake();
        $other=User::factory()->create();$other->markEmailAsVerified();$this->app['auth']->forgetGuards();
        $this->actingAs($other,'web')->postJson('/api/v1/checkout/orders/'.$order->id.'/payment')->assertNotFound();
        config(['payments.sandbox_enabled'=>false]);
        $this->postJson('/api/v1/checkout/orders/'.$order->id.'/payment')->assertStatus(503);
        Http::assertNothingSent();
    }
}
