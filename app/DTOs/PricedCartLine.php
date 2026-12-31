<?php

namespace App\DTOs;

final readonly class PricedCartLine
{
    public function __construct(
        public int $productId,
        public string $title,
        public int $unitPriceMinor,
        public int $quantity,
        public ?int $variantId = null,
        public ?string $sku = null,
    ) {}

    public function totalMinor(): int
    {
        return $this->unitPriceMinor * $this->quantity;
    }

    public function toArray(): array
    {
        return [
            'product_id' => $this->productId,
            'title' => $this->title,
            'unit_price_minor' => $this->unitPriceMinor,
            'quantity' => $this->quantity,
            'variant_id' => $this->variantId,
            'sku' => $this->sku,
            'total_minor' => $this->totalMinor(),
        ];
    }
}
