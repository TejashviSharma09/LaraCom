<?php
// Creates persistent fixtures; use only a dedicated disposable MySQL test DB.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Actions\Catalog\DefaultVariant;
use App\Actions\Checkout\CreateAtomicCheckout;
use App\Actions\Inventory\AdjustInventory;
use App\DTOs\AtomicCheckoutData;
use App\Enums\ProductStatus;
use App\Exceptions\InvalidCart;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

if (! app()->environment('testing') || DB::getDriverName() !== 'mysql'
    || ! in_array(DB::connection()->getDatabaseName(), ['laracom_test', 'laracom_phase3_test'], true)
    || ! in_array('--confirm-disposable', $argv, true)) {
    fwrite(STDERR, "Dedicated MySQL test schema and --confirm-disposable required.\n");
    exit(2);
}

config(['checkout.atomic_sandbox' => true, 'checkout.phase2_test_rules' => true]);

if (($argv[1] ?? '') === '--worker') {
    $user = User::findOrFail((int) $argv[2]);
    $data = AtomicCheckoutData::fromArray([
        'items' => [['variant_id' => (int) $argv[3], 'quantity' => 7]],
        'checkout_key' => $argv[4],
        'first_name' => 'Test', 'last_name' => 'Customer', 'shipping_address' => 'Fixture',
        'shipping_method' => 'pickup', 'gateway' => 'stripe',
    ]);
    echo "READY\n";
    flush();
    try {
        app(CreateAtomicCheckout::class)($user, $data);
        exit(0);
    } catch (InvalidCart $e) {
        exit(3);
    }
}

function customer(): User {
    $user = User::factory()->create();
    $user->markEmailAsVerified();

    return $user;
}

$admin = User::factory()->create(['role_id' => Role::where('system_key', 'admin')->firstOrFail()->id]);
$admin->markEmailAsVerified();

foreach (['stock-race', 'same-key-race'] as $scenario) {
    $product = Product::factory()->create(['price' => '1.00']);
    $product->forceFill(['status' => ProductStatus::Published])->save();
    $variant = app(DefaultVariant::class)->ensure($product);
    app(AdjustInventory::class)($admin, $variant, (string) Str::uuid(), 10, 'opening', null);
    $first = customer();
    $second = $scenario === 'stock-race' ? customer() : $first;
    $key = (string) Str::uuid();
    $secondKey = $scenario === 'stock-race' ? (string) Str::uuid() : $key;
    $children = [];
    DB::beginTransaction();
    try {
        // Both workers announce readiness before the parent releases this row.
        Product::query()->lockForUpdate()->findOrFail($product->id);
        foreach ([[$first, $key], [$second, $secondKey]] as [$user, $workerKey]) {
            $process = new Process([PHP_BINARY, __FILE__, '--worker', (string) $user->id,
                (string) $variant->id, $workerKey, '--confirm-disposable']);
            $process->setTimeout(30);
            $process->start();
            $children[] = $process;
        }
        foreach ($children as $process) {
            if (! $process->waitUntil(fn ($type, $output) => str_contains($output, 'READY'))) {
                throw new RuntimeException('Worker did not become ready.');
            }
        }
        DB::commit();
    } catch (Throwable $e) {
        DB::rollBack();
        foreach ($children as $process) {
            $process->stop(1);
        }
        throw $e;
    }

    $codes = [];
    foreach ($children as $process) {
        $codes[] = $process->wait();
        if ($process->getErrorOutput() !== '') {
            fwrite(STDERR, $process->getErrorOutput());
        }
    }
    sort($codes);
    $inventory = $variant->inventory()->firstOrFail();
    $orders = Order::query()->whereIn('user_id', [$first->id, $second->id])->with(['paymentAttempt', 'reservations'])->get();
    if ($codes !== ($scenario === 'stock-race' ? [0, 3] : [0, 0]) || $orders->count() !== 1
        || $orders->first()->paymentAttempt === null || $orders->first()->reservations->count() !== 1
        || $inventory->on_hand !== 10 || $inventory->reserved !== 7
        || $inventory->movements()->count() !== 2 || (int) $inventory->movements()->sum('reserved_delta') !== 7) {
        fwrite(STDERR, "$scenario reconciliation failed.\n");
        exit(1);
    }
    echo "PASS: $scenario reconciled one order, one attempt and one seven-unit hold.\n";
}
