<?php
namespace App\Actions\Inventory;

use App\Enums\OrderStatus;
use Carbon\CarbonInterface;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ReservationService
{
    public function __construct(private ApplyInventoryMovement $ledger) {}
    // Internal primitive only: no public reservation/expiry/payment route exists.
    public function hold(Order $order, int $variantId, int $quantity, ?CarbonInterface $expiresAt = null): Reservation
    {
        return DB::transaction(function () use ($order,$variantId,$quantity,$expiresAt) {
            $order=Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->status!==OrderStatus::PendingPayment || $quantity<1 || $quantity>20
                || (int)$order->orderItems()->where('variant_id',$variantId)->sum('quantity')!==$quantity) {
                throw ValidationException::withMessages(['reservation'=>'Order snapshot is not eligible.']);
            }
            $variant=ProductVariant::query()->lockForUpdate()->findOrFail($variantId);
            $inventory=$variant->inventory()->lockForUpdate()->first();
            if (!$inventory || !$variant->active) { throw ValidationException::withMessages(['reservation'=>'Stock is unavailable.']); }
            $reservation=Reservation::query()->where('order_id',$order->id)->where('variant_id',$variantId)->lockForUpdate()->first();
            if ($reservation) {
                if ($reservation->status!=='held' || $reservation->quantity!==$quantity || $reservation->expires_at->isPast()) {
                    throw ValidationException::withMessages(['reservation'=>'Reservation is no longer reusable.']);
                }
                return $reservation;
            }
            $this->ledger->apply($inventory,(string)Str::uuid(),null,0,$quantity,'reservation','order:'.$order->id);
            return Reservation::create(['order_id'=>$order->id,'variant_id'=>$variantId,'quantity'=>$quantity,'status'=>'held','expires_at'=>$expiresAt ?? now()->addMinutes(15)]);
        },3);
    }
    public function release(Reservation $reservation, bool $expired=false, bool $reviewRefund=false): Reservation
    {
        return DB::transaction(function () use ($reservation,$expired,$reviewRefund) {
            $order=Order::query()->lockForUpdate()->findOrFail($reservation->order_id);
            $variant=ProductVariant::query()->lockForUpdate()->findOrFail($reservation->variant_id);
            $inventory=$variant->inventory()->lockForUpdate()->firstOrFail();
            $reservation=Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if (in_array($reservation->status,['released','expired'],true)) { return $reservation; }
            if (($order->status!==OrderStatus::PendingPayment && !($reviewRefund && $order->status===OrderStatus::PaymentReview)) || $reservation->status!=='held' || ($expired && !$reservation->expires_at->isPast())) {
                throw ValidationException::withMessages(['reservation'=>'Invalid release transition.']);
            }
            $this->ledger->apply($inventory,(string)Str::uuid(),null,0,-$reservation->quantity,$expired?'expired':'release','order:'.$order->id);
            $reservation->update(['status'=>$expired?'expired':'released']);
            return $reservation;
        },3);
    }
    // Internal only. Caller holds order and payment locks in the finalization transaction.
    public function consume(Reservation $hold): void
    {
        DB::transaction(function () use ($hold): void {
            $order=Order::query()->lockForUpdate()->findOrFail($hold->order_id);
            $variant=ProductVariant::query()->lockForUpdate()->findOrFail($hold->variant_id);
            $inventory=$variant->inventory()->lockForUpdate()->firstOrFail();
            $row=Reservation::query()->lockForUpdate()->findOrFail($hold->id);
            if ($order->status!==OrderStatus::PendingPayment || $row->status!=='held' || $row->expires_at->isPast()) {
                throw new \LogicException('Cannot consume an invalid reservation.');
            }
            $this->ledger->apply($inventory,(string)Str::uuid(),null,-$row->quantity,-$row->quantity,'sale','order:'.$order->id);
            $row->update(['status'=>'consumed']);
        },3);
    }
}
