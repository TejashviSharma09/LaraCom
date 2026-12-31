<?php

namespace App\Payments;

use App\Models\Order;
use Illuminate\Support\Collection;

final class CheckoutInvariants
{
    // Caller holds order lock. Individual inventory rows are locked by reservation operations.
    public static function holds(Order $order): Collection
    {
        $holds=$order->reservations()->orderBy('variant_id')->get();
        $lines=$order->orderItems()->get();
        $items=$lines->keyBy('variant_id');
        if ($holds->isEmpty() || $holds->count()!==$items->count() || $items->count()!==$lines->count()) {
            throw new \LogicException('Reservation snapshot mismatch.');
        }
        foreach ($holds as $hold) {
            $item=$items->get($hold->variant_id);
            if (!$item || $hold->status!=='held' || $hold->quantity!==$item->quantity
                || !$hold->expires_at->equalTo($order->checkout_expires_at)) {
                throw new \LogicException('Reservation snapshot mismatch.');
            }
        }
        return $holds;
    }
}
