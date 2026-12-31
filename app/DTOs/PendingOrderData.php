<?php

namespace App\DTOs;

final readonly class PendingOrderData
{
    /** @param list<CartItem> $items */
    public function __construct(
        public array $items,
        public string $checkoutKey,
        public string $firstName,
        public string $lastName,
        public string $shippingAddress,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            array_map(CartItem::fromArray(...), $data['items']),
            $data['checkout_key'],
            $data['first_name'],
            $data['last_name'],
            $data['shipping_address'],
        );
    }

    public function fingerprint(): string
    {
        $items = array_map(fn (CartItem $item) => [$item->variantId === null ? $item->productId : 'variant:'.$item->variantId, $item->quantity], $this->items);
        usort($items, fn ($a, $b) => is_int($a[0]) && is_int($b[0]) ? $a[0] <=> $b[0] : strcmp((string)$a[0], (string)$b[0]));

        return hash('sha256', json_encode([$items, $this->firstName, $this->lastName, $this->shippingAddress], JSON_THROW_ON_ERROR));
    }
}
