<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthorizationAndCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function verified(?Role $role = null): User
    {
        $user = User::factory()->create(['role_id' => ($role ?? Role::customer())->id]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function admin(): User
    {
        return $this->verified(Role::where('system_key', 'admin')->firstOrFail());
    }

    private function productData(array $overrides = []): array
    {
        return array_merge(['title' => 'Keyboard', 'description' => 'Mechanical keyboard', 'image' => 'https://example.test/img.jpg', 'price' => '49.99'], $overrides);
    }

    public function test_customer_has_no_staff_authority_even_if_first_role(): void
    {
        $user = $this->verified();
        $this->assertFalse($user->isAdministrator());
        $this->actingAs($user, 'web')->getJson('/api/v1/users')->assertForbidden();
        $this->getJson('/api/v1/roles')->assertForbidden();
        $this->getJson('/api/v1/permissions')->assertForbidden();
        $this->getJson('/api/v1/chart')->assertForbidden();
        $this->postJson('/api/v1/products', $this->productData())->assertForbidden();
    }

    public function test_product_editor_cannot_manage_users_roles_or_revenue(): void
    {
        $role = Role::create(['name' => 'Catalog staff']);
        $role->permissions()->attach(Permission::where('name', 'edit_products')->value('id'));
        $this->actingAs($this->verified($role), 'web')->postJson('/api/v1/products', $this->productData())->assertCreated();
        $this->postJson('/api/v1/users', [])->assertForbidden();
        $this->postJson('/api/v1/roles', [])->assertForbidden();
        $this->getJson('/api/v1/chart')->assertForbidden();
        $this->getJson('/api/v1/orders/export-csv')->assertForbidden();
    }

    public function test_admin_cannot_modify_system_roles_or_assign_admin_role_via_api(): void
    {
        $admin = $this->admin();
        $customer = $this->verified();
        $this->actingAs($admin, 'web')->putJson('/api/v1/roles/'.Role::customer()->id, [
            'name' => 'Elevated', 'permissions' => [],
        ])->assertForbidden();
        $this->deleteJson('/api/v1/roles/'.$admin->role_id)->assertForbidden();
        $this->putJson('/api/v1/users/'.$customer->id, ['role_id' => $admin->role_id])
            ->assertUnprocessable()->assertJsonValidationErrors('role_id');
        $this->deleteJson('/api/v1/users/'.$admin->id)->assertForbidden();
    }

    public function test_role_creation_and_permission_sync_are_validated(): void
    {
        $this->actingAs($this->admin(), 'web');
        $id = Permission::where('name', 'edit_products')->value('id');
        $this->postJson('/api/v1/roles', ['name' => 'Catalog manager', 'permissions' => [$id, $id]])
            ->assertUnprocessable();
        $this->postJson('/api/v1/roles', ['name' => 'Catalog manager', 'permissions' => [$id]])
            ->assertCreated();
        $role = Role::where('name', 'Catalog manager')->firstOrFail();
        $this->assertSame(1, $role->permissions()->count());
        $this->putJson('/api/v1/roles/'.$role->id, ['name' => 'Catalog manager', 'permissions' => []])->assertOk();
        $this->assertSame(0, $role->permissions()->count());
        $this->postJson('/api/v1/roles', ['name' => 'ADMIN', 'permissions' => []])->assertUnprocessable();
    }

    public function test_role_in_use_cannot_be_deleted(): void
    {
        $role = Role::create(['name' => 'Assigned']);
        $this->verified($role);
        $this->actingAs($this->admin(), 'web')->deleteJson('/api/v1/roles/'.$role->id)->assertStatus(409);
        $this->assertModelExists($role);
    }

    public function test_product_validation_and_bindings(): void
    {
        $this->actingAs($this->admin(), 'web');
        $this->postJson('/api/v1/products', $this->productData(['price' => '-0.01']))->assertUnprocessable();
        $this->postJson('/api/v1/products', $this->productData(['image' => 'javascript:alert(1)']))->assertUnprocessable();
        $this->postJson('/api/v1/products', $this->productData())->assertCreated();
        $product = Product::firstOrFail();
        $this->putJson('/api/v1/products/'.$product->id, ['price' => '3.14159'])->assertUnprocessable();
        $this->putJson('/api/v1/products/'.$product->id, ['price' => '12.00'])->assertOk();
        $this->putJson('/api/v1/products/999999', ['price' => '12.00'])->assertNotFound();
    }

    public function test_upload_rejects_unprivileged_users(): void
    {
        Storage::fake('public');

        $this->actingAs($this->verified(), 'web')
            ->postJson('/api/v1/upload', [
                'image' => UploadedFile::fake()->create('bad.php', 1),
            ])
            ->assertForbidden();

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_upload_rejects_non_images(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin(), 'web')
            ->postJson('/api/v1/upload', [
                'image' => UploadedFile::fake()->create('bad.php', 1),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_authorized_image_upload_uses_public_product_path(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin(), 'web');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aOR4AAAAASUVORK5CYII=');
        $response = $this->postJson('/api/v1/upload', ['image' => UploadedFile::fake()->createWithContent('pixel.png', $png)])->assertCreated();
        $url = $response->json('url');
        $this->assertStringStartsWith('/storage/products/', $url);
        Storage::disk('public')->assertExists(substr($url, strlen('/storage/')));
    }
}
