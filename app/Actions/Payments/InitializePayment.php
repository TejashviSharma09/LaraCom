<?php

namespace App\Actions\Payments;

use App\Enums\{OrderStatus,PaymentAttemptStatus};
use App\Models\{Order,PaymentAttempt,User};
use App\Payments\{GatewayManager,SandboxGuard};
use Illuminate\Support\Facades\DB;

final class InitializePayment
{
    public function __construct(private GatewayManager $gateways) {}

    public function __invoke(User $owner, int $orderId): PaymentAttempt
    {
        SandboxGuard::requireEnabled();
        [$attempt,$driver,$claimed] = DB::transaction(function () use ($owner,$orderId) {
            $order=Order::query()->where('user_id',$owner->id)->lockForUpdate()->findOrFail($orderId);
            abort_unless($owner->hasVerifiedEmail() && $order->status===OrderStatus::PendingPayment
                && $order->checkout_expires_at?->isFuture(),409,'Checkout expired or unavailable.');
            $attempt=$order->paymentAttempt()->lockForUpdate()->firstOrFail();
            abort_unless($attempt->environment==='sandbox' && $attempt->amount_minor===$order->total_minor
                && ($attempt->pricing_snapshot['payable']??null)===false
                && ($attempt->pricing_snapshot['tax_status']??null)==='synthetic_test_only',409);
            \App\Payments\CheckoutInvariants::holds($order);
            $driver=$this->gateways->driver($attempt->gateway);
            try { $account=$driver->account(); } catch (\Throwable) { abort(503,'Sandbox gateway not configured.'); }
            if ($attempt->status===PaymentAttemptStatus::Ready) {
                abort_unless($attempt->provider_account===$account,409);
                return [$attempt,$driver,false];
            }
            abort_unless($attempt->status===PaymentAttemptStatus::Created,409,'Attempt already in progress or requires reconciliation.');
            $attempt->update(['status'=>PaymentAttemptStatus::Initializing,'provider_account'=>$account,'operation_started_at'=>now()]);
            return [$attempt,$driver,true];
        },3);
        if (!$claimed) { return $attempt; }
        try {
            $session=$driver->initialize($attempt);
            return DB::transaction(function () use ($attempt,$session) {
                Order::query()->lockForUpdate()->findOrFail($attempt->order_id);
                $row=PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
                abort_unless($row->status===PaymentAttemptStatus::Initializing,409);
                $row->update(['status'=>PaymentAttemptStatus::Ready,'provider_order_id'=>$session->providerOrderId,
                    'client_session'=>$session->clientData,'operation_started_at'=>null]);
                return $row;
            },3);
        } catch (\Throwable) {
            // Never retry an ambiguous remote mutation; a crash leaves initializing state for audit.
            PaymentAttempt::query()->whereKey($attempt->id)->where('status',PaymentAttemptStatus::Initializing->value)
                ->update(['status'=>PaymentAttemptStatus::Uncertain->value]);
            abort(503,'Provider response uncertain; manual reconciliation required.');
        }
    }
}
