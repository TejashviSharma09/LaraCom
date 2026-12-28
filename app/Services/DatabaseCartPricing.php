<?php

namespace App\Services;

use App\Contracts\CartPricing;
use App\DTOs\CartItem;
use App\DTOs\CartQuote;
use App\DTOs\PricedCartLine;
use App\Exceptions\InvalidCart;
use App\Models\Product;

final class DatabaseCartPricing implements CartPricing
{
    public function quote(array $items, bool $lockProducts = false): CartQuote
    {
        if (count($items) < 1 || count($items) > 50) {
            throw new InvalidCart('Cart must contain 1 to 50 products.');
        }
        $ids = [];
        foreach ($items as $item) {
            if (! $item instanceof CartItem || $item->productId < 1 || $item->quantity < 1 || $item->quantity > 20
                || isset($ids[$item->productId])) {
                throw new InvalidCart('Invalid or duplicate cart item.');
            }
            $ids[$item->productId] = true;
        }

        $products = Product::query()->whereIn('id', array_keys($ids))->orderBy('id');
        if ($lockProducts) {
            $products->lockForUpdate();
        }
        $products = $products->get(['id', 'title', 'price'])->keyBy('id');
        $lines = [];
        foreach ($items as $item) {
            $product = $products->get($item->productId);
            if (! $product) {
                throw new InvalidCart('A product is no longer available.');
            }
            $lines[] = new PricedCartLine($product->id, $product->title, MinorMoney::fromDecimal((string) $product->price), $item->quantity);
        }

        return new CartQuote(config('checkout.currency'), $lines);
    }
}
