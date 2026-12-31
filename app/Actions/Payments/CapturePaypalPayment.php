<?php

namespace App\Actions\Payments;

use App\Enums\{OrderStatus,PaymentAttemptStatus,PaymentGateway};
use App\Models\{Order,PaymentAttempt,User};
use App\Payments\{GatewayManager,SandboxGuard};
use App\Payments\Gateways\PaypalGateway;
use Illuminate\Support\Facades\DB;

final class CapturePaypalPayment
{
    public function __construct(private GatewayManager $gateways) {}

    public function __invoke(User $owner,int $orderId): PaymentAttempt
    {
        SandboxGuard::requireEnabled();
        [$attempt,$driver]=DB::transaction(function () use ($owner,$orderId) {
            $order=Order::query()->where('user_id',$owner->id)->lockForUpdate()->findOrFail($orderId);
            abort_unless($owner->hasVerifiedEmail() && $order->status===OrderStatus::PendingPayment && $order->checkout_expires_at?->isFuture(),409);
            $attempt=$order->paymentAttempt()->lockForUpdate()->firstOrFail();
            abort_unless($attempt->gateway===PaymentGateway::PayPal && $attempt->status===PaymentAttemptStatus::Ready
                && $attempt->environment==='sandbox' && $attempt->provider_order_id!==null,409);
            \App\Payments\CheckoutInvariants::holds($order);
            $driver=$this->gateways->driver(PaymentGateway::PayPal);
            abort_unless($driver instanceof PaypalGateway && $driver->account()===$attempt->provider_account,409);
            $attempt->update(['status'=>PaymentAttemptStatus::Capturing,'operation_started_at'=>now()]);
            return [$attempt,$driver];
        },3);
        try { $driver->capture($attempt); }
        catch (\Throwable) {
            PaymentAttempt::query()->whereKey($attempt->id)->where('status',PaymentAttemptStatus::Capturing->value)
                ->update(['status'=>PaymentAttemptStatus::Uncertain->value]);
            abort(503,'Capture uncertain; reconcile before retrying.');
        }
        // No paid state from capture response; Task 3 reads authoritative status.
        return $attempt->fresh();
    }
}
