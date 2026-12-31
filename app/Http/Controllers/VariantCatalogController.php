<?php
namespace App\Http\Controllers;

use App\Actions\Catalog\DefaultVariant;
use App\Enums\ProductStatus;
use App\Http\Requests\ImageCreateRequest;
use App\Jobs\RemoveDetachedProductMedia;
use App\Models\AttributeOption;
use App\Models\CatalogAttribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class VariantCatalogController extends Controller
{
    public function attributes() { return CatalogAttribute::query()->with('options')->orderBy('id')->paginate(30); }

    public function storeAttribute(Request $request)
    {
        Gate::authorize('create', Product::class);
        return response()->json(CatalogAttribute::create($request->validate(['code' => ['required','regex:/^[a-z0-9-]+$/D','max:64','unique:attributes,code'],'name'=>['required','string','max:120']])), 201);
    }

    public function storeOption(Request $request, CatalogAttribute $attribute)
    {
        Gate::authorize('create', Product::class);
        $data = $request->validate(['code' => ['required','regex:/^[a-z0-9-]+$/D','max:64',Rule::unique('attribute_options','code')->where('attribute_id',$attribute->id)],'name'=>['required','string','max:120']]);
        return DB::transaction(function () use ($attribute, $data) {
            $attribute = CatalogAttribute::query()->lockForUpdate()->findOrFail($attribute->id);
            abort_if($attribute->options()->count() >= 100, 422, 'Option limit reached.');
            return response()->json($attribute->options()->create($data), 201);
        });
    }

    public function storeVariant(Request $request, Product $product)
    {
        Gate::authorize('update', $product);
        $data = $request->validate([
            'sku'=>['required','string','max:100','regex:/^[A-Z0-9]+(?:-[A-Z0-9]+)*$/D','not_regex:/^LEGACY-P/','unique:product_variants,sku'],
            'price_minor'=>['required','integer','between:1,99999999'],
            'option_ids'=>['required','array','list','min:1','max:10'],
            'option_ids.*'=>['required','integer','distinct','min:1'],
        ]);
        return DB::transaction(function () use ($product, $data) {
            $product = $this->editable($product);
            abort_if($product->variants()->count() >= 50, 422, 'Variant limit reached.');
            $options = AttributeOption::query()->whereIn('id',$data['option_ids'])->orderBy('id')->get();
            if ($options->count() !== count($data['option_ids']) || $options->pluck('attribute_id')->unique()->count() !== $options->count()) {
                throw ValidationException::withMessages(['option_ids'=>'Select one valid option per attribute.']);
            }
            $fingerprint = DefaultVariant::fingerprint($options->pluck('id')->map(fn ($id)=>(int)$id)->all());
            if ($product->variants()->where('fingerprint',$fingerprint)->exists()) {
                throw ValidationException::withMessages(['option_ids'=>'Combination already exists.']);
            }
            $variant = $product->variants()->create(['sku'=>$data['sku'],'price_minor'=>$data['price_minor'],'currency'=>'USD','fingerprint'=>$fingerprint]);
            foreach ($options as $option) {
                $variant->options()->attach($option->id, ['attribute_id'=>$option->attribute_id]);
            }
            return response()->json($variant->load('options'), 201);
        }, 3);
    }

    public function updateVariant(Request $request, Product $product, int $variant)
    {
        Gate::authorize('update', $product);
        $data = $request->validate(['price_minor'=>['sometimes','required','integer','between:1,99999999'],'active'=>['sometimes','required','boolean']]);
        return DB::transaction(function () use ($product, $variant, $data) {
            $product = $this->editable($product);
            $variant = $product->variants()->lockForUpdate()->findOrFail($variant);
            abort_if($variant->fingerprint === DefaultVariant::fingerprint(), 422, 'Edit simple product price through the product endpoint.');
            $variant->update($data);
            return $variant;
        }, 3);
    }

    public function translation(Request $request, Product $product, string $locale)
    {
        Gate::authorize('update', $product);
        $data = $this->translationData($request, $locale);
        return DB::transaction(fn () => $this->editable($product)->translations()->updateOrCreate(['locale'=>$locale], $data), 3);
    }

    public function categoryTranslation(Request $request, Category $category, string $locale)
    {
        Gate::authorize('create', Product::class);
        $data = $this->translationData($request, $locale);
        return DB::transaction(function () use ($category, $locale, $data) {
            $category = Category::query()->lockForUpdate()->findOrFail($category->id);
            abort_if($category->archived_at, 409);
            return $category->translations()->updateOrCreate(['locale'=>$locale], $data);
        }, 3);
    }

    private function translationData(Request $request, string $locale): array
    {
        abort_unless(in_array($locale, ['en','hi','fr'], true), 422, 'Unsupported locale.');
        return $request->validate(['name'=>['required','string','max:255'],'description'=>['nullable','string','max:10000']]);
    }

    public function uploadMedia(ImageCreateRequest $request, Product $product)
    {
        Gate::authorize('update', $product);
        $data = $request->validate(['position'=>['sometimes','integer','between:0,1000']]);
        $path = $request->file('image')->store('products/media','public');
        abort_if($path === false, 503, 'Upload failed.');
        try {
            $media = DB::transaction(function () use ($product, $path, $data) {
                $product = $this->editable($product);
                abort_if($product->media()->count() >= 20, 422, 'Media limit reached.');
                return $product->media()->create(['path'=>$path,'position'=>$data['position'] ?? 0]);
            }, 3);
        } catch (Throwable $e) {
            Storage::disk('public')->delete($path);
            throw $e;
        }
        return response()->json(['id'=>$media->id,'url'=>'/storage/'.$media->path,'position'=>$media->position],201);
    }

    public function deleteMedia(Product $product, int $media)
    {
        Gate::authorize('update', $product);
        DB::transaction(function () use ($product, $media): void {
            $row = $this->editable($product)->media()->findOrFail($media);
            $row->delete();
            RemoveDetachedProductMedia::dispatch($row->path)->afterCommit();
        }, 3);
        return response()->noContent();
    }

    private function editable(Product $product): Product
    {
        $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
        abort_if($locked->status === ProductStatus::Archived, 409, 'Archived product.');
        return $locked;
    }
}
