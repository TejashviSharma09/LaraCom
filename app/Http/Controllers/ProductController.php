<?php

namespace App\Http\Controllers;

use App\Actions\Catalog\ChangeProductStatus;
use App\Actions\Catalog\SaveProduct;
use App\Enums\ProductStatus;
use App\Http\Requests\ProductCreateRequest;
use App\Http\Requests\ProductUpdateRequest;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Product::class);
        $filters = $request->validate(['category_id' => ['sometimes', 'integer', 'min:1'], 'brand_id' => ['sometimes', 'integer', 'min:1'], 'sort' => ['sometimes', 'in:newest,price_asc,price_desc'], 'page'=>['sometimes','integer','between:1,1000'], 'locale'=>['sometimes','in:en,hi,fr'], 'search'=>['sometimes','string','max:100']]);
        $query = Product::query()->visible()->with(['brand', 'categories', 'translations']);
        if (isset($filters['brand_id'])) { $query->where('brand_id', $filters['brand_id']); }
        if (isset($filters['category_id'])) {
            $ids = [(int) $filters['category_id']];
            $frontier = $ids;
            for ($depth = 0; $depth < 8 && $frontier; $depth++) {
                $frontier = Category::query()->whereNull('archived_at')->whereIn('parent_id', $frontier)->limit(501)->pluck('id')->map(fn ($id) => (int) $id)->diff($ids)->values()->all();
                $ids = array_merge($ids, $frontier);
                if (count($ids) > 500) { throw ValidationException::withMessages(['category_id' => 'Category filter is too broad.']); }
            }
            $query->whereHas('categories', fn ($q) => $q->whereNull('categories.archived_at')->whereIn('categories.id', $ids));
        }
        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('title', 'like', '%'.$search.'%')
                ->orWhereHas('translations', fn ($t) => $t->where('locale', $filters['locale'] ?? app()->getLocale())
                    ->where('name', 'like', '%'.$search.'%')));
        }
        $sort = $filters['sort'] ?? 'newest';
        if ($sort === 'price_asc') { $query->orderBy('price')->orderBy('id'); }
        elseif ($sort === 'price_desc') { $query->orderByDesc('price')->orderByDesc('id'); }
        else { $query->orderByDesc('id'); }
        $page=(int)($filters['page']??1);
        $dimensions=['category_id'=>(int)($filters['category_id']??0),'brand_id'=>(int)($filters['brand_id']??0),
            'locale'=>$filters['locale']??app()->getLocale(),'sort'=>$sort];
        // Arbitrary search terms are not cached, preventing unbounded cache cardinality.
        if ($search !== '') {
            return ProductResource::collection($query->paginate(15, ['*'], 'page', $page)->withQueryString());
        }
        return ProductResource::collection(app(\App\Services\CatalogCache::class)->page('products',$dimensions,$page,15,
            fn()=>$query->paginate(15,['*'],'page',$page)));
    }

    public function show(Product $product)
    {
        abort_unless($product->isVisible(), 404);
        return new ProductResource(app(\App\Services\CatalogCache::class)->remember('product',['id'=>$product->id,'locale'=>app()->getLocale(),'currency'=>'USD'],
            fn()=>$product->load(['brand', 'categories', 'translations', 'media', 'variants' => fn ($q) => $q->where('active', true)->with(['options','inventory'])])));
    }

    public function staff()
    {
        Gate::authorize('create', Product::class);
        return ProductResource::collection(Product::query()->with(['brand', 'categories', 'translations'])->orderByDesc('id')->paginate(15));
    }

    public function staffDetail(Product $product): ProductResource
    {
        Gate::authorize('update', $product);
        return new ProductResource($product->load(['brand', 'categories', 'media', 'variants.options', 'variants.inventory']));
    }

    public function store(ProductCreateRequest $request, SaveProduct $save)
    {
        return (new ProductResource($save(null, $request->validated())))->response()->setStatusCode(201);
    }

    public function update(ProductUpdateRequest $request, Product $product, SaveProduct $save)
    {
        return new ProductResource($save($product, $request->validated()));
    }

    public function transition(Request $request, Product $product, ChangeProductStatus $change)
    {
        Gate::authorize('update', $product);
        $data = $request->validate(['status' => ['required', Rule::enum(ProductStatus::class)]]);
        return new ProductResource($change($product, ProductStatus::from($data['status'])));
    }

    public function destroy(Product $product, ChangeProductStatus $change)
    {
        Gate::authorize('delete', $product);
        $change($product, ProductStatus::Archived);
        return response()->noContent();
    }
}
