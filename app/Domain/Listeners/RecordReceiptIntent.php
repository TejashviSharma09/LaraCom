<?php

namespace App\Domain\Listeners;

use App\Domain\Events\OrderPaid;
use App\Domain\RecordEffect;
use App\Models\Order;
use App\Payments\SandboxGuard;

final class RecordReceiptIntent
{
    public function __construct(private RecordEffect $effects) {}

    public function handle(OrderPaid $event): void
    {
        SandboxGuard::requireEnabled();
        $order = Order::findOrFail($event->orderId);
        $this->effects->create($event->outboxId, 'receipt', 'order:'.$order->id,
            ['order_id' => $order->id, 'environment' => 'sandbox'], 'pending_delivery');
    }
}
