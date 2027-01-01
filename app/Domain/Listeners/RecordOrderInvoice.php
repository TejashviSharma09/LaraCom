<?php

namespace App\Domain\Listeners;

use App\Domain\Events\OrderPaid;
use App\Domain\RecordEffect;
use App\Models\CommerceOutbox;
use App\Models\Order;
use App\Payments\SandboxGuard;
use LogicException;

final class RecordOrderInvoice
{
    public function __construct(private RecordEffect $effects) {}

    public function handle(OrderPaid $event): void
    {
        SandboxGuard::requireEnabled();
        $source = CommerceOutbox::findOrFail($event->commerceOutboxId);
        $order = Order::with(['orderItems', 'paymentAttempt'])->findOrFail($event->orderId);
        $attempt = $order->paymentAttempt;
        $pricing = $attempt?->pricing_snapshot ?? [];
        // Use immutable order values, never current product prices or current payment status.
        // Refunds do not erase the original captured-payment fact.
        if ((int) $source->order_id !== $event->orderId || $source->event_type !== 'sandbox_order_paid'
            || ($source->payload['environment'] ?? null) !== 'sandbox' || $order->total_minor === null
            || !$attempt || $attempt->environment !== 'sandbox'
            || $attempt->reference !== ($source->payload['payment_reference'] ?? null)
            || $attempt->amount_minor !== $order->total_minor || $attempt->currency !== $order->currency
            || ($pricing['total_minor'] ?? null) !== $order->total_minor
            || ($pricing['tax_status'] ?? null) !== 'synthetic_test_only'
            || $order->orderItems->isEmpty() || $order->orderItems->contains(fn ($item) => $item->unit_price_minor === null)) {
            throw new LogicException('Invalid sandbox invoice source.');
        }

        $this->effects->create($event->outboxId, 'invoice_snapshot', 'order:'.$order->id, [
            'invoice_reference' => 'SANDBOX-'.$order->id,
            'environment' => 'sandbox',
            'order_id' => $order->id,
            'currency' => $order->currency,
            'total_minor' => $order->total_minor,
            'subtotal_minor' => $pricing['subtotal_minor'],
            'discount_minor' => $pricing['discount_minor'],
            'tax_minor' => $pricing['tax_minor'],
            'shipping_minor' => $pricing['shipping_minor'],
            'tax_status' => 'synthetic_test_only',
            'lines' => $order->orderItems->map(fn ($item) => [
                'variant_id' => $item->variant_id, 'sku' => $item->sku_snapshot,
                'quantity' => $item->quantity, 'unit_price_minor' => $item->unit_price_minor,
            ])->values()->all(),
        ]);
    }
}
