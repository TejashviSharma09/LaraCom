<?php
namespace App\Services;

use App\Actions\Catalog\DefaultVariant;
use App\Contracts\CartPricing;
use App\DTOs\CartItem;
use App\DTOs\CartQuote;
use App\DTOs\PricedCartLine;
use App\Exceptions\InvalidCart;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;

final class DatabaseCartPricing implements CartPricing
{
    public function quote(array $items, bool $lockProducts=false, bool $publishedOnly=false): CartQuote
    {
        if (count($items)<1 || count($items)>50 || config('checkout.currency')!=='USD') { throw new InvalidCart('Invalid cart.'); }
        $productIds=[];$variantIds=[];
        foreach ($items as $item) {
            if (!$item instanceof CartItem || ($item->productId===null)===($item->variantId===null)
                || $item->quantity<1 || $item->quantity>20 || ($item->productId??$item->variantId)<1) { throw new InvalidCart('Invalid cart line.'); }
            if ($item->variantId!==null) { $variantIds[]=$item->variantId; } else { $productIds[]=$item->productId; }
        }
        $mapped=ProductVariant::query()->whereIn('id',$variantIds)->pluck('product_id','id');
        $ids=array_unique(array_merge($productIds,$mapped->values()->all()));
        $products=Product::query()->visible()->whereIn('id',$ids)->orderBy('id');
        if ($publishedOnly) { $products->where('status','published'); }
        if ($lockProducts) { $products->lockForUpdate(); }
        $products=$products->get(['id','title','price','status'])->keyBy('id');
        $variants=ProductVariant::query()->whereIn('product_id',$ids)->orderBy('id');
        if ($lockProducts) { $variants->lockForUpdate(); }
        $variants=$variants->get();
        $byId=$variants->keyBy('id');$byProduct=$variants->groupBy('product_id');
        $stocks=Inventory::query()->whereIn('variant_id',$variants->pluck('id'))->orderBy('variant_id');
        if ($lockProducts) { $stocks->lockForUpdate(); }
        $stocks=$stocks->get()->keyBy('variant_id');
        $lines=[];$seen=[];
        foreach ($items as $item) {
            $productId=$item->productId ?? $mapped->get($item->variantId);
            $product=$products->get($productId);
            if (!$product) { throw new InvalidCart('A product is no longer available.'); }
            $variant=null;
            if ($item->variantId!==null) {
                $variant=$byId->get($item->variantId);
                if (!$variant || !$variant->active || (int)$variant->product_id!==(int)$product->id) { throw new InvalidCart('Variant is unavailable.'); }
            } else {
                $allChoices=$byProduct->get($product->id,collect());
                $choices=$allChoices->filter(fn($v)=>$v->active);
                if ($choices->count()===1 && $choices->first()->fingerprint===DefaultVariant::fingerprint()) {
                    $variant=$choices->first();
                } elseif (!$allChoices->isEmpty() || $product->status!==null) { throw new InvalidCart('Choose an unambiguous variant.'); }
            }
            $key=$variant?'v'.$variant->id:'p'.$product->id;
            if (isset($seen[$key])) { throw new InvalidCart('Duplicate cart line.'); }
            $seen[$key]=true;
            if ($variant) {
                $stock=$stocks->get($variant->id);
                if ($variant->currency!=='USD' || $variant->price_minor<1 || $variant->price_minor>99999999
                    || (($item->variantId!==null || $product->status!==null || $stock!==null) && (!$stock || $stock->available()<$item->quantity))) {
                    throw new InvalidCart('Price or stock unavailable.');
                }
                $lines[]=new PricedCartLine($product->id,$product->title,$variant->price_minor,$item->quantity,$variant->id,$variant->sku);
            } else {
                // Compatibility only for the old unreviewed product-ID pending-order workflow.
                $lines[]=new PricedCartLine($product->id,$product->title,MinorMoney::fromDecimal((string)$product->price),$item->quantity);
            }
        }
        return new CartQuote('USD',$lines);
    }
}
