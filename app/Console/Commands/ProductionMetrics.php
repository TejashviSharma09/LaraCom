<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

class ProductionMetrics extends Command
{
    protected $signature = 'laracom:metrics {--check : Exit nonzero when operational thresholds are breached}';

    protected $description = 'Private aggregate operations snapshot; no customer or provider payloads';

    public function handle(): int
    {
        try {
            $metrics = [
                'failed_jobs' => DB::table('failed_jobs')->count(),
                'domain_pending' => DB::table('domain_outbox')->whereNull('processed_at')->count(),
                'domain_stale' => DB::table('domain_outbox')->whereNull('processed_at')->where('created_at', '<', now()->subMinutes(10))->count(),
                'commerce_stale' => DB::table('commerce_outbox')->whereNull('published_at')->where('created_at', '<', now()->subMinutes(10))->count(),
                'payment_events_stale' => DB::table('payment_events')->whereIn('status', ['pending', 'processing'])->where('created_at', '<', now()->subMinutes(10))->count(),
                'payment_review' => DB::table('payment_attempts')->whereIn('status', ['uncertain', 'review'])->count(),
                'refund_review' => DB::table('payment_refunds')->whereIn('status', ['uncertain', 'review'])->count(),
                'amount_mismatches' => DB::table('payment_attempts')->join('orders', 'orders.id', '=', 'payment_attempts.order_id')
                    ->whereColumn('payment_attempts.amount_minor', '!=', 'orders.total_minor')->count(),
                'expired_held_orders' => DB::table('orders')->where('status', 'pending_payment')->where('checkout_expires_at', '<', now()->subMinutes(5))->count(),
                'scheduler_stale' => ! DB::table('operation_heartbeats')->where('name', 'laracom:expire-checkouts')->where('last_success_at', '>=', now()->subMinutes(5))->exists(),
            ];
            foreach (['default', 'payments', 'notifications', 'imports', 'exports', 'reports'] as $queue) {
                $metrics['queue_'.$queue] = Queue::size($queue);
            }
            $this->line(json_encode($metrics, JSON_THROW_ON_ERROR));

            if ($this->option('check') && ($metrics['failed_jobs'] || $metrics['domain_stale'] || $metrics['commerce_stale']
                || $metrics['payment_events_stale'] || $metrics['payment_review'] || $metrics['refund_review'] || $metrics['amount_mismatches'] || $metrics['expired_held_orders'] || $metrics['scheduler_stale']
                || max(array_intersect_key($metrics, array_flip(['queue_default', 'queue_payments', 'queue_notifications', 'queue_imports', 'queue_exports', 'queue_reports']))) > 100)) {
                return self::FAILURE;
            }

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('metrics unavailable');

            return self::FAILURE;
        }
    }
}
