<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckoutIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function customer(?Role $role = null): User
    {
        $user = User::factory()->create(['role_id' => ($role ?? Role::customer())->id]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function product(): Product
    {
        return Product::create(['title' => 'Keyboard', 'description' => 'Mechanical', 'image' => 'https://example.test/a.jpg', 'price' => '19.99']);
    }

    private function orderData(Product $product): array
    {
        return [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'checkout_key' => (string) Str::uuid(),
            'first_name' => 'A',
            'last_name' => 'Customer',
            'shipping_address' => '123 Example Road',
        ];
    }

    public function test_server_quote_uses_integer_minor_units(): void
    {
        $product = $this->product();
        $this->postJson('/api/v1/checkout/quote', ['items' => [['product_id' => $product->id, 'quantity' => 3]]])
            ->assertOk()->assertJsonPath('data.total_minor', 5997)->assertJsonPath('data.currency', 'USD');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_client_prices_status_currency_and_bad_quantities_are_rejected(): void
    {
        $product = $this->product();
        $this->postJson('/api/v1/checkout/quote', ['items' => [['product_id' => $product->id, 'quantity' => 3, 'price' => 1]]])->assertUnprocessable();
        $this->postJson('/api/v1/checkout/quote', ['items' => [['product_id' => $product->id, 'quantity' => 0]]])->assertUnprocessable();
        $this->postJson('/api/v1/checkout/quote', ['items' => [['product_id' => $product->id, 'quantity' => 1], ['product_id' => $product->id, 'quantity' => 1]]])->assertUnprocessable();
        $this->actingAs($this->customer(), 'web')->postJson('/api/v1/orders', $this->orderData($product) + ['status' => 'paid', 'currency' => 'INR'])->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_guest_cannot_create_order(): void
    {
        $this->postJson('/api/v1/orders', $this->orderData($this->product()))->assertUnauthorized();
    }

    public function test_order_is_pending_and_repriced_at_creation_without_payment(): void
    {
        $product = $this->product();
        $data = $this->orderData($product);
        $product->update(['price' => '29.99']);
        $user = $this->customer();
        $this->actingAs($user, 'web')->postJson('/api/v1/orders', $data)
            ->assertCreated()->assertJsonPath('data.status', 'pending_payment')->assertJsonPath('data.total_minor', 8997)
            ->assertJsonPath('data.email', $user->email);
        $order = Order::firstOrFail();
        $this->assertSame($user->id, $order->user_id);
        $this->assertSame(2999, $order->orderItems()->firstOrFail()->unit_price_minor);
    }

    public function test_pending_order_key_is_idempotent_and_conflicting_reuse_is_rejected(): void
    {
        $data = $this->orderData($this->product());
        $this->actingAs($this->customer(), 'web')->postJson('/api/v1/orders', $data)->assertCreated();
        $this->postJson('/api/v1/orders', $data)->assertOk();
        $data['items'][0]['quantity'] = 2;
        $this->postJson('/api/v1/orders', $data)->assertStatus(409);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_customer_order_list_and_detail_are_owner_scoped(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $one = Order::factory()->create(['user_id' => $owner->id, 'status' => OrderStatus::PendingPayment]);
        $two = Order::factory()->create(['user_id' => $other->id, 'status' => OrderStatus::PendingPayment]);
        $legacy = Order::factory()->create(['email' => $owner->email]);
        $this->actingAs($owner, 'web')->getJson('/api/v1/orders')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/orders/'.$one->id)->assertOk();
        $this->getJson('/api/v1/orders/'.$two->id)->assertNotFound();
        $this->getJson('/api/v1/orders/'.$legacy->id)->assertNotFound();
    }

    public function test_unsafe_payment_endpoints_never_create_orders(): void
    {
        foreach (['stripe/intent', 'paypal/create', 'paypal/capture', 'razorpay/order', 'razorpay/verify'] as $path) {
            $this->postJson('/api/v1/payments/'.$path, [])->assertStatus(503);
        }
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_revenue_excludes_pending_and_legacy_totals(): void
    {
        Order::factory()->create(['status' => OrderStatus::PendingPayment, 'currency' => 'USD', 'total_minor' => 9900]);
        Order::factory()->create(['status' => OrderStatus::LegacyUnverified, 'currency' => 'USD', 'total_minor' => 9000]);
        Order::factory()->create(['status' => OrderStatus::Paid, 'currency' => 'USD', 'total_minor' => 2500]);
        $admin = $this->customer(Role::where('system_key', 'admin')->firstOrFail());
        $this->actingAs($admin, 'web')->getJson('/api/v1/chart')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.gross_minor', 2500);
    }

    public function test_missing_product_does_not_create_an_order(): void
    {
        $product = $this->product();
        $data = $this->orderData($product);
        $data['items'][] = ['product_id' => 999999, 'quantity' => 1];
        $this->actingAs($this->customer(), 'web')->postJson('/api/v1/orders', $data)->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }

    public function test_order_export_neutralizes_formula_cells(): void
    {
        $order = Order::factory()->create(['first_name' => '=1+1', 'last_name' => 'Example']);
        $order->orderItems()->create(['product_title' => '@SUM(1,2)', 'price' => '2.00', 'quantity' => 1]);
        $admin = $this->customer(Role::where('system_key', 'admin')->firstOrFail());
        $response = $this->actingAs($admin, 'web')->get('/api/v1/orders/export-csv')->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString("'@SUM(1,2)", $csv);
    }
}
