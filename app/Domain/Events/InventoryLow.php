<?php

namespace App\Domain\Events;

// Published by the durable relay only; listeners write local transactional effects.
final readonly class InventoryLow
{
    public function __construct(public int $outboxId, public int $variantId, public int $movementId, public int $available, public int $threshold) {}
}
