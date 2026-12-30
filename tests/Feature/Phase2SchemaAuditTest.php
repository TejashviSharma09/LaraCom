<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\Database\Phase2SchemaAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase2SchemaAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_preserves_legacy_and_pending_orders(): void
    {
        $user = User::factory()->create();
        $user->markEmailAsVerified();
        $product = Product::factory()->create(['price' => '19.99']);
        // Same email as a current user is not evidence of historical ownership.
        $legacyId = DB::table('orders')->insertGetId([
            'first_name' => 'Historical', 'last_name' => 'Customer', 'email' => $user->email,
        ]);
        DB::table('order_items')->insert([
            'order_id' => $legacyId, 'product_title' => 'Old display title', 'price' => '5.12', 'quantity' => 2,
        ]);
        $this->actingAs($user, 'web')->postJson('/api/v1/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'checkout_key' => (string) Str::uuid(), 'first_name' => 'New', 'last_name' => 'Customer',
            'shipping_address' => 'Test Address',
        ])->assertCreated()->assertJsonPath('data.total_minor', 5997);

        $audit = app(Phase2SchemaAudit::class);
        $beforeRows = $this->commerceRows();
        $before = $audit->inspect(DB::connection());
        $this->artisan('laracom:phase2-audit', ['--confirm-snapshot' => true])->assertSuccessful();
        $after = $audit->inspect(DB::connection());

        $this->assertSame($beforeRows, $this->commerceRows());
        $this->assertSame($before['legacy_snapshots'], $after['legacy_snapshots']);
        $this->assertSame($before['dry_run'], $after['dry_run']);
        $this->assertSame(1, $after['dry_run']['candidate_products']);
        $this->assertSame(0, $after['dry_run']['variants_written']);
        $this->assertSame(2, $after['legacy_snapshots']['orders']['count']);
        $this->assertSame(2, $after['legacy_snapshots']['order_items']['count']);
        $this->assertSame(1, $after['review_counts']['legacy_without_owner']);
        $this->assertSame(1, $after['review_counts']['items_without_minor_price']);
        $this->assertTrue($after['ready_for_manual_backfill_review']);
        $this->assertDatabaseHas('orders', ['id' => $legacyId, 'user_id' => null, 'status' => 'legacy_unverified', 'total_minor' => null]);
        $this->assertDatabaseHas('order_items', ['order_id' => $legacyId, 'product_id' => null, 'unit_price_minor' => null]);
        $this->assertDatabaseHas('orders', ['status' => 'pending_payment', 'total_minor' => 5997]);
        $this->assertStringNotContainsString($user->email, json_encode($after));
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('product_variants'));
    }

    public function test_blockers_are_reported_without_repairing_records(): void
    {
        Product::factory()->create(['price' => '0.00']);
        $id = DB::table('orders')->insertGetId([
            'first_name' => 'Broken', 'last_name' => 'Fixture', 'email' => 'broken@example.test',
            'status' => 'pending_payment', 'total_minor' => 1,
        ]);
        DB::table('orders')->insert([
            'first_name' => 'Unverified', 'last_name' => 'Paid', 'email' => 'paid@example.test', 'status' => 'paid',
        ]);
        $before = $this->commerceRows();
        $report = app(Phase2SchemaAudit::class)->inspect(DB::connection());
        $this->assertSame(1, $report['blockers']['invalid_product_prices']);
        $this->assertSame(1, $report['blockers']['pending_missing_metadata']);
        $this->assertSame(1, $report['blockers']['pending_total_or_line_count_mismatch']);
        $this->assertSame(1, $report['blockers']['paid_orders_require_external_reconciliation']);
        $this->assertFalse($report['ready_for_manual_backfill_review']);
        $this->artisan('laracom:phase2-audit', ['--confirm-snapshot' => true])->assertFailed();
        $this->assertSame($before, $this->commerceRows());
        $this->assertDatabaseHas('orders', ['id' => $id, 'total_minor' => 1]);
    }

    public function test_explicit_snapshot_confirmation_and_deterministic_sku(): void
    {
        $this->artisan('laracom:phase2-audit')->assertFailed();
        $this->assertSame('LEGACY-P123', Phase2SchemaAudit::defaultSku(123));
        $this->assertNotSame(Phase2SchemaAudit::defaultSku(123), Phase2SchemaAudit::defaultSku(124));
    }

    private function commerceRows(): array
    {
        $rows = [];
        foreach (['products', 'orders', 'order_items'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $rows;
    }
}
