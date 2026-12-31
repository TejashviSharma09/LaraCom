<?php
namespace Tests\Feature;

use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2CatalogTest extends TestCase
{
    use RefreshDatabase;
    private function admin(): User
    {
        $user = User::factory()->create(['role_id' => Role::where('system_key', 'admin')->firstOrFail()->id]);
        $user->markEmailAsVerified();
        return $user;
    }
    public function test_lifecycle_visibility_and_restricted_taxonomy(): void
    {
        $this->actingAs($this->admin(), 'web');
        $brand = $this->postJson('/api/v1/brands', ['name' => 'Brand', 'slug' => 'brand'])->assertCreated()->json('id');
        $root = $this->postJson('/api/v1/categories', ['name' => 'Root', 'slug' => 'root'])->assertCreated()->json('id');
        $child = $this->postJson('/api/v1/categories', ['name' => 'Child', 'slug' => 'child', 'parent_id' => $root])->assertCreated()->json('id');
        $this->putJson('/api/v1/categories/'.$root, ['name' => 'Root', 'slug' => 'root', 'parent_id' => $child])->assertUnprocessable();
        $this->postJson('/api/v1/brands', ['name' => 'Duplicate', 'slug' => 'brand'])->assertUnprocessable();
        $id = $this->postJson('/api/v1/products', ['title' => 'New', 'description' => 'Demo', 'image' => 'https://example.test/a.png', 'price' => '19.99', 'brand_id' => $brand, 'category_ids' => [$child]])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/products/'.$id)->assertNotFound();
        $this->getJson('/api/v1/catalog/staff/products')->assertOk()->assertJsonPath('data.0.status', 'draft');
        $this->patchJson('/api/v1/catalog/products/'.$id.'/status', ['status' => 'published'])->assertOk();
        $this->getJson('/api/v1/products?category_id='.$root)->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson('/api/v1/brands/'.$brand)->assertConflict();
        $this->deleteJson('/api/v1/products/'.$id)->assertNoContent();
        $this->assertDatabaseHas('products', ['id' => $id, 'status' => 'archived']);
        $this->getJson('/api/v1/products/'.$id)->assertNotFound();
        $this->patchJson('/api/v1/catalog/products/'.$id.'/status', ['status' => 'published'])->assertUnprocessable();
    }
    public function test_customer_cannot_mutate_catalog_and_old_products_remain_visible(): void
    {
        $customer = User::factory()->create();
        $customer->markEmailAsVerified();
        $this->actingAs($customer, 'web');
        $product = Product::factory()->create();
        $this->getJson('/api/v1/products/'.$product->id)->assertOk();
        $this->getJson('/api/v1/catalog/staff/products')->assertForbidden();
        $this->postJson('/api/v1/categories', ['name' => 'X', 'slug' => 'x'])->assertForbidden();
    }
}
