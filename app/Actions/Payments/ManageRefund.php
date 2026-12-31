<?php

namespace App\Actions\Payments;

use App\Actions\Inventory\ReservationService;
use App\Enums\{OrderStatus,PaymentAttemptStatus,PermissionName};
use App\Models\{Order,PaymentAttempt,PaymentRefund,User};
use App\Payments\{CheckoutInvariants,GatewayException,GatewayManager,RefundObservation,SandboxGuard};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageRefund
{
    public function __construct(private GatewayManager $gateways,private ReservationService $reservations) {}

    public function create(User $actor,int $orderId,string $key,int $amount,string $reason): PaymentRefund
    {
        SandboxGuard::requireEnabled();
        abort_unless($actor->hasVerifiedEmail() && $actor->hasAccess(PermissionName::ManageRefunds),403);
        [$refund,$attempt,$driver,$claimed]=DB::transaction(function () use($actor,$orderId,$key,$amount,$reason) {
            $order=Order::query()->lockForUpdate()->findOrFail($orderId);
            $attempt=$order->paymentAttempt()->lockForUpdate()->firstOrFail();
            $refund=$attempt->refunds()->where('operation_key',$key)->first();
            if ($refund) {
                abort_unless($refund->amount_minor===$amount && $refund->reason===$reason,409,'Refund key conflicts.');
                return [$refund,$attempt,null,false];
            }
            abort_unless(in_array($order->status,[OrderStatus::Paid,OrderStatus::PaymentReview],true)
                && in_array($attempt->status,[PaymentAttemptStatus::Succeeded,PaymentAttemptStatus::Review],true)
                && $attempt->environment==='sandbox' && $attempt->provider_payment_id!==null,409);
            $reserved=(int)$attempt->refunds()->where('status','!=','failed')->sum('amount_minor');
            abort_unless($amount>0 && $amount<=$attempt->amount_minor-$reserved,422,'Refund exceeds remaining captured amount.');
            $driver=$this->gateways->driver($attempt->gateway);
            abort_unless($driver->account()===$attempt->provider_account,409);
            $refund=$attempt->refunds()->create(['actor_id'=>$actor->id,'reference'=>(string)Str::uuid(),
                'operation_key'=>$key,'amount_minor'=>$amount,'currency'=>$attempt->currency,'status'=>'submitting','reason'=>$reason]);
            return [$refund,$attempt,$driver,true];
        },3);
        if (!$claimed) { return $refund; }
        try {
            $observation=$driver->refund($attempt,$refund);
            // Persist the provider identifier before applying business effects. If that later
            // transaction fails, the scheduled GET reconciliation can recover this known refund.
            PaymentRefund::query()->whereKey($refund->id)->where('status','submitting')
                ->update(['provider_refund_id'=>$observation->providerId,'status'=>'pending']);
            return $this->apply($refund,$observation);
        } catch (\Throwable) {
            PaymentRefund::query()->whereKey($refund->id)->where('status','submitting')->update(['status'=>'uncertain']);
            return $refund->fresh();
        }
    }

    public function reconcile(int $refundId): PaymentRefund
    {
        SandboxGuard::requireEnabled();
        $refund=PaymentRefund::query()->with('attempt')->findOrFail($refundId);
        if (in_array($refund->status,['succeeded','failed'],true)) { return $refund; }
        $attempt=$refund->attempt;
        $driver=$this->gateways->driver($attempt->gateway);
        if (!$refund->provider_refund_id || $attempt->environment!=='sandbox' || $driver->account()!==$attempt->provider_account) { throw new GatewayException; }
        return $this->apply($refund,$driver->inspectRefund($attempt,$refund));
    }

    private function apply(PaymentRefund $refund,RefundObservation $observation): PaymentRefund
    {
        return DB::transaction(function () use($refund,$observation) {
            $attempt=$refund->attempt()->firstOrFail();
            $order=Order::query()->lockForUpdate()->findOrFail($attempt->order_id);
            $attempt=PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            $row=PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);
            if (in_array($row->status,['succeeded','failed'],true)) { return $row; }
            if ($row->provider_refund_id && $row->provider_refund_id!==$observation->providerId) { throw new GatewayException; }
            $row->update(['provider_refund_id'=>$observation->providerId,'status'=>$observation->state,'last_reconciled_at'=>now()]);
            $refunded=(int)$attempt->refunds()->where('status','succeeded')->sum('amount_minor');
            if ($refunded>$attempt->amount_minor) { throw new GatewayException; }
            if ($refunded===$attempt->amount_minor) {
                if ($order->status===OrderStatus::PaymentReview) {
                    foreach(CheckoutInvariants::holds($order) as $hold) { $this->reservations->release($hold,reviewRefund:true); }
                }
                // A refund is not a product return. Never automatically restock consumed inventory.
                $attempt->update(['status'=>PaymentAttemptStatus::Refunded]);
                $order->update(['status'=>OrderStatus::Refunded]);
            }
            return $row;
        },3);
    }
}
