<?php
namespace App\Console\Commands;
use App\Enums\{OrderStatus,PaymentAttemptStatus};
use App\Models\{CommerceOutbox,Order,OrderFulfillment};
use App\Payments\SandboxGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ConsumeCommerceOutbox extends Command
{
    protected $signature='laracom:consume-commerce-outbox';
    protected $description='Create local sandbox fulfillment records exactly once from committed events';
    public function handle(): int
    {
        if (!SandboxGuard::enabled()) { return self::SUCCESS; }
        foreach(CommerceOutbox::query()->where('event_type','sandbox_order_paid')->whereNull('published_at')->limit(100)->get() as $event) {
            DB::transaction(function () use($event) {
                $order=Order::query()->lockForUpdate()->findOrFail($event->order_id);
                $attempt=$order->paymentAttempt()->lockForUpdate()->firstOrFail();
                $row=CommerceOutbox::query()->lockForUpdate()->findOrFail($event->id);
                if ($row->published_at) { return; }
                if ($order->status===OrderStatus::Paid && $attempt->status===PaymentAttemptStatus::Succeeded && $attempt->environment==='sandbox') {
                    OrderFulfillment::query()->firstOrCreate(['order_id'=>$order->id],['status'=>'pending']);
                }
                $row->update(['published_at'=>now()]);
            },3);
        }
        return self::SUCCESS;
    }
}
