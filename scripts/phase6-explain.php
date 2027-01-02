<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if (!app()->environment(['local','testing']) || config('database.default')!=='mysql' || DB::connection()->getDatabaseName()!=='laracom_phase6_load') exit(1);
$queries = [
    'catalog' => DB::table('products')->where('status','published')->orderByDesc('id')->limit(20),
    'orders' => DB::table('orders')->where('status','paid')->orderByDesc('id')->limit(20),
    'expiry' => DB::table('orders')->where('status','pending_payment')->where('checkout_expires_at','<',now())->orderBy('checkout_expires_at')->limit(100),
    'reconcile' => DB::table('payment_attempts')->whereIn('status',['uncertain','review'])->orderBy('last_reconciled_at')->limit(100),
];
foreach ($queries as $name=>$query) {
    echo $name.PHP_EOL;
    echo json_encode(DB::select('EXPLAIN '.$query->toSql(),$query->getBindings()),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
}
