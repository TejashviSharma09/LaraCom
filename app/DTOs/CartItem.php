<?php

namespace App\DTOs;

final readonly class CartItem
{
    public function __construct(public int $productId, public int $quantity) {}

    public static function fromArray(array $item): self
    {
        return new self((int) $item['product_id'], (int) $item['quantity']);
    }
}
