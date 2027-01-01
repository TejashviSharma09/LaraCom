<?php

namespace App\Domain\Listeners;

use App\Domain\Events\{InventoryLow, OrderPaid, OrderShipped, UserRegistered};
use App\Domain\RecordEffect;

final class RecordDomainAudit
{
    public function __construct(private RecordEffect $effects) {}

    public function handle(InventoryLow|OrderPaid|OrderShipped|UserRegistered $event): void
    {
        $this->effects->create($event->outboxId, 'audit', 'internal', [
            'event' => class_basename($event),
        ]);
    }
}
