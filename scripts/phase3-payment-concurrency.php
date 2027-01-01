<?php
// Persistent fixtures in a disposable MySQL testing database only.
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Actions\Catalog\DefaultVariant;
use App\Actions\Checkout\CreateAtomicCheckout;
use App\Actions\Inventory\AdjustInventory;
use App\Actions\Payments\{ManageRefund,ReconcilePayment};
use App\Domain\RelayDomainEvent;
use App\DTOs\AtomicCheckoutData;
use App\Enums\ProductStatus;
use App\Models\{CommerceOutbox,DomainEffect,DomainOutbox,Order,PaymentAttempt,Product,Role,User};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;

if (!app()->environment('testing') || DB::getDriverName()!=='mysql'
    || !in_array(DB::connection()->getDatabaseName(),['laracom_test','laracom_phase3_test'],true)
    || !in_array('--confirm-disposable',$argv,true)) {
    fwrite(STDERR,"Disposable MySQL testing DB and explicit confirmation required.\n");exit(2);
}
config(['checkout.atomic_sandbox'=>true,'checkout.phase2_test_rules'=>true,'payments.sandbox_enabled'=>true,
    'payments.stripe.account'=>'concurrency-fixture','payments.stripe.secret'=>'sk_test_fixture']);
Http::preventStrayRequests();

if (($argv[1]??'')==='--finalize') {
    $attempt=PaymentAttempt::findOrFail((int)$argv[2]);
    Http::fake(['https://api.stripe.com/v1/payment_intents/'.$attempt->provider_order_id=>function() use($attempt) {
        echo "READY\n";flush();
        return Http::response(['id'=>$attempt->provider_order_id,'livemode'=>false,'amount'=>$attempt->amount_minor,
            'currency'=>'usd','metadata'=>['laracom_reference'=>$attempt->reference],'status'=>'succeeded','amount_received'=>$attempt->amount_minor]);
    }]);
    $result=app(ReconcilePayment::class)($attempt->id);
    exit($result==='succeeded'?0:1);
}
if (($argv[1]??'')==='--relay') {
    echo "READY\n";flush();
    exit(app(RelayDomainEvent::class)->handle((int)$argv[2]) ? 0 : 1);
}
if (($argv[1]??'')==='--refund') {
    $order=Order::findOrFail((int)$argv[2]);$actor=User::findOrFail((int)$argv[3]);
    Http::fake(['https://api.stripe.com/v1/refunds'=>fn($r)=>Http::response([
        'id'=>'re_'.str_replace('-','',$r['metadata']['laracom_refund']),'payment_intent'=>$order->paymentAttempt->provider_payment_id,
        'currency'=>'usd','amount'=>(int)$r['amount'],'metadata'=>['laracom_refund'=>$r['metadata']['laracom_refund']],'status'=>'succeeded'
    ])]);
    echo "READY\n";flush();
    try {
        $refund=app(ManageRefund::class)->create($actor,$order->id,(string)Str::uuid(),700,'concurrent fixture');
        exit($refund->status==='succeeded'?0:1);
    } catch(HttpExceptionInterface $e) { if ($e->getStatusCode()===422) { exit(3); } throw $e; }
}
$admin=User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);$admin->markEmailAsVerified();
$user=User::factory()->create();$user->markEmailAsVerified();
$product=Product::factory()->create(['price'=>'10.00']);$product->forceFill(['status'=>ProductStatus::Published])->save();
$variant=app(DefaultVariant::class)->ensure($product);
app(AdjustInventory::class)($admin,$variant,(string)Str::uuid(),10,'opening',null);
$order=app(CreateAtomicCheckout::class)($user,AtomicCheckoutData::fromArray(['items'=>[['variant_id'=>$variant->id,'quantity'=>1]],
    'checkout_key'=>(string)Str::uuid(),'first_name'=>'Test','last_name'=>'User','shipping_address'=>'Example','shipping_method'=>'pickup','gateway'=>'stripe']));
$attempt=$order->paymentAttempt;
$attempt->update(['status'=>'ready','provider_order_id'=>'pi_'.str_replace('-','',$attempt->reference),'provider_account'=>'concurrency-fixture']);

foreach(['finalize','refund'] as $scenario) {
    DB::beginTransaction();$children=[];
    try {
        Order::query()->lockForUpdate()->findOrFail($order->id);
        for($i=0;$i<2;$i++) {
            $args=$scenario==='finalize'?['--finalize',(string)$attempt->id]:['--refund',(string)$order->id,(string)$admin->id];
            $p=new Process([PHP_BINARY,__FILE__,...$args,'--confirm-disposable']);$p->setTimeout(60);$p->start();$children[]=$p;
        }
        foreach($children as $p) {
            if (!$p->waitUntil(fn($type,$output)=>str_contains($output,'READY'))) { throw new RuntimeException('Worker failed to start.'); }
        }
        DB::commit();
    } catch(Throwable $e) {
        DB::rollBack();foreach($children as $p){$p->stop(1);}throw $e;
    }
    $codes=[];foreach($children as $p){$codes[]=$p->wait();if($p->getErrorOutput()!==''){fwrite(STDERR,$p->getErrorOutput());}}sort($codes);
    $expected=$scenario==='finalize'?[0,0]:[0,3];
    $stock=$variant->inventory()->firstOrFail();
    if ($codes!==$expected || $stock->on_hand!==9 || $stock->reserved!==0
        || CommerceOutbox::where('order_id',$order->id)->count()!==1
        || DomainOutbox::where('event_key','order-paid:'.$order->id)->count()!==1
        || ($scenario==='refund' && ($attempt->refunds()->count()!==1 || (int)$attempt->refunds()->sum('amount_minor')!==700))) {
        fwrite(STDERR,"$scenario failed reconciliation.\n");exit(1);
    }
    echo "PASS $scenario: no duplicate consumption or excess refund.\n";
}

// Two independent processes compete for the same committed paid event. The refund
// above must not change the original sandbox invoice snapshot or duplicate effects.
$event=DomainOutbox::where('event_key','order-paid:'.$order->id)->firstOrFail();
DB::beginTransaction();$children=[];
try {
    DomainOutbox::query()->lockForUpdate()->findOrFail($event->id);
    for($i=0;$i<2;$i++) {
        $p=new Process([PHP_BINARY,__FILE__,'--relay',(string)$event->id,'--confirm-disposable']);
        $p->setTimeout(60);$p->start();$children[]=$p;
    }
    foreach($children as $p) {
        if (!$p->waitUntil(fn($type,$output)=>str_contains($output,'READY'))) {
            throw new RuntimeException('Domain relay worker failed to start.');
        }
    }
    DB::commit();
} catch(Throwable $e) {
    DB::rollBack();foreach($children as $p){$p->stop(1);}throw $e;
}
foreach($children as $p) {
    if ($p->wait()!==0) {
        fwrite(STDERR,"Domain relay worker failed.\n");exit(1);
    }
}
$effects=DomainEffect::where('outbox_id',$event->id);
if (!$event->fresh()->processed_at || (clone $effects)->count()!==3
    || (clone $effects)->where('channel','invoice_snapshot')->count()!==1
    || (clone $effects)->where('channel','receipt')->count()!==1
    || (clone $effects)->where('channel','audit')->count()!==1) {
    fwrite(STDERR,"Domain relay duplicate or missing effect.\n");exit(1);
}
echo "PASS domain relay: one invoice, receipt intent and audit after concurrent relay.\n";
