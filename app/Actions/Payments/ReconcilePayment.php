<?php

namespace App\Actions\Payments;

use App\Actions\Inventory\ReservationService;
use App\Domain\RecordDomainEvent;
use App\Enums\{OrderStatus,PaymentAttemptStatus};
use App\Models\{CommerceOutbox,Order,PaymentAttempt};
use App\Payments\{CheckoutInvariants,GatewayException,GatewayManager,SandboxGuard};
use Illuminate\Support\Facades\DB;

final class ReconcilePayment
{
    public function __construct(private GatewayManager $gateways,private ReservationService $reservations) {}

    public function __invoke(int $attemptId): string
    {
        SandboxGuard::requireEnabled();
        $attempt=PaymentAttempt::query()->findOrFail($attemptId);
        if ($attempt->environment!=='sandbox' || !$attempt->provider_order_id) { throw new GatewayException; }
        if (in_array($attempt->status,[PaymentAttemptStatus::Refunded,PaymentAttemptStatus::Succeeded,PaymentAttemptStatus::Review,PaymentAttemptStatus::Cancelled,PaymentAttemptStatus::Expired],true)) {
            return $attempt->status->value;
        }
        $driver=$this->gateways->driver($attempt->gateway);
        if ($driver->account()!==$attempt->provider_account) { throw new GatewayException; }
        // Read only, outside transaction. Never trust amount/status in incoming webhook.
        $observation=$driver->inspect($attempt);
        return DB::transaction(function () use ($attempt,$observation): string {
            $order=Order::query()->lockForUpdate()->findOrFail($attempt->order_id);
            $row=PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if (in_array($row->status,[PaymentAttemptStatus::Refunded,PaymentAttemptStatus::Succeeded,PaymentAttemptStatus::Review,PaymentAttemptStatus::Cancelled,PaymentAttemptStatus::Expired],true)) {
                return $row->status->value;
            }
            if ($row->provider_order_id!==$attempt->provider_order_id || $row->provider_account!==$attempt->provider_account
                || $row->amount_minor!==$order->total_minor || $row->currency!==$order->currency || $row->environment!=='sandbox') {
                throw new GatewayException;
            }
            if ($observation->state==='pending') { return 'pending'; }
            if ($order->status!==OrderStatus::PendingPayment) { throw new GatewayException; }
            if ($observation->state==='cancelled') {
                foreach(CheckoutInvariants::holds($order) as $hold) { $this->reservations->release($hold); }
                $row->update(['status'=>PaymentAttemptStatus::Cancelled,'client_session'=>null,'operation_started_at'=>null]);
                $order->update(['status'=>OrderStatus::Expired]);
                return 'cancelled';
            }
            if ($observation->state!=='captured' || !$observation->paymentId) { throw new GatewayException; }
            // A late successful capture is recorded, not silently fulfilled. Holds stay reserved.
            if (!$order->checkout_expires_at?->isFuture()) {
                $row->update(['status'=>PaymentAttemptStatus::Review,'provider_payment_id'=>$observation->paymentId,'client_session'=>null,'operation_started_at'=>null]);
                $order->update(['status'=>OrderStatus::PaymentReview]);
                return 'review';
            }
            foreach(CheckoutInvariants::holds($order) as $hold) { $this->reservations->consume($hold); }
            $row->update(['status'=>PaymentAttemptStatus::Succeeded,'provider_payment_id'=>$observation->paymentId,
                'client_session'=>null,'operation_started_at'=>null]);
            $order->update(['status'=>OrderStatus::Paid]);
            $source = CommerceOutbox::query()->create(['order_id'=>$order->id,'event_type'=>'sandbox_order_paid',
                'payload'=>['order_id'=>$order->id,'payment_reference'=>$row->reference,'environment'=>'sandbox']]);
            // Fan out from the exact Phase 3 event in the same financial transaction.
            app(RecordDomainEvent::class)->paid($source);
            return 'succeeded';
        },3);
    }
}
