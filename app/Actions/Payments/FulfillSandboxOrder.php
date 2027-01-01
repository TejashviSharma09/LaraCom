<?php
namespace App\Actions\Payments;
use App\Domain\RecordDomainEvent;
use App\Enums\{OrderStatus,PaymentAttemptStatus,PermissionName};
use App\Models\{Order,OrderFulfillment,User};
use App\Payments\SandboxGuard;
use Illuminate\Support\Facades\DB;

final class FulfillSandboxOrder
{
    public function __invoke(User $actor,int $orderId): OrderFulfillment
    {
        SandboxGuard::requireEnabled();
        abort_unless($actor->hasVerifiedEmail() && $actor->hasAccess(PermissionName::ManageFulfillment),403);
        return DB::transaction(function () use($actor,$orderId) {
            $order=Order::query()->lockForUpdate()->findOrFail($orderId);
            $attempt=$order->paymentAttempt()->lockForUpdate()->firstOrFail();
            abort_unless($attempt->environment==='sandbox' && $order->status===OrderStatus::Paid
                && $attempt->status===PaymentAttemptStatus::Succeeded
                && !$attempt->refunds()->where('status','!=','failed')->exists()
                && $order->reservations()->exists() && !$order->reservations()->where('status','!=','consumed')->exists(),409);
            $fulfillment=OrderFulfillment::query()->where('order_id',$orderId)->lockForUpdate()->firstOrFail();
            if ($fulfillment->status==='fulfilled') { return $fulfillment; }
            abort_unless($fulfillment->status==='pending',409);
            $fulfillment->update(['status'=>'fulfilled','actor_id'=>$actor->id,'fulfilled_at'=>now()]);
            // OrderShipped means simulated fulfillment only; no carrier or physical shipment.
            app(RecordDomainEvent::class)->shipped($order->id, $fulfillment->id);
            return $fulfillment;
        },3);
    }
}
