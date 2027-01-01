<?php

namespace App\Domain\Listeners;

use App\Domain\Events\OrderShipped;
use App\Domain\RecordEffect;
use App\Models\OrderFulfillment;
use App\Payments\SandboxGuard;
use LogicException;

final class RecordShipmentIntent
{
    public function __construct(private RecordEffect $effects) {}

    public function handle(OrderShipped $event): void
    {
        SandboxGuard::requireEnabled();
        $fulfillment = OrderFulfillment::findOrFail($event->fulfillmentId);
        if ((int) $fulfillment->order_id !== $event->orderId || $fulfillment->status !== 'fulfilled') {
            throw new LogicException('Invalid sandbox fulfillment source.');
        }
        $this->effects->create($event->outboxId, 'shipment_notice', 'order:'.$event->orderId,
            ['order_id' => $event->orderId, 'fulfillment_id' => $event->fulfillmentId, 'environment' => 'sandbox'], 'pending_delivery');
    }
}
