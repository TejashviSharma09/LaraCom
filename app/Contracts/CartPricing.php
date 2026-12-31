<?php

namespace App\Contracts;

use App\DTOs\CartItem;
use App\DTOs\CartQuote;

interface CartPricing
{
    /** @param list<CartItem> $items */
    public function quote(array $items, bool $lockProducts = false, bool $publishedOnly = false): CartQuote;
}
