<?php

namespace Tests\Feature;

use App\Actions\Catalog\DefaultVariant;
use App\Actions\Checkout\CreateAtomicCheckout;
use App\Actions\Inventory\AdjustInventory;
use App\DTOs\AtomicCheckoutData;
use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class Phase3AtomicCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/checkout/orders';

    protected function setUp(): void
    {
        parent::setUp();
        config(['checkout.atomic_sandbox' => true, 'checkout.phase2_test_rules' => true]);
    }

    private function customer(): User
    {
        $user = User::factory()->create();
        $user->markEmailAsVerified();

        return $user;
    }

    private function variant(int $stock = 10, bool $published = true): ProductVariant
    {
        $product = Product::factory()->create(['price' => '10.00']);
        if ($published) {
            $product->forceFill(['status' => ProductStatus::Published])->save();
        }
        $variant = app(DefaultVariant::class)->ensure($product);
        $admin = User::factory()->create(['role_id' => Role::where('system_key', 'admin')->firstOrFail()->id]);
        $admin->markEmailAsVerified();
        app(AdjustInventory::class)($admin, $variant, (string) Str::uuid(), $stock, 'opening', null);

        return $variant;
    }

    private function payload(ProductVariant $variant): array
    {
        return [
            'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
            'checkout_key' => (string) Str::uuid(),
            'first_name' => 'Test', 'last_name' => 'Customer',
            'shipping_address' => 'Example address',
            'shipping_method' => 'pickup', 'gateway' => 'stripe',
        ];
    }

    public function test_checkout_creates_one_snapshot_hold_and_attempt_and_replays_without_repricing(): void
    {
        $variant = $this->variant();
        $second = $this->variant();
        $user = $this->customer();
        $data = $this->payload($variant);
        $data['items'][] = ['variant_id' => $second->id, 'quantity' => 1];
        $data['shipping_method'] = 'test_shipping';

        $response = $this->actingAs($user, 'web')->postJson(self::URL, $data)->assertCreated()
            ->assertJsonPath('data.order.status', 'pending_payment')
            ->assertJsonPath('data.pricing.subtotal_minor', 3000)
            ->assertJsonPath('data.pricing.tax_minor', 150)
            ->assertJsonPath('data.pricing.shipping_minor', 500)
            ->assertJsonPath('data.payment_attempt.amount_minor', 3650)
            ->assertJsonPath('data.order.total_minor', 3650)
            ->assertJsonPath('data.payable', false);
        $id = $response->json('data.order.id');
        $reference = $response->json('data.payment_attempt.reference');
        $variant->update(['price_minor' => 9999, 'active' => false]);
        $data['items'] = array_reverse($data['items']);
        $this->postJson(self::URL, $data)->assertOk()
            ->assertJsonPath('data.order.id', $id)
            ->assertJsonPath('data.payment_attempt.reference', $reference)
            ->assertJsonPath('data.order.total_minor', 3650);
        $data['gateway'] = 'paypal';
        $this->postJson(self::URL, $data)->assertConflict();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 2);
        $this->assertDatabaseCount('payment_attempts', 1);
        $this->assertDatabaseCount('reservations', 2);
        $this->assertDatabaseCount('inventory_movements', 4);
        $this->assertDatabaseHas('inventories', ['variant_id' => $variant->id, 'on_hand' => 10, 'reserved' => 2]);
        $this->assertDatabaseHas('inventories', ['variant_id' => $second->id, 'on_hand' => 10, 'reserved' => 1]);
        $this->assertSame(3650, PaymentAttempt::firstOrFail()->pricing_snapshot['total_minor']);
    }

    public function test_insufficient_second_line_creates_no_checkout(): void
    {
        $first = $this->variant();
        $second = $this->variant(1);
        $data = $this->payload($first);
        $data['items'][] = ['variant_id' => $second->id, 'quantity' => 2];
        $this->actingAs($this->customer(), 'web')->postJson(self::URL, $data)->assertUnprocessable();
        foreach (['orders', 'order_items', 'reservations', 'payment_attempts'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventories', ['variant_id' => $first->id, 'reserved' => 0]);
    }

    public function test_failure_after_stock_hold_rolls_back_every_write(): void
    {
        $variant = $this->variant();
        $user = $this->customer();
        PaymentAttempt::creating(static function (): never {
            throw new RuntimeException('Injected attempt write failure.');
        });
        try {
            app(CreateAtomicCheckout::class)($user, AtomicCheckoutData::fromArray($this->payload($variant)));
            $this->fail('Expected injected exception.');
        } catch (RuntimeException $e) {
            $this->assertSame('Injected attempt write failure.', $e->getMessage());
        }
        foreach (['orders', 'order_items', 'reservations', 'payment_attempts'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('inventories', ['variant_id' => $variant->id, 'reserved' => 0]);
    }

    public function test_expiry_releases_once_preserves_history_and_key(): void
    {
        $variant = $this->variant();
        $data = $this->payload($variant);
        $this->actingAs($this->customer(), 'web')->postJson(self::URL, $data)->assertCreated();
        $this->postJson(self::URL, $this->payload($variant))->assertConflict();
        $this->artisan('laracom:expire-checkouts')->assertSuccessful();
        $this->assertDatabaseHas('reservations', ['status' => 'held']);
        $this->travel(16)->minutes();
        $this->artisan('laracom:expire-checkouts')->assertSuccessful();
        $this->artisan('laracom:expire-checkouts')->assertSuccessful();
        $this->assertDatabaseHas('orders', ['status' => 'expired']);
        $this->assertDatabaseHas('payment_attempts', ['status' => 'expired']);
        $this->assertDatabaseHas('reservations', ['status' => 'expired']);
        $this->assertDatabaseHas('inventories', ['variant_id' => $variant->id, 'on_hand' => 10, 'reserved' => 0]);
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->postJson(self::URL, $data)->assertOk()->assertJsonPath('data.order.status', 'expired');
        $this->postJson(self::URL, $this->payload($variant))->assertCreated();
    }

    public function test_principal_address_and_guards(): void
    {
        $variant = $this->variant();
        $data = $this->payload($variant);
        $this->postJson(self::URL, $data)->assertUnauthorized();
        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified, 'web')->postJson(self::URL, $data)->assertForbidden();
        $owner = $this->customer();
        $other = $this->customer();
        $address = $other->addresses()->create([
            'line1' => 'Other', 'city' => 'City', 'region' => 'CA', 'postal_code' => '12345', 'country' => 'US',
        ]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($owner, 'web');
        $foreign = $data;
        unset($foreign['shipping_address']);
        $foreign['address_id'] = $address->id;
        $this->postJson(self::URL, $foreign)->assertNotFound();
        $this->postJson(self::URL, $data + ['total_minor' => 1])->assertUnprocessable();
        $this->postJson(self::URL, $data + ['coupon' => 'TEN'])->assertUnprocessable();
        config(['checkout.atomic_sandbox' => false]);
        $this->postJson(self::URL, $data)->assertStatus(503);
        config(['checkout.atomic_sandbox' => true]);
        $this->postJson(self::URL, $data)->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->actingAs($other, 'web')->getJson('/api/v1/orders/'.Order::firstOrFail()->id)->assertNotFound();
        // Same key is independent for another verified principal.
        $this->postJson(self::URL, $data)->assertCreated();
        $this->assertDatabaseCount('payment_attempts', 2);
        $this->postJson('/api/v1/payments/stripe/intent', [])->assertStatus(503);
    }

    public function test_legacy_unreviewed_catalog_and_legacy_checkout_keys_cannot_be_reused(): void
    {
        $variant = $this->variant(published: false);
        $data = $this->payload($variant);
        $this->actingAs($this->customer(), 'web')->postJson(self::URL, $data)->assertUnprocessable();
        $legacy = $data;
        unset($legacy['gateway'], $legacy['shipping_method']);
        $this->postJson('/api/v1/orders', $legacy)->assertCreated();
        $variant->product->forceFill(['status' => ProductStatus::Published])->save();
        $this->postJson(self::URL, $data)->assertConflict();
        $this->assertDatabaseCount('payment_attempts', 0);
        $this->assertDatabaseCount('reservations', 0);
    }
}
