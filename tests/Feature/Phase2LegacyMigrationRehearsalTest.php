<?php

namespace Tests\Feature;

use App\Services\Database\Phase2SchemaAudit;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase2LegacyMigrationRehearsalTest extends TestCase
{
    public function test_real_phase1_integrity_migration_preserves_legacy_rows_and_sku_preflight_detects_collision(): void
    {
        // Separate in-memory connection; never migrate or roll back the configured application database.
        $original = DB::getDefaultConnection();
        $name = 'phase2_rehearsal';
        config(['database.connections.'.$name => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ], 'passport.connection' => $name]);
        DB::setDefaultConnection($name);

        try {
            $integrity = database_path('migrations/2026_12_28_120300_add_pending_order_integrity.php');
            $paths = array_values(array_filter(glob(database_path('migrations/*.php')), fn ($path) => basename($path) < basename($integrity)));
            $this->assertSame(0, Artisan::call('migrate', [
                '--database' => $name, '--path' => $paths, '--realpath' => true, '--force' => true,
            ]));
            $db = DB::connection($name);
            $productId = $db->table('products')->insertGetId([
                'title' => 'Legacy product', 'description' => 'Old catalog', 'image' => 'old.jpg', 'price' => '12.34',
            ]);
            $orderId = $db->table('orders')->insertGetId([
                'first_name' => 'Legacy', 'last_name' => 'Shopper', 'email' => 'old@example.test',
            ]);
            $db->table('order_items')->insert([
                'order_id' => $orderId, 'product_title' => 'Historical title', 'price' => '9.87', 'quantity' => 2,
            ]);
            $legacyColumns = [];
            $capture = function () use ($db, &$legacyColumns): array {
                $result = [];
                foreach (['products', 'orders', 'order_items'] as $table) {
                    $legacyColumns[$table] ??= $db->getSchemaBuilder()->getColumnListing($table);
                    $rows = $db->table($table)->select($legacyColumns[$table])->orderBy('id')->get();
                    $result[$table] = [$rows->count(), hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
                }

                return $result;
            };

            $before = $capture();
            $this->assertSame(0, Artisan::call('migrate', [
                '--database' => $name, '--path' => [$integrity], '--realpath' => true, '--force' => true,
            ]));
            $this->assertSame($before, $capture());
            $order = $db->table('orders')->find($orderId);
            $this->assertSame('legacy_unverified', $order->status);
            $this->assertNull($order->user_id);
            $this->assertNull($order->total_minor);
            $this->assertNull($db->table('order_items')->first()->product_id);
            $this->assertNull($db->table('order_items')->first()->unit_price_minor);

            // Simulate a pre-existing conflicting SKU in a future table, not an application migration.
            $db->getSchemaBuilder()->create('product_variants', function (Blueprint $table): void {
                $table->id();
                $table->string('sku')->unique();
            });
            $db->table('product_variants')->insert(['sku' => strtolower(Phase2SchemaAudit::defaultSku($productId))]);
            $report = app(Phase2SchemaAudit::class)->inspect($db);
            $this->assertSame(1, $report['blockers']['reserved_sku_collisions']);
            $this->assertFalse($report['ready_for_manual_backfill_review']);
            $this->assertSame($before, $capture());
            $this->assertSame(1, $db->table('product_variants')->count());
        } finally {
            DB::purge($name);
            DB::setDefaultConnection($original);
        }
    }
}
