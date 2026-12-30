<?php

namespace Tests\Feature;

use App\Actions\Roles\SaveRole;
use App\Models\OrderItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class TransactionRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        $user = User::factory()->create(['role_id' => Role::customer()->id]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function product(): Product
    {
        return Product::create([
            'title' => 'Test item', 'description' => 'Test product',
            'image' => 'https://example.test/product.jpg', 'price' => '12.34',
        ]);
    }

    private function payload(): array
    {
        return [
            'items' => [['product_id' => $this->product()->id, 'quantity' => 1]],
            'checkout_key' => (string) Str::uuid(),
            'first_name' => 'Test', 'last_name' => 'Customer',
            'shipping_address' => '123 Example Street',
        ];
    }

    public function test_same_checkout_key_is_isolated_per_customer(): void
    {
        $first = $this->customer();
        $second = $this->customer();
        $data = $this->payload();

        $this->actingAs($first, 'web')->postJson('/api/v1/orders', $data)->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->actingAs($second, 'web')->postJson('/api/v1/orders', $data)->assertCreated();

        $this->assertDatabaseHas('orders', ['user_id' => $first->id, 'checkout_key' => $data['checkout_key']]);
        $this->assertDatabaseHas('orders', ['user_id' => $second->id, 'checkout_key' => $data['checkout_key']]);
        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('order_items', 2);
    }

    public function test_failed_second_order_item_rolls_back_order_and_first_item(): void
    {
        $data = $this->payload();
        $data['items'][] = ['product_id' => $this->product()->id, 'quantity' => 2];
        $attempts = 0;
        OrderItem::creating(function () use (&$attempts): void {
            if (++$attempts === 2) {
                throw new RuntimeException('Injected second item failure');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->customer(), 'web')->postJson('/api/v1/orders', $data);
            $this->fail('Expected the injected write failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected second item failure', $exception->getMessage());
        }

        $this->assertSame(2, $attempts);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        // The listener only fails the second insert; the same key can now be retried.
        $this->postJson('/api/v1/orders', $data)->assertCreated();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 2);
    }

    public function test_failed_permission_sync_rolls_back_role_and_pivot_changes(): void
    {
        $role = Role::create(['name' => 'Test staff']);
        $permission = Permission::query()->firstOrFail();
        $role->permissions()->attach($permission->id);
        $missingId = Permission::query()->max('id') + 1;

        try {
            app(SaveRole::class)($role, 'Renamed staff', [$missingId]);
            $this->fail('Expected a foreign-key constraint failure.');
        } catch (QueryException) {
            $this->assertSame('Test staff', $role->fresh()->name);
            $this->assertEquals([$permission->id], $role->fresh()->permissions()->pluck('permissions.id')->all());
        }
    }
}
