<?php
namespace App\Actions\Payments;
use App\Actions\Inventory\ReservationService;
use App\Enums\{OrderStatus,PaymentAttemptStatus};
use App\Models\{Order,User};
use App\Payments\CheckoutInvariants;
use Illuminate\Support\Facades\DB;

final class CancelUnstartedCheckout
{
    public function __construct(private ReservationService $reservations) {}
    public function __invoke(User $owner,int $orderId): Order
    {
        return DB::transaction(function () use($owner,$orderId) {
            $order=Order::query()->where('user_id',$owner->id)->lockForUpdate()->findOrFail($orderId);
            $attempt=$order->paymentAttempt()->lockForUpdate()->firstOrFail();
            abort_unless($owner->hasVerifiedEmail() && $attempt->environment==='sandbox',403);
            if ($order->status===OrderStatus::Cancelled) { return $order; }
            abort_unless($order->status===OrderStatus::PendingPayment && $attempt->status===PaymentAttemptStatus::Created,409,'Remote or uncertain attempt must be reconciled.');
            foreach(CheckoutInvariants::holds($order) as $hold) { $this->reservations->release($hold); }
            $attempt->update(['status'=>PaymentAttemptStatus::Cancelled]);
            $order->update(['status'=>OrderStatus::Cancelled]);
            return $order;
        },3);
    }
}
