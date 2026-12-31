<?php

namespace App\DTOs;

use App\Enums\PaymentGateway;

final readonly class AtomicCheckoutData
{
    public function __construct(
        public array $items,
        public string $key,
        public string $firstName,
        public string $lastName,
        public ?int $addressId,
        public ?string $shippingAddress,
        public string $shippingMethod,
        public PaymentGateway $gateway,
    ) {}

    public static function fromArray(array $data): self
    {
        $items = array_map(CartItem::fromArray(...), $data['items']);
        usort($items, fn (CartItem $a, CartItem $b) => $a->variantId <=> $b->variantId);

        return new self($items, strtolower($data['checkout_key']), $data['first_name'], $data['last_name'],
            isset($data['address_id']) ? (int) $data['address_id'] : null,
            $data['shipping_address'] ?? null, $data['shipping_method'], PaymentGateway::from($data['gateway']));
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([
            'atomic-checkout-v1', array_map(fn (CartItem $item) => [$item->variantId, $item->quantity], $this->items),
            $this->firstName, $this->lastName, $this->addressId, $this->shippingAddress,
            $this->shippingMethod, $this->gateway->value,
        ], JSON_THROW_ON_ERROR));
    }
}
