<?php

namespace Tests\Feature;

use App\Actions\Payments\ReconcilePayment;
use App\Jobs\ProcessPaymentEvent;
use App\Models\{Order,User,PaymentEvent};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase3WebhookTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();
        config(['checkout.atomic_sandbox'=>true,'checkout.phase2_test_rules'=>true,'payments.sandbox_enabled'=>true,
            'payments.stripe.account'=>'stripe-fixture','payments.stripe.secret'=>'sk_test_fixture','payments.stripe.webhook_secret'=>'whsec_fixture',
            'payments.paypal.account'=>'paypal-fixture','payments.paypal.client_id'=>'fixture','payments.paypal.secret'=>'fixture','payments.paypal.webhook_id'=>'webhook-fixture',
            'payments.razorpay.account'=>'razorpay-fixture','payments.razorpay.key'=>'rzp_test_fixture','payments.razorpay.secret'=>'fixture','payments.razorpay.webhook_secret'=>'rzp_fixture']);
        Http::preventStrayRequests();
    }

    private function order(string $gateway='stripe'): Order
    {
        $user=User::factory()->create();$user->markEmailAsVerified();
        $product=\App\Models\Product::factory()->create(['price'=>'10.00']);
        $product->forceFill(['status'=>\App\Enums\ProductStatus::Published])->save();
        $variant=app(\App\Actions\Catalog\DefaultVariant::class)->ensure($product);
        $variant->inventory()->create(['on_hand'=>10,'reserved'=>0]);
        $id=$this->actingAs($user,'web')->postJson('/api/v1/checkout/orders',[
            'items'=>[['variant_id'=>$variant->id,'quantity'=>1]],'checkout_key'=>(string)Str::uuid(),
            'first_name'=>'Test','last_name'=>'User','shipping_address'=>'Example','shipping_method'=>'pickup','gateway'=>$gateway,
        ])->assertCreated()->json('data.order.id');
        $order=Order::findOrFail($id);
        $order->paymentAttempt()->update(['status'=>'ready','provider_order_id'=>'remote_fixture','provider_account'=>$gateway.'-fixture']);
        return $order;
    }

    private function stripeStatus(Order $order,int $amount=1050): array
    {
        return ['id'=>'remote_fixture','livemode'=>false,'amount'=>1050,'currency'=>'usd',
            'metadata'=>['laracom_reference'=>$order->paymentAttempt->reference],'status'=>'succeeded','amount_received'=>$amount];
    }

    private function sendStripe(string $id='evt_fixture', bool $valid=true): \Illuminate\Testing\TestResponse
    {
        $raw=json_encode(['id'=>$id,'object'=>'event','livemode'=>false,'type'=>'payment_intent.succeeded',
            'data'=>['object'=>['id'=>'remote_fixture','amount'=>1]]]);
        $time=time();
        $sig=hash_hmac('sha256',$time.'.'.$raw,$valid?'whsec_fixture':'invalid');
        return $this->call('POST','/api/v1/webhooks/payments/stripe',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_STRIPE_SIGNATURE'=>'t='.$time.',v1='.$sig],$raw);
    }

    public function test_signed_webhook_is_durable_and_duplicate_cannot_double_consume(): void
    {
        $order=$this->order();
        Http::fake(['https://api.stripe.com/v1/payment_intents/remote_fixture'=>Http::response($this->stripeStatus($order))]);
        $this->sendStripe(valid:false)->assertStatus(400);
        $this->assertDatabaseCount('payment_events',0);
        $this->sendStripe()->assertAccepted();$this->sendStripe()->assertAccepted();
        $this->assertDatabaseCount('payment_events',1);
        $this->assertDatabaseHas('orders',['id'=>$order->id,'status'=>'pending_payment']);
        $job=new ProcessPaymentEvent(PaymentEvent::firstOrFail()->id);
        $job->handle(app(ReconcilePayment::class));$job->handle(app(ReconcilePayment::class));
        $this->assertDatabaseHas('orders',['id'=>$order->id,'status'=>'paid']);
        $this->assertDatabaseHas('inventories',['on_hand'=>9,'reserved'=>0]);
        $this->assertDatabaseHas('reservations',['status'=>'consumed']);
        $this->assertDatabaseCount('commerce_outbox',1);
        $this->assertDatabaseHas('payment_events',['status'=>'processed']);
        Http::assertSentCount(1);
    }

    public function test_mismatched_provider_amount_is_not_paid(): void
    {
        $order=$this->order();
        Http::fake(['https://api.stripe.com/v1/payment_intents/remote_fixture'=>Http::response($this->stripeStatus($order,1))]);
        $this->sendStripe()->assertAccepted();
        (new ProcessPaymentEvent(PaymentEvent::firstOrFail()->id))->handle(app(ReconcilePayment::class));
        $this->assertDatabaseHas('orders',['id'=>$order->id,'status'=>'pending_payment']);
        $this->assertDatabaseHas('inventories',['on_hand'=>10,'reserved'=>1]);
        $this->assertDatabaseHas('payment_events',['status'=>'pending','attempts'=>1]);
    }

    public function test_late_success_is_review_and_not_fulfilled(): void
    {
        $order=$this->order();
        Http::fake(['https://api.stripe.com/v1/payment_intents/remote_fixture'=>Http::response($this->stripeStatus($order))]);
        $this->travel(16)->minutes();
        $result=app(ReconcilePayment::class)($order->paymentAttempt->id);
        $this->assertSame('review',$result);
        $this->assertDatabaseHas('orders',['id'=>$order->id,'status'=>'payment_review']);
        $this->assertDatabaseHas('inventories',['on_hand'=>10,'reserved'=>1]);
        $this->assertDatabaseCount('commerce_outbox',0);
    }

    public function test_paypal_and_razorpay_signed_notice_verification(): void
    {
        Http::fake(['https://api-m.sandbox.paypal.com/v1/oauth2/token'=>Http::response(['access_token'=>'fixture']),
            'https://api-m.sandbox.paypal.com/v1/notifications/verify-webhook-signature'=>Http::response(['verification_status'=>'SUCCESS'])]);
        $this->postJson('/api/v1/webhooks/payments/paypal',['id'=>'event_paypal','event_type'=>'PAYMENT.CAPTURE.COMPLETED',
            'resource'=>['supplementary_data'=>['related_ids'=>['order_id'=>'remote_paypal']]]],
            ['PAYPAL-AUTH-ALGO'=>'fixture','PAYPAL-CERT-URL'=>'https://example.test/cert','PAYPAL-TRANSMISSION-ID'=>'fixture',
            'PAYPAL-TRANSMISSION-SIG'=>'fixture','PAYPAL-TRANSMISSION-TIME'=>'fixture'])->assertAccepted();
        $raw=json_encode(['event'=>'payment.captured','payload'=>['payment'=>['entity'=>['order_id'=>'remote_razorpay']]]]);
        $sig=hash_hmac('sha256',$raw,'rzp_fixture');
        $headers=['CONTENT_TYPE'=>'application/json','HTTP_X_RAZORPAY_SIGNATURE'=>$sig,'HTTP_X_RAZORPAY_EVENT_ID'=>'evt_razorpay'];
        $this->call('POST','/api/v1/webhooks/payments/razorpay',[],[],[],$headers,$raw)->assertAccepted();
        $this->assertDatabaseCount('payment_events',2);
    }

    public function test_paypal_capture_and_razorpay_payment_are_read_from_provider(): void
    {
        $paypal=$this->order('paypal');
        $this->app['auth']->forgetGuards();
        $razorpay=$this->order('razorpay');
        Http::fake([
            'https://api-m.sandbox.paypal.com/v1/oauth2/token'=>Http::response(['access_token'=>'fixture']),
            'https://api-m.sandbox.paypal.com/v2/checkout/orders/remote_fixture'=>Http::response([
                'id'=>'remote_fixture','status'=>'COMPLETED','purchase_units'=>[[
                    'reference_id'=>$paypal->paymentAttempt->reference,'amount'=>['currency_code'=>'USD','value'=>'10.50'],
                    'payments'=>['captures'=>[['id'=>'CAPTURE','status'=>'COMPLETED','amount'=>['currency_code'=>'USD','value'=>'10.50']]]]
                ]]
            ]),
            'https://api.razorpay.com/v1/orders/remote_fixture'=>Http::response(['id'=>'remote_fixture','receipt'=>$razorpay->paymentAttempt->reference,
                'amount'=>1050,'currency'=>'USD','status'=>'paid','amount_paid'=>1050]),
            'https://api.razorpay.com/v1/orders/remote_fixture/payments'=>Http::response(['items'=>[['id'=>'pay_fixture','status'=>'captured',
                'amount'=>1050,'currency'=>'USD','order_id'=>'remote_fixture','amount_refunded'=>0]]]),
        ]);
        $this->assertSame('succeeded',app(ReconcilePayment::class)($paypal->paymentAttempt->id));
        $this->assertSame('succeeded',app(ReconcilePayment::class)($razorpay->paymentAttempt->id));
        $this->assertDatabaseCount('commerce_outbox',2);
    }
}
