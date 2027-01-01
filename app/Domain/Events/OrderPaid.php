<?php

namespace App\Domain\Events;

// Published by the durable relay only; listeners write local transactional effects.
final readonly class OrderPaid
{
    public function __construct(public int $outboxId, public int $orderId, public int $commerceOutboxId) {}
}
