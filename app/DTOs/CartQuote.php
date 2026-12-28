<?php

namespace App\DTOs;

final readonly class CartQuote
{
    /** @param list<PricedCartLine> $lines */
    public function __construct(public string $currency, public array $lines) {}

    public function totalMinor(): int
    {
        return array_sum(array_map(fn (PricedCartLine $line) => $line->totalMinor(), $this->lines));
    }

    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'items' => array_map(fn (PricedCartLine $line) => $line->toArray(), $this->lines),
            'total_minor' => $this->totalMinor(),
        ];
    }
}
