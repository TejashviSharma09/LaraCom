<?php
namespace Tests\Feature;

use App\Actions\Payments\{ManageRefund,ReconcilePayment};
use App\Models\{Order,User,Role,PaymentRefund};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase3OperationsTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();
        config(['checkout.atomic_sandbox'=>true,'checkout.phase2_test_rules'=>true,'payments.sandbox_enabled'=>true,
            'payments.stripe.account'=>'stripe-fixture','payments.stripe.secret'=>'sk_test_fixture',
            'payments.paypal.account'=>'paypal-fixture','payments.paypal.client_id'=>'fixture','payments.paypal.secret'=>'fixture',
            'payments.razorpay.account'=>'razorpay-fixture','payments.razorpay.key'=>'rzp_test_fixture','payments.razorpay.secret'=>'fixture']);
        Http::preventStrayRequests();
    }
    private function order(bool $paid=true,bool $late=false): Order
    {
        $user=User::factory()->create();$user->markEmailAsVerified();
        $product=\App\Models\Product::factory()->create(['price'=>'10.00']);
        $product->forceFill(['status'=>\App\Enums\ProductStatus::Published])->save();
        $variant=app(\App\Actions\Catalog\DefaultVariant::class)->ensure($product);
        $variant->inventory()->create(['on_hand'=>10,'reserved'=>0]);
        $id=$this->actingAs($user,'web')->postJson('/api/v1/checkout/orders',[
            'items'=>[['variant_id'=>$variant->id,'quantity'=>1]],'checkout_key'=>(string)Str::uuid(),
            'first_name'=>'Test','last_name'=>'User','shipping_address'=>'Example','shipping_method'=>'pickup','gateway'=>'stripe',
        ])->assertCreated()->json('data.order.id');
        $order=Order::findOrFail($id);
        if ($paid) {
            $order->paymentAttempt()->update(['status'=>'ready','provider_order_id'=>'pi_fixture','provider_account'=>'stripe-fixture']);
            $ref=$order->paymentAttempt->reference;
            Http::fake(['https://api.stripe.com/v1/payment_intents/pi_fixture'=>Http::response(['id'=>'pi_fixture','livemode'=>false,'amount'=>1050,
                'currency'=>'usd','metadata'=>['laracom_reference'=>$ref],'status'=>'succeeded','amount_received'=>1050])]);
            if ($late) { $this->travel(16)->minutes(); }
            app(ReconcilePayment::class)($order->paymentAttempt->id);
        }
        return $order->fresh();
    }
    private function admin(): User
    {
        $actor=User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);$actor->markEmailAsVerified();
        $this->app['auth']->forgetGuards();
        $this->actingAs($actor,'web');
        return $actor;
    }
    private function fakeRefunds(): void
    {
        Http::fake(['https://api.stripe.com/v1/refunds'=>fn($r)=>Http::response([
            'id'=>'re_'.str_replace('-','',$r['metadata']['laracom_refund']),'payment_intent'=>'pi_fixture',
            'currency'=>'usd','amount'=>(int)$r['amount'],'metadata'=>['laracom_refund'=>$r['metadata']['laracom_refund']],
            'status'=>'succeeded',
        ])]);
    }
    public function test_refund_cap_idempotency_full_refund_and_no_automatic_restock(): void
    {
        $order=$this->order();$url='/api/v1/staff/orders/'.$order->id.'/refunds';
        $data=['operation_key'=>(string)Str::uuid(),'amount_minor'=>500,'reason'=>'sandbox return'];
        $this->postJson($url,$data)->assertForbidden();
        $this->admin();$this->fakeRefunds();
        $this->postJson($url,$data)->assertOk()->assertJsonPath('data.status','succeeded');
        $this->postJson($url,$data)->assertOk();
        $this->postJson($url,array_replace($data,['amount_minor'=>501]))->assertConflict();
        $this->postJson($url,['operation_key'=>(string)Str::uuid(),'amount_minor'=>551,'reason'=>'excess'])->assertUnprocessable();
        $this->postJson($url,['operation_key'=>(string)Str::uuid(),'amount_minor'=>550,'reason'=>'rest'])->assertOk();
        $this->assertDatabaseCount('payment_refunds',2);
        $this->assertDatabaseHas('orders',['id'=>$order->id,'status'=>'refunded']);
        $this->assertDatabaseHas('inventories',['on_hand'=>9,'reserved'=>0]);
    }
    public function test_late_capture_full_refund_releases_hold(): void
    {
        $order=$this->order(late:true);$this->assertSame('payment_review',$order->status->value);
        $this->admin();$this->fakeRefunds();
        $this->postJson('/api/v1/staff/orders/'.$order->id.'/refunds',['operation_key'=>(string)Str::uuid(),'amount_minor'=>1050,'reason'=>'late capture'])->assertOk();
        $this->assertDatabaseHas('inventories',['on_hand'=>10,'reserved'=>0]);
        $this->assertDatabaseHas('reservations',['status'=>'released']);
        $this->assertDatabaseHas('orders',['id'=>$order->id,'status'=>'refunded']);
    }
    public function test_unknown_refund_reserves_budget_and_cannot_be_retried(): void
    {
        $order=$this->order();$this->admin();
        Http::fake(['https://api.stripe.com/v1/refunds'=>Http::response([],500)]);
        $url='/api/v1/staff/orders/'.$order->id.'/refunds';
        $data=['operation_key'=>(string)Str::uuid(),'amount_minor'=>1050,'reason'=>'uncertain'];
        $this->postJson($url,$data)->assertAccepted()->assertJsonPath('data.status','uncertain');
        $this->postJson($url,$data)->assertAccepted();
        $this->postJson($url,array_replace($data,['operation_key'=>(string)Str::uuid()]))->assertUnprocessable();
        $this->assertDatabaseCount('payment_refunds',1);
    }
    public function test_outbox_fulfillment_is_unique_and_staff_scoped(): void
    {
        $order=$this->order();$url='/api/v1/staff/orders/'.$order->id.'/fulfill';
        $this->postJson($url)->assertForbidden();
        $this->artisan('laracom:consume-commerce-outbox')->assertSuccessful();
        $this->artisan('laracom:consume-commerce-outbox')->assertSuccessful();
        $this->assertDatabaseCount('order_fulfillments',1);
        $this->admin();
        $this->postJson($url)->assertOk()->assertJsonPath('data.status','fulfilled');
        $this->postJson($url)->assertOk();
        $this->assertDatabaseCount('order_fulfillments',1);
    }
    public function test_cancel_only_unstarted_checkout_and_status_is_owner_scoped(): void
    {
        $order=$this->order(paid:false);$url='/api/v1/checkout/orders/'.$order->id;
        $this->postJson($url.'/cancel')->assertOk()->assertJsonPath('data.status','cancelled');
        $this->postJson($url.'/cancel')->assertOk();
        $this->getJson($url.'/payment')->assertOk()->assertJsonPath('data.payment_status','cancelled');
        $this->assertDatabaseHas('inventories',['on_hand'=>10,'reserved'=>0]);
        $this->admin();
        $this->getJson($url.'/payment')->assertNotFound();
    }

    public function test_pending_refund_is_reconciled_by_get_without_repeat_mutation(): void
    {
        $order=$this->order();$actor=$this->admin();
        Http::fake(['https://api.stripe.com/v1/refunds'=>fn($r)=>Http::response([
            'id'=>'re_pending','payment_intent'=>'pi_fixture','currency'=>'usd','amount'=>(int)$r['amount'],
            'metadata'=>['laracom_refund'=>$r['metadata']['laracom_refund']],'status'=>'pending'
        ])]);
        $refund=app(ManageRefund::class)->create($actor,$order->id,(string)Str::uuid(),1050,'pending test');
        $this->assertSame('pending',$refund->status);
        Http::fake(['https://api.stripe.com/v1/refunds/re_pending'=>Http::response([
            'id'=>'re_pending','payment_intent'=>'pi_fixture','currency'=>'usd','amount'=>1050,
            'metadata'=>['laracom_refund'=>$refund->reference],'status'=>'succeeded'
        ])]);
        $this->assertSame('succeeded',app(ManageRefund::class)->reconcile($refund->id)->status);
        Http::assertSent(fn($r)=>$r->method()==='GET');
        $this->assertDatabaseHas('orders',['status'=>'refunded']);
    }

    public function test_paypal_and_razorpay_refund_adapters_validate_amount_and_payment_binding(): void
    {
        $order=$this->order();$attempt=$order->paymentAttempt;
        // Adapter-level fixture only; capture transitions are exercised in Phase3WebhookTest.
        $refund=$attempt->refunds()->create(['reference'=>(string)Str::uuid(),'operation_key'=>(string)Str::uuid(),
            'amount_minor'=>500,'currency'=>'USD','status'=>'submitting','reason'=>'fixture']);
        Http::fake([
            'https://api-m.sandbox.paypal.com/v1/oauth2/token'=>Http::response(['access_token'=>'fixture']),
            'https://api-m.sandbox.paypal.com/v2/payments/captures/pi_fixture/refund'=>Http::response([
                'id'=>'refund_paypal','status'=>'COMPLETED','amount'=>['value'=>'5.00','currency_code'=>'USD'],
                'links'=>[['rel'=>'up','href'=>'https://api-m.sandbox.paypal.com/v2/payments/captures/pi_fixture']]
            ]),
            'https://api.razorpay.com/v1/payments/pi_fixture/refund'=>Http::response([
                'id'=>'refund_razorpay','status'=>'processed','payment_id'=>'pi_fixture','amount'=>500,
                'currency'=>'USD','receipt'=>$refund->reference
            ])
        ]);
        $this->assertSame('succeeded',app(\App\Payments\Gateways\PaypalGateway::class)->refund($attempt,$refund)->state);
        $this->assertSame('succeeded',app(\App\Payments\Gateways\RazorpayGateway::class)->refund($attempt,$refund)->state);
    }
}
