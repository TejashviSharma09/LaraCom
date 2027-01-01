<?php
namespace Tests\Feature;
use App\Models\{Product,Category};
use App\Services\CatalogCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class Phase4CatalogCacheTest extends TestCase {
    use RefreshDatabase;
    public function test_cache_dimensions_and_invalidation_after_commit(): void {
        config(['catalog_cache.enabled'=>true,'catalog_cache.store'=>'array']);
        $cache=app(CatalogCache::class);$reads=0;$loader=function() use(&$reads){return ++$reads;};
        $this->assertSame(1,$cache->remember('test',['locale'=>'en'],$loader));
        $this->assertSame(1,$cache->remember('test',['locale'=>'en'],$loader));
        $this->assertSame(2,$cache->remember('test',['locale'=>'hi'],$loader));
        DB::beginTransaction();Product::factory()->create();DB::rollBack();
        $this->assertSame(1,$cache->remember('test',['locale'=>'en'],$loader));
        DB::transaction(fn()=>Product::factory()->create());
        $this->assertSame(3,$cache->remember('test',['locale'=>'en'],$loader));
    }
    public function test_catalog_public_visibility_and_cache_update(): void {
        config(['catalog_cache.enabled'=>true,'catalog_cache.store'=>'array']);
        $p=Product::factory()->create(['title'=>'before']);
        $this->getJson('/api/v1/products/'.$p->id)->assertOk()->assertJsonPath('data.title','before');
        $p->update(['title'=>'after']);
        $this->getJson('/api/v1/products/'.$p->id)->assertOk()->assertJsonPath('data.title','after');
        $p->forceFill(['status'=>'archived'])->save();
        $this->getJson('/api/v1/products/'.$p->id)->assertNotFound();
        Category::create(['name'=>'one','slug'=>'one']);
        $this->getJson('/api/v1/categories?page=1')->assertOk()->assertJsonPath('data.0.name','one');
    }
}
