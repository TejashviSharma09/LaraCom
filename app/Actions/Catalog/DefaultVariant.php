<?php
namespace App\Actions\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Database\Phase2SchemaAudit;
use App\Services\MinorMoney;
use Illuminate\Validation\ValidationException;

final class DefaultVariant
{
    public static function fingerprint(array $ids = []): string
    {
        sort($ids, SORT_NUMERIC);
        return hash('sha256', json_encode(array_values($ids), JSON_THROW_ON_ERROR));
    }

    // Caller owns product row lock or has just inserted the product in its transaction.
    public function ensure(Product $product, bool $syncPrice = false): ProductVariant
    {
        $sku = Phase2SchemaAudit::defaultSku($product->id);
        $minor = MinorMoney::fromDecimal((string) $product->price);
        $existing = ProductVariant::query()->whereRaw('LOWER(sku) = ?', [strtolower($sku)])->first();
        if ($existing) {
            if ($existing->sku !== $sku || (int) $existing->product_id !== (int) $product->id || $existing->fingerprint !== self::fingerprint()
                || $existing->currency !== 'USD' || (! $syncPrice && $existing->price_minor !== $minor)) {
                throw ValidationException::withMessages(['sku' => 'Default SKU collision or price drift; reconcile manually.']);
            }
            if ($syncPrice) { $existing->update(['price_minor' => $minor]); }
            return $existing;
        }
        if ($product->variants()->where('fingerprint', self::fingerprint())->exists()) {
            throw ValidationException::withMessages(['sku' => 'Existing default has a different SKU; reconcile manually.']);
        }
        return $product->variants()->create(['sku' => $sku, 'fingerprint' => self::fingerprint(), 'price_minor' => $minor, 'currency' => 'USD']);
    }
}
