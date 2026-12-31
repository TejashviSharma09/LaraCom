<?php

namespace App\Console\Commands;

use App\Actions\Checkout\ExpireAtomicCheckout;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Console\Command;

class ExpireCheckouts extends Command
{
    protected $signature = 'laracom:expire-checkouts';
    protected $description = 'Expire due local sandbox checkouts and release stock atomically';

    public function handle(ExpireAtomicCheckout $expire): int
    {
        $count = 0;
        $failed = 0;
        Order::query()->where('status', OrderStatus::PendingPayment->value)
            ->where('checkout_expires_at', '<', now())->select('id')->chunkById(100, function ($orders) use ($expire, &$count, &$failed): void {
                foreach ($orders as $order) {
                    try {
                        $count += (int) $expire($order->id);
                    } catch (\Throwable $e) {
                        report($e);
                        $failed++;
                        $this->error('Checkout '.$order->id.' requires retry or reconciliation.');
                    }
                }
            });
        $this->info("Expired: $count; errors: $failed");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
