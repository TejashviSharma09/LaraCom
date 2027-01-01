<?php

namespace Tests\Feature;

use App\Actions\Auth\{CreateRegisteredUser, ResolveSocialAccount};
use App\Actions\Catalog\{DefaultVariant, SaveProduct};
use App\Actions\Inventory\ApplyInventoryMovement;
use App\Actions\Payments\{FulfillSandboxOrder, ReconcilePayment};
use App\Domain\CatalogInvalidation;
use App\Domain\Events\OrderPaid;
use App\Domain\RelayDomainEvent;
use App\DTOs\ProviderIdentity;
use App\Enums\{OrderStatus, ProductStatus, SocialProvider};
use App\Models\{Category, CommerceOutbox, DomainEffect, DomainOutbox, Order, Product, Role, User};
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB, Event, Http, Notification};
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class Phase4DomainEventsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['checkout.atomic_sandbox' => true, 'checkout.phase2_test_rules' => true,
            'payments.sandbox_enabled' => true, 'payments.stripe.account' => 'stripe-fixture',
            'payments.stripe.secret' => 'sk_test_fixture']);
        Http::preventStrayRequests();
        Notification::fake();
    }

    private function checkout(): Order
    {
        $user = User::factory()->create();
        $user->markEmailAsVerified();
        $product = Product::factory()->create(['price' => '10.00']);
        $product->forceFill(['status' => ProductStatus::Published])->save();
        $variant = app(DefaultVariant::class)->ensure($product);
        $variant->inventory()->create(['on_hand' => 10, 'reserved' => 0]);
        $id = $this->actingAs($user, 'web')->postJson('/api/v1/checkout/orders', [
            'items' => [['variant_id' => $variant->id, 'quantity' => 1]], 'checkout_key' => (string) Str::uuid(),
            'first_name' => 'Test', 'last_name' => 'User', 'shipping_address' => 'Example', 'shipping_method' => 'pickup',
            'gateway' => 'stripe',
        ])->assertCreated()->json('data.order.id');
        $order = Order::findOrFail($id);
        $order->paymentAttempt()->update(['status' => 'ready', 'provider_order_id' => 'pi_fixture', 'provider_account' => 'stripe-fixture']);
        Http::fake(['https://api.stripe.com/v1/payment_intents/pi_fixture' => Http::response([
            'id' => 'pi_fixture', 'livemode' => false, 'amount' => 1050, 'currency' => 'usd',
            'metadata' => ['laracom_reference' => $order->paymentAttempt->reference],
            'status' => 'succeeded', 'amount_received' => 1050,
        ])]);
        return $order;
    }

    public function test_payment_rollback_does_not_leave_outbox_or_receipt(): void
    {
        $order = $this->checkout();
        DB::beginTransaction();
        try {
            $this->assertSame('succeeded', app(ReconcilePayment::class)($order->paymentAttempt->id));
            $this->assertDatabaseCount('domain_outbox', 1);
            $this->assertDatabaseCount('domain_effects', 0);
        } finally {
            DB::rollBack();
        }
        $this->assertSame(OrderStatus::PendingPayment, $order->fresh()->status);
        $this->assertDatabaseCount('commerce_outbox', 0);
        $this->assertDatabaseCount('domain_outbox', 0);
        $this->artisan('laracom:relay-domain-events')->assertSuccessful();
        $this->assertDatabaseCount('domain_effects', 0);
        Notification::assertNothingSent();
    }

    public function test_paid_replay_has_one_invoice_receipt_and_audit_and_shipment_is_simulated(): void
    {
        $order = $this->checkout();
        $reconcile = app(ReconcilePayment::class);
        $this->assertSame('succeeded', $reconcile($order->paymentAttempt->id));
        $this->assertSame('succeeded', $reconcile($order->paymentAttempt->id));
        $this->assertDatabaseCount('commerce_outbox', 1);
        $this->assertDatabaseCount('domain_outbox', 1);
        $this->assertDatabaseCount('domain_effects', 0);
        // Mutable catalog price cannot change a historical invoice.
        Product::query()->whereKey($order->orderItems()->firstOrFail()->product_id)->update(['price' => '99.00']);
        $this->artisan('laracom:relay-domain-events')->assertSuccessful();
        $this->artisan('laracom:relay-domain-events')->assertSuccessful();
        $event = DomainOutbox::where('event_type', 'order_paid')->firstOrFail();
        $this->assertSame(CommerceOutbox::firstOrFail()->id, $event->payload['commerce_outbox_id']);
        $this->assertNotNull($event->processed_at);
        $invoice = DomainEffect::where('channel', 'invoice_snapshot')->firstOrFail();
        $this->assertSame(1050, $invoice->payload['total_minor']);
        $this->assertSame(1000, $invoice->payload['lines'][0]['unit_price_minor']);
        $this->assertSame(50, $invoice->payload['tax_minor']);
        $this->assertSame('sandbox', $invoice->payload['environment']);
        $this->assertDatabaseHas('domain_effects', ['channel' => 'receipt', 'status' => 'pending_delivery']);
        $this->assertDatabaseCount('domain_effects', 3);
        // Simulate replay even if the processed marker was lost.
        $event->update(['processed_at' => null]);
        $this->artisan('laracom:relay-domain-events')->assertSuccessful();
        $this->assertDatabaseCount('domain_effects', 3);

        $this->artisan('laracom:consume-commerce-outbox')->assertSuccessful();
        $admin = User::factory()->create(['role_id' => Role::where('system_key', 'admin')->firstOrFail()->id]);
        $admin->markEmailAsVerified();
        $fulfill = app(FulfillSandboxOrder::class);
        $fulfill($admin, $order->id);
        $fulfill($admin, $order->id);
        $this->artisan('laracom:relay-domain-events')->assertSuccessful();
        $this->assertDatabaseCount('domain_outbox', 2);
        $this->assertDatabaseCount('domain_effects', 5);
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertDatabaseHas('domain_effects', ['channel' => 'shipment_notice', 'status' => 'pending_delivery']);
        Notification::assertNothingSent();
    }

    public function test_listener_failure_rolls_back_effects_not_payment_and_can_retry(): void
    {
        $order = $this->checkout();
        app(ReconcilePayment::class)($order->paymentAttempt->id);
        $fail = true;
        Event::listen(OrderPaid::class, function () use (&$fail): void {
            if ($fail) {
                throw new RuntimeException('listener fixture');
            }
        });
        $this->artisan('laracom:relay-domain-events')->assertFailed();
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertDatabaseCount('domain_effects', 0);
        $row = DomainOutbox::firstOrFail();
        $this->assertSame(1, $row->attempts);
        $this->assertNull($row->processed_at);
        $this->assertTrue($row->available_at->isFuture());
        $fail = false;
        $this->artisan('laracom:relay-domain-events')->assertSuccessful();
        $this->assertDatabaseCount('domain_effects', 0);
        $this->travel(31)->seconds();
        $this->artisan('laracom:relay-domain-events')->assertSuccessful();
        $this->assertDatabaseCount('domain_effects', 3);
        $this->assertNotNull($row->fresh()->processed_at);
    }

    public function test_sandbox_off_leaves_paid_event_pending(): void
    {
        $order = $this->checkout();
        app(ReconcilePayment::class)($order->paymentAttempt->id);
        config(['payments.sandbox_enabled' => false]);
        $this->artisan('laracom:relay-domain-events')->assertSuccessful();
        $this->assertDatabaseCount('domain_effects', 0);
        $this->assertNull(DomainOutbox::firstOrFail()->processed_at);
    }

    public function test_late_capture_does_not_publish_paid_event(): void
    {
        $order = $this->checkout();
        $this->travel(16)->minutes();
        $this->assertSame('review', app(ReconcilePayment::class)($order->paymentAttempt->id));
        $this->assertDatabaseCount('domain_outbox', 0);
        $this->assertDatabaseCount('domain_effects', 0);
    }

    public function test_inventory_alert_on_crossing_only_and_replay_is_idempotent(): void
    {
        $variant = app(DefaultVariant::class)->ensure(Product::factory()->create());
        $inventory = $variant->inventory()->create(['on_hand' => 10, 'reserved' => 0]);
        $move = function (string $key, int $delta) use ($variant, $inventory): void {
            DB::transaction(function () use ($key, $delta, $variant, $inventory): void {
                $variant->newQuery()->lockForUpdate()->findOrFail($variant->id);
                $row = $inventory->newQuery()->lockForUpdate()->findOrFail($inventory->id);
                app(ApplyInventoryMovement::class)->apply($row, $key, null, $delta, 0, 'correction', 'test');
            });
        };
        $key = (string) Str::uuid();
        $move($key, -5);
        $move($key, -5);
        $move((string) Str::uuid(), -1);
        $this->assertDatabaseCount('domain_outbox', 1);
        $move((string) Str::uuid(), 6);
        $move((string) Str::uuid(), -6);
        $this->assertDatabaseCount('domain_outbox', 2);
        $this->artisan('laracom:relay-domain-events')->assertSuccessful();
        $this->assertSame(2, DomainEffect::where('channel', 'stock_alert')->count());
        $this->assertDatabaseCount('domain_effects', 4);
    }

    public function test_registration_and_social_registration_are_once_and_verification_is_preserved(): void
    {
        $this->postJson('/api/v1/register', [
            'first_name' => 'Alice', 'last_name' => 'Example', 'email' => 'alice@example.test',
            'password' => 'Strong-Test-Pass!123', 'password_confirmation' => 'Strong-Test-Pass!123',
        ])->assertCreated();
        $user = User::where('email', 'alice@example.test')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);
        $identity = new ProviderIdentity(SocialProvider::Google, 'fixture', 'social@example.test', 'Social User');
        $social = app(ResolveSocialAccount::class)->signIn($identity);
        $this->assertSame($social->id, app(ResolveSocialAccount::class)->signIn($identity)->id);
        Notification::assertSentTo($social, VerifyEmail::class);
        $this->assertSame(2, DomainOutbox::where('event_type', 'user_registered')->count());
        $this->artisan('laracom:relay-domain-events')->assertSuccessful();
        $this->assertDatabaseCount('domain_effects', 2);
    }

    public function test_registration_rollback_never_sends_verification_or_records_domain_event(): void
    {
        DB::beginTransaction();
        try {
            app(CreateRegisteredUser::class)([
                'first_name' => 'Rollback', 'last_name' => 'User', 'email' => 'rollback@example.test',
                'password' => 'Strong-Test-Pass!123', 'role_id' => Role::customer()->id,
            ]);
            Notification::assertNothingSent();
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseMissing('users', ['email' => 'rollback@example.test']);
        $this->assertDatabaseCount('domain_outbox', 0);
        Notification::assertNothingSent();
    }

    public function test_catalog_observer_and_bulk_pivot_path_invalidate_only_after_commit(): void
    {
        $product = Product::factory()->create();
        Cache::put(CatalogInvalidation::KEY, 'old', 600);
        DB::beginTransaction();
        try {
            $product->update(['title' => 'Rolled back']);
            $this->assertSame('old', Cache::get(CatalogInvalidation::KEY));
        } finally {
            DB::rollBack();
        }
        $this->assertSame('old', Cache::get(CatalogInvalidation::KEY));
        DB::transaction(fn () => $product->fresh()->update(['title' => 'Committed']));
        $this->assertNull(Cache::get(CatalogInvalidation::KEY));

        Cache::put(CatalogInvalidation::KEY, 'bulk', 600);
        DB::transaction(function () use ($product): void {
            Product::whereKey($product->id)->update(['title' => 'Bulk SQL']);
            // Explicit contract for query-builder updates; no model events are fired.
            app(CatalogInvalidation::class)->afterCommit();
            $this->assertSame('bulk', Cache::get(CatalogInvalidation::KEY));
        });
        $this->assertNull(Cache::get(CatalogInvalidation::KEY));

        $category = Category::create(['name' => 'Events', 'slug' => 'events']);
        Cache::put(CatalogInvalidation::KEY, 'pivot', 600);
        // Disable Eloquent event dispatch to demonstrate that pivot sync has its own hook.
        Product::withoutEvents(fn () => app(SaveProduct::class)($product->fresh(), ['category_ids' => [$category->id]]));
        $this->assertTrue($product->categories()->whereKey($category->id)->exists());
        $this->assertNull(Cache::get(CatalogInvalidation::KEY));
    }

    public function test_poison_event_is_bounded_and_does_not_starve_next_event(): void
    {
        $bad = DomainOutbox::create(['event_key' => 'bad:1', 'event_type' => 'unknown',
            'subject_id' => 1, 'payload' => [], 'available_at' => now()]);
        $good = DomainOutbox::create(['event_key' => 'test:2', 'event_type' => 'user_registered',
            'subject_id' => 2, 'payload' => [], 'available_at' => now()]);
        for ($i = 0; $i < RelayDomainEvent::MAX_ATTEMPTS; $i++) {
            $this->artisan('laracom:relay-domain-events')->assertFailed();
            $this->travel(10)->minutes();
        }
        $this->assertNotNull($bad->fresh()->failed_at);
        $this->assertNotNull($good->fresh()->processed_at);
        $this->assertSame(5, $bad->fresh()->attempts);
        $this->artisan('laracom:relay-domain-events')->assertSuccessful();
    }
}
