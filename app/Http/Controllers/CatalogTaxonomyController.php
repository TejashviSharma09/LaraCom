<?php
namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CatalogTaxonomyController extends Controller
{
    public function brands(Request $request) {
        $page=(int)($request->validate(['page'=>'sometimes|integer|between:1,1000'])['page']??1);
        return app(\App\Services\CatalogCache::class)->page('brands',[],$page,30,fn()=>Brand::query()->whereNull('archived_at')->orderBy('id')->paginate(30,['*'],'page',$page));
    }
    public function categories(Request $request)
    {
        $locale = $request->query('locale', app()->getLocale());
        if (! is_string($locale) || ! in_array($locale, ['en','hi','fr'], true)) { $locale = 'en'; }
        $page=(int)($request->validate(['page'=>'sometimes|integer|between:1,1000'])['page']??1);
        return app(\App\Services\CatalogCache::class)->page('categories',['locale'=>$locale],$page,30,
            fn()=>Category::query()->whereNull('archived_at')->with(['translations'=>fn ($q)=>$q->where('locale',$locale)])->orderBy('id')
            ->paginate(30,['*'],'page',$page)->through(fn ($c)=>['id'=>$c->id,'parent_id'=>$c->parent_id,'slug'=>$c->slug,'name'=>$c->translations->first()?->name ?? $c->name]));
    }

    public function storeBrand(Request $request) { return response()->json($this->saveBrand($request, new Brand), 201); }
    public function updateBrand(Request $request, Brand $brand) { return $this->saveBrand($request, $brand); }
    public function storeCategory(Request $request) { return response()->json($this->saveCategory($request, new Category), 201); }
    public function updateCategory(Request $request, Category $category) { return $this->saveCategory($request, $category); }

    private function rules(string $table, ?int $id): array
    {
        $unique = Rule::unique($table, 'slug');
        if ($id !== null) { $unique->ignore($id); }
        return ['name' => ['required', 'string', 'max:120'], 'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $unique]];
    }

    private function saveBrand(Request $request, Brand $brand): Brand
    {
        Gate::authorize('create', Product::class);
        $data = $request->validate($this->rules('brands', $brand->id));
        return DB::transaction(function () use ($brand, $data) {
            $brand = $brand->exists ? Brand::query()->lockForUpdate()->findOrFail($brand->id) : $brand;
            abort_if($brand->archived_at !== null, 409);
            if ($brand->exists && $brand->slug !== $data['slug']) { throw ValidationException::withMessages(['slug'=>'Slug is immutable.']); }
            $brand->fill($data)->save();
            return $brand;
        }, 3);
    }

    private function saveCategory(Request $request, Category $category): Category
    {
        Gate::authorize('create', Product::class);
        $data = $request->validate($this->rules('categories', $category->id) + ['parent_id' => ['nullable', 'integer', 'min:1']]);
        return DB::transaction(function () use ($category, $data) {
            // Serialize existing tree changes and validate every parent chain, including moved descendants.
            $tree = Category::query()->orderBy('id')->lockForUpdate()->limit(5001)->get()->keyBy('id');
            abort_if($tree->count() > 5000, 409, 'Category tree requires offline maintenance.');
            $category = $category->exists ? $tree->get($category->id) : $category;
            abort_if(! $category || $category->archived_at !== null, 409);
            if ($category->exists && $category->slug !== $data['slug']) { throw ValidationException::withMessages(['slug'=>'Slug is immutable.']); }
            $parent = $data['parent_id'] ?? null;
            $node = $category->id ?? 0;
            if ($parent !== null && (! $tree->has($parent) || $tree->get($parent)->archived_at !== null)) {
                throw ValidationException::withMessages(['parent_id' => 'Parent is unavailable.']);
            }
            $parents = $tree->map(fn ($c) => $c->parent_id)->all();
            $parents[$node] = $parent;
            foreach (array_keys($parents) as $id) {
                $seen = [];
                for ($cursor = $id; $cursor !== null; $cursor = $parents[$cursor] ?? null) {
                    if (isset($seen[$cursor]) || count($seen) >= 9) {
                        throw ValidationException::withMessages(['parent_id' => 'Cycle or maximum category depth exceeded.']);
                    }
                    $seen[$cursor] = true;
                }
            }
            $category->fill($data + ['parent_id' => null])->save();
            return $category;
        }, 3);
    }

    public function archiveBrand(Brand $brand)
    {
        Gate::authorize('create', Product::class);
        DB::transaction(function () use ($brand): void {
            $brand = Brand::query()->lockForUpdate()->findOrFail($brand->id);
            abort_if($brand->products()->exists(), 409, 'Brand is referenced.');
            $brand->forceFill(['archived_at' => now()])->save();
        }, 3);
        return response()->noContent();
    }

    public function archiveCategory(Category $category)
    {
        Gate::authorize('create', Product::class);
        DB::transaction(function () use ($category): void {
            $category = Category::query()->lockForUpdate()->findOrFail($category->id);
            abort_if($category->products()->exists() || $category->children()->exists(), 409, 'Category is referenced.');
            $category->forceFill(['archived_at' => now()])->save();
        }, 3);
        return response()->noContent();
    }
}
