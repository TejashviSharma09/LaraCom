<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase5CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_search_excludes_archived_and_bounds_input(): void
    {
        config(['catalog_cache.enabled' => true, 'catalog_cache.store' => 'array']);
        $target = Product::factory()->create(['title' => 'Mountain jacket']);
        Product::factory()->create(['title' => 'Mountain private', 'status' => 'archived']);
        Product::factory()->create(['title' => 'City shoes']);
        $this->getJson('/api/v1/products?search=Mountain')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $target->id);
        $this->getJson('/api/v1/products?search=City')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/products?search='.str_repeat('a', 101))->assertUnprocessable();
    }
}
