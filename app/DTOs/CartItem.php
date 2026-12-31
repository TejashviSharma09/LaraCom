<?php
namespace App\DTOs;

final readonly class CartItem
{
    public function __construct(public ?int $productId, public int $quantity, public ?int $variantId=null) {}
    public static function fromArray(array $item): self
    {
        return new self(isset($item['product_id'])?(int)$item['product_id']:null,(int)$item['quantity'],isset($item['variant_id'])?(int)$item['variant_id']:null);
    }
}
