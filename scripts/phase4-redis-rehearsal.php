<?php
// Disposable integration check: no external provider calls or global Redis flush.
use App\Domain\CatalogInvalidation;
use App\Jobs\{BuildInvoiceArtifact,PrepareReceipt};
use App\Models\{DomainEffect,DomainOutbox};
use App\Payments\SandboxGuard;
use App\Services\CatalogCache;
use Illuminate\Support\Facades\{Bus,Cache,RateLimiter};
use Symfony\Component\Process\Process;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
if (!in_array('--confirm-disposable',$argv,true) || !app()->environment('testing')
    || config('database.default')!=='sqlite'
    || basename(config('database.connections.sqlite.database'))!=='laracom-phase4-redis.sqlite'
    || !str_starts_with((string)config('database.redis.options.prefix'),'laracom-phase4-rehearsal-')
    || config('queue.default')!=='redis' || config('cache.default')!=='redis_coordination'
    || config('cache.limiter')!=='redis_coordination' || !config('catalog_cache.enabled')
    || config('catalog_cache.store')!=='redis' || !SandboxGuard::enabled()
    || config('commerce_notifications.enabled')) {
    throw new RuntimeException('Requires disposable testing DB, isolated Redis prefix, sandbox flags, notifications off.');
}
function ensure(bool $condition,string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
if (in_array('--probe',$argv,true)) {
    ensure((int)RateLimiter::attempts('phase4-worker-probe')===1,'Rate limiter was not shared');
    app(CatalogInvalidation::class)->afterCommit();
    exit(0);
}
RateLimiter::clear('phase4-worker-probe');
RateLimiter::hit('phase4-worker-probe',60);
$catalog=app(CatalogCache::class);
ensure($catalog->remember('rehearsal',[],fn()=> 'before')==='before','Cache fill failed');
ensure($catalog->remember('rehearsal',[],fn()=> 'wrong')==='before','Cache hit failed');
$probe=new Process([PHP_BINARY,__FILE__,'--confirm-disposable','--probe'],base_path());
$probe->setTimeout(30);$probe->mustRun();
ensure($catalog->remember('rehearsal',[],fn()=> 'after')==='after','Cross-process invalidation failed');
$event=DomainOutbox::create(['event_key'=>'rehearsal:'.Illuminate\Support\Str::uuid(),'event_type'=>'order_paid','subject_id'=>1,'payload'=>[],'available_at'=>now()]);
$invoice=DomainEffect::create(['outbox_id'=>$event->id,'channel'=>'invoice_snapshot','recipient_key'=>'order:1','status'=>'recorded','payload'=>['total_minor'=>100]]);
$receipt=DomainEffect::create(['outbox_id'=>$event->id,'channel'=>'receipt','recipient_key'=>'order:1','status'=>'pending_delivery','payload'=>[]]);
for($i=0;$i<2;$i++) {
    Bus::chain([new BuildInvoiceArtifact($invoice->id),new PrepareReceipt($invoice->id)])->onQueue('notifications')->dispatch();
    $worker=new Process([PHP_BINARY,'artisan','queue:work','redis','--queue=notifications','--stop-when-empty','--timeout=90','--tries=1','--max-time=45','--sleep=1'],base_path());
    $worker->setTimeout(60);$worker->mustRun();
    ensure($invoice->fresh()->status==='artifact_ready','Invoice worker failed');
    ensure($receipt->fresh()->status==='ready_for_delivery','Receipt chain failed');
    ensure(DomainEffect::where('outbox_id',$event->id)->count()===2,'Duplicate effect');
}
RateLimiter::clear('phase4-worker-probe');
echo "PASS: cross-process Redis cache, limiter, queue chain and replay\n";
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
