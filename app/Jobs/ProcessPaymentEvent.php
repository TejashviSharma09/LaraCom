<?php

namespace App\Jobs;

use App\Actions\Payments\ReconcilePayment;
use App\Models\{PaymentAttempt,PaymentEvent};
use App\Payments\SandboxGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ProcessPaymentEvent implements ShouldQueue
{
    use Queueable;
    public int $tries=1;
    public int $timeout=90;
    public function __construct(public int $eventId) { $this->onQueue('payments'); }

    public function handle(ReconcilePayment $reconcile): void
    {
        if (!SandboxGuard::enabled()) { return; }
        $event=DB::transaction(function () {
            $row=PaymentEvent::query()->lockForUpdate()->findOrFail($this->eventId);
            if ($row->status!=='pending' || $row->next_attempt_at?->isFuture()) { return null; }
            $row->increment('attempts');
            // Lease, not correctness boundary. A crash becomes retryable.
            $row->update(['next_attempt_at'=>now()->addMinutes(5)]);
            return $row;
        },3);
        if (!$event) { return; }
        try {
            $attempt=PaymentAttempt::query()->where(['gateway'=>$event->gateway,'provider_account'=>$event->provider_account,
                'provider_order_id'=>$event->provider_order_id,'environment'=>'sandbox'])->firstOrFail();
            $reconcile($attempt->id);
            PaymentEvent::query()->whereKey($event->id)->update(['status'=>'processed','next_attempt_at'=>null]);
        } catch (\Throwable) {
            PaymentEvent::query()->whereKey($event->id)->update(['status'=>$event->attempts>=8?'review':'pending',
                'next_attempt_at'=>now()->addMinutes(min(60,2**min(6,$event->attempts)))]);
        }
    }
}
