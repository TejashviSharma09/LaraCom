<?php
namespace App\Actions\Catalog;

use App\Domain\CatalogInvalidation;
use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveProduct
{
    public function __invoke(?Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data): Product {
            $product = $product ? Product::query()->lockForUpdate()->findOrFail($product->id) : new Product;
            if ($product->status === ProductStatus::Archived) {
                throw ValidationException::withMessages(['product' => 'Archived products are read-only.']);
            }
            if (isset($data['brand_id']) && ! Brand::query()->whereNull('archived_at')->lockForUpdate()->find($data['brand_id'])) {
                throw ValidationException::withMessages(['brand_id' => 'Brand is unavailable.']);
            }
            if (array_key_exists('category_ids', $data)) {
                $ids = $data['category_ids'];
                $categories = Category::query()->whereIn('id', $ids)->whereNull('archived_at')->orderBy('id')->lockForUpdate()->get();
                if ($categories->count() !== count($ids)) {
                    throw ValidationException::withMessages(['category_ids' => 'A category is unavailable.']);
                }
            }
            $product->fill(Arr::except($data, ['category_ids']));
            if (! $product->exists) {
                $product->status = ProductStatus::Draft;
            }
            $product->save();
            app(DefaultVariant::class)->ensure($product, syncPrice: true);
            if (array_key_exists('category_ids', $data)) {
                $product->categories()->sync($data['category_ids']);
                // Pivot sync uses bulk SQL; model observers cannot see those writes.
                app(CatalogInvalidation::class)->afterCommit();
            }

            return $product;
        }, 3);
    }
}
