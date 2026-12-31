<?php
namespace App\Actions\Catalog;

use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ChangeProductStatus
{
    public function __invoke(Product $product, ProductStatus $next): Product
    {
        return DB::transaction(function () use ($product, $next): Product {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            if ($locked->status === ProductStatus::Archived && $next !== ProductStatus::Archived) {
                throw ValidationException::withMessages(['status' => 'Archived products cannot be republished.']);
            }
            if ($next === ProductStatus::Published) {
                app(DefaultVariant::class)->ensure($locked);
            }
            if ($locked->status !== $next) {
                $locked->forceFill(['status' => $next, 'published_at' => $next === ProductStatus::Published ? now() : null])->save();
            }

            return $locked;
        }, 3);
    }
}
