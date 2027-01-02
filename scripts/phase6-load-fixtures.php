<?php
// Direct synthetic data only: never use to simulate real gateway settlement.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
if (!in_array('--confirm-disposable', $argv, true) || !app()->environment(['local','testing'])
    || config('database.default') !== 'mysql' || DB::connection()->getDatabaseName() !== 'laracom_phase6_load'
    || config('payments.sandbox_enabled') || config('commerce_notifications.enabled')
    || DB::table('products')->exists() || DB::table('orders')->exists()) {
    fwrite(STDERR, "Requires empty dedicated local/testing MySQL laracom_phase6_load with providers disabled.\n");
    exit(1);
}
$products = (int) (getenv('LOAD_PRODUCTS') ?: 10000);
$orders = (int) (getenv('LOAD_ORDERS') ?: 100000);
if ($products < 1 || $products > 10000 || $orders < 0 || $orders > 100000) exit(1);
$now = now();
$time = ['created_at'=>$now,'updated_at'=>$now];
$catalog = [];
for ($i=0;$i<20;$i++) {
    $brand = DB::table('brands')->insertGetId(['name'=>"Synthetic Brand $i",'slug'=>"synthetic-brand-$i",...$time]);
    $category = DB::table('categories')->insertGetId(['name'=>"Synthetic Category $i",'slug'=>"synthetic-category-$i",...$time]);
    $catalog[] = [$brand,$category];
}
for ($start=0;$start<$products;$start+=250) {
    DB::transaction(function () use ($start,$products,$catalog,$time,$now) {
        for ($i=$start;$i<min($start+250,$products);$i++) {
            [$brand,$category]=$catalog[$i%20];
            $price=1000+($i%200)*100;
            $product=DB::table('products')->insertGetId(['title'=>"Synthetic Item $i",'description'=>'Synthetic fixture','image'=>'','price'=>number_format($price/100,2,'.',''),'brand_id'=>$brand,'status'=>'published','published_at'=>$now,...$time]);
            DB::table('category_product')->insert(['category_id'=>$category,'product_id'=>$product]);
            foreach ([0,1] as $j) {
                $variant=DB::table('product_variants')->insertGetId(['product_id'=>$product,'sku'=>"SYN-$i-$j",'fingerprint'=>hash('sha256',"synthetic-$j"),'price_minor'=>$price,'currency'=>'USD','active'=>true,...$time]);
                DB::table('inventories')->insert(['variant_id'=>$variant,'on_hand'=>100,'reserved'=>0,...$time]);
            }
        }
    });
}
$variants=DB::table('product_variants')->orderBy('id')->get(['id','product_id','price_minor','sku'])->all();
$states=['legacy_unverified','pending_payment','paid','refunded'];
for ($start=0;$start<$orders;$start+=250) {
    DB::transaction(function () use ($start,$orders,$variants,$states,$now) {
        for ($i=$start;$i<min($start+250,$orders);$i++) {
            $v=$variants[$i%count($variants)]; $status=$states[$i%4];
            $at=$now->copy()->subDays($i%90); $time=['created_at'=>$at,'updated_at'=>$at];
            $order=DB::table('orders')->insertGetId(['first_name'=>'Synthetic','last_name'=>'Fixture','email'=>"fixture-$i@example.test",'status'=>$status,'currency'=>'USD','total_minor'=>$v->price_minor,...$time]);
            DB::table('order_items')->insert(['order_id'=>$order,'product_id'=>$v->product_id,'variant_id'=>$v->id,'product_title'=>'Synthetic fixture','sku_snapshot'=>$v->sku,'price'=>number_format($v->price_minor/100,2,'.',''),'unit_price_minor'=>$v->price_minor,'quantity'=>1,...$time]);
            if ($status==='legacy_unverified') continue;
            $attempt=DB::table('payment_attempts')->insertGetId(['order_id'=>$order,'reference'=>(string)Str::uuid(),'gateway'=>'stripe','environment'=>'sandbox','status'=>match($status){'paid'=>'succeeded','refunded'=>'refunded',default=>'created'},'amount_minor'=>$v->price_minor,'currency'=>'USD','pricing_snapshot'=>'{}',...$time]);
            if ($status==='refunded') DB::table('payment_refunds')->insert(['payment_attempt_id'=>$attempt,'reference'=>(string)Str::uuid(),'operation_key'=>(string)Str::uuid(),'amount_minor'=>$v->price_minor,'currency'=>'USD','status'=>'succeeded','reason'=>'Synthetic fixture',...$time]);
        }
    });
}
echo json_encode(['products'=>$products,'variants'=>count($variants),'orders'=>$orders], JSON_THROW_ON_ERROR).PHP_EOL;
