<?php

namespace App\Actions\Checkout;

use App\Actions\Inventory\ReservationService;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use LogicException;

final class ExpireAtomicCheckout
{
    public function __construct(private readonly ReservationService $reservations) {}

    public function __invoke(int $orderId): bool
    {
        return DB::transaction(function () use ($orderId): bool {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if ($order->status !== OrderStatus::PendingPayment || $order->checkout_expires_at === null
                || ! $order->checkout_expires_at->isPast()) {
                return false;
            }

            $attempt = $order->paymentAttempt()->lockForUpdate()->firstOrFail();
            // Future remote/unknown attempts MUST be reconciled, not silently expired.
            if ($attempt->environment !== 'sandbox' || $attempt->status !== PaymentAttemptStatus::Created) {
                return false;
            }

            $holds = $order->reservations()->orderBy('variant_id')->get();
            $items = $order->orderItems()->get()->keyBy('variant_id');
            if ($holds->isEmpty() || $holds->count() !== $items->count() || $items->count() !== $order->orderItems()->count()) {
                throw new LogicException('Checkout reservation mismatch; manual reconciliation required.');
            }
            foreach ($holds as $hold) {
                $item = $items->get($hold->variant_id);
                if ($hold->status !== 'held' || ! $item || $hold->quantity !== $item->quantity
                    || ! $hold->expires_at->equalTo($order->checkout_expires_at)) {
                    throw new LogicException('Unexpected reservation state; manual reconciliation required.');
                }
                $this->reservations->release($hold, expired: true);
            }

            $attempt->update(['status' => PaymentAttemptStatus::Expired]);
            $order->update(['status' => OrderStatus::Expired]);

            return true;
        }, 3);
    }
}
