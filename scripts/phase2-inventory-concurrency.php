<?php
// Run ONLY on a dedicated MySQL testing schema; this creates persistent fixtures.
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Actions\Catalog\DefaultVariant;
use App\Actions\Inventory\AdjustInventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

if (!app()->environment('testing') || DB::getDriverName()!=='mysql'
    || !in_array(DB::connection()->getDatabaseName(),['laracom_test','laracom_phase2_test'],true)
    || !in_array('--confirm-disposable',$argv,true)) {
    fwrite(STDERR,"Dedicated testing MySQL database and --confirm-disposable required.\n");exit(2);
}

if (($argv[1]??'')==='--worker') {
    $actor=User::findOrFail((int)$argv[2]);$variant=ProductVariant::findOrFail((int)$argv[3]);
    echo "READY\n";flush();
    try {
        app(AdjustInventory::class)($actor,$variant,(string)Str::uuid(),-7,'correction','concurrency fixture');
        exit(0);
    } catch (ValidationException $e) {
        if (isset($e->errors()['quantity'])) {exit(3);}
        throw $e;
    }
}

$actor=User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);
$actor->markEmailAsVerified();
$product=Product::factory()->create(['price'=>'1.00']);
$variant=DB::transaction(function () use($product) {
    return app(DefaultVariant::class)->ensure(Product::query()->lockForUpdate()->findOrFail($product->id));
});
app(AdjustInventory::class)($actor,$variant,(string)Str::uuid(),10,'opening','concurrency opening');

$children=[];
DB::beginTransaction();
try {
    ProductVariant::query()->lockForUpdate()->findOrFail($variant->id);
    for($i=0;$i<2;$i++) {
        $process=proc_open([PHP_BINARY,__FILE__,'--worker',(string)$actor->id,(string)$variant->id,'--confirm-disposable'],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if (!is_resource($process)) {throw new RuntimeException('Could not spawn worker.');}
        fclose($pipes[0]);$children[]=[$process,$pipes];
    }
    foreach($children as [$process,$pipes]) {
        if (trim((string)fgets($pipes[1]))!=='READY') {throw new RuntimeException('Worker bootstrap failed.');}
    }
    DB::commit();
} catch(Throwable $e) {
    DB::rollBack();
    foreach($children as [$process,$pipes]) {proc_terminate($process);fclose($pipes[1]);fclose($pipes[2]);proc_close($process);}
    throw $e;
}
$codes=[];
foreach($children as [$process,$pipes]) {
    $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$codes[]=proc_close($process);
    if ($error!=='') {fwrite(STDERR,$error);}
}
sort($codes);
$inventory=$variant->inventory()->firstOrFail();
if ($codes!==[0,3] || $inventory->on_hand!==3 || $inventory->reserved!==0
    || $inventory->movements()->count()!==2 || (int)$inventory->movements()->sum('on_hand_delta')!==3) {
    fwrite(STDERR,"Concurrency reconciliation failed.\n");exit(1);
}
echo "PASS: one correction committed, one rejected, ledger reconciles.\n";
