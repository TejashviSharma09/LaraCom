<?php

namespace App\Domain\Listeners;

use App\Domain\Events\InventoryLow;
use App\Domain\RecordEffect;

final class RecordStockAlert
{
    public function __construct(private RecordEffect $effects) {}

    public function handle(InventoryLow $event): void
    {
        $this->effects->create($event->outboxId, 'stock_alert', 'inventory-team', [
            'variant_id' => $event->variantId, 'movement_id' => $event->movementId,
            'available_at_crossing' => $event->available, 'threshold' => $event->threshold,
        ], 'pending_delivery');
    }
}
