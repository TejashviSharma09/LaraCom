<?php
namespace App\Console\Commands;

use App\Actions\Payments\{ManageRefund,ReconcilePayment};
use App\Models\{PaymentAttempt,PaymentRefund};
use App\Payments\SandboxGuard;
use Illuminate\Console\Command;

class ReconcileSandboxPayments extends Command
{
    protected $signature='laracom:reconcile-payments';
    protected $description='Poll known sandbox provider objects; report unknown outcomes for manual review';
    public function handle(ReconcilePayment $payments,ManageRefund $refunds): int
    {
        if (!SandboxGuard::enabled()) { return self::SUCCESS; }
        $errors=0;
        $attempts=PaymentAttempt::query()->where('environment','sandbox')->whereIn('status',['ready','capturing','uncertain','initializing'])
            ->whereNotNull('provider_order_id')->where(fn($q)=>$q->whereNull('last_reconciled_at')->orWhere('last_reconciled_at','<',now()->subMinutes(2)))
            ->orderBy('last_reconciled_at')->orderBy('id')->limit(25)->get();
        foreach($attempts as $attempt) {
            $attempt->update(['last_reconciled_at'=>now()]);
            try { $payments($attempt->id); } catch(\Throwable) { $errors++;$this->warn('Payment requires reconciliation: '.$attempt->reference); }
        }
        $rows=PaymentRefund::query()->whereIn('status',['pending','uncertain','submitting'])->whereNotNull('provider_refund_id')
            ->where(fn($q)=>$q->whereNull('last_reconciled_at')->orWhere('last_reconciled_at','<',now()->subMinutes(2)))
            ->orderBy('last_reconciled_at')->orderBy('id')->limit(25)->get();
        foreach($rows as $row) {
            $row->update(['last_reconciled_at'=>now()]);
            try { $refunds->reconcile($row->id); } catch(\Throwable) { $errors++;$this->warn('Refund requires reconciliation: '.$row->reference); }
        }
        $unknown=PaymentAttempt::query()->whereIn('status',['uncertain','initializing'])->whereNull('provider_order_id')->where('updated_at','<',now()->subMinutes(2))->count()
            +PaymentRefund::query()->whereIn('status',['submitting','uncertain'])->whereNull('provider_refund_id')->where('updated_at','<',now()->subMinutes(2))->count();
        $this->info("Unknown remote IDs (manual review): $unknown; poll errors: $errors");
        return $errors || $unknown ? self::FAILURE : self::SUCCESS;
    }
}
