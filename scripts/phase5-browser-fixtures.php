<?php
// Explicit disposable-database guard; never seed a developer's ordinary or deployed DB.
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!in_array('--confirm-disposable', $argv, true) || !app()->environment('local') || config('database.default') !== 'sqlite'
    || basename(config('database.connections.sqlite.database')) !== 'laracom-phase5-browser.sqlite'
    || config('payments.sandbox_enabled') || config('commerce_notifications.enabled')) {
    fwrite(STDERR, "Refusing: dedicated local SQLite browser fixture and disabled providers required.\n");exit(1);
}
use App\Models\{User,Role,Product};
use Illuminate\Support\Facades\Hash;
foreach (['customer'=>Role::customer()->id,'other'=>Role::customer()->id,'admin'=>Role::where('system_key','admin')->firstOrFail()->id] as $name=>$role) {
    $user=User::factory()->create(['email'=>$name.'@phase5.example.test','password'=>Hash::make('Phase5-Only-Test!482'),'role_id'=>$role,'first_name'=>ucfirst($name),'last_name'=>'Fixture']);
    $user->markEmailAsVerified();
}
$product=Product::factory()->create(['title'=>'Phase5 Mountain Jacket','description'=>'Fixture only','price'=>'10.00','image'=>'','status'=>'published']);
$variant=app(App\Actions\Catalog\DefaultVariant::class)->ensure($product);
$variant->inventory()->create(['on_hand'=>30,'reserved'=>0]);
echo "Fixture ready: product {$product->id}, variant {$variant->id}\n";
