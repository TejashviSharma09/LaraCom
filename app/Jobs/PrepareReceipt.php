<?php
namespace App\Jobs;
use App\Models\DomainEffect;
use App\Payments\SandboxGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
final class PrepareReceipt implements ShouldQueue {
    use Queueable;
    public int $tries=3;public int $timeout=30;
    public function __construct(public int $effectId) {}
    public function handle(): void {
        if (!SandboxGuard::enabled()) { return; }
        DB::transaction(function(){
            $invoice=DomainEffect::query()->where('channel','invoice_snapshot')->lockForUpdate()->find($this->effectId);
            if (!$invoice || $invoice->status!=='artifact_ready') { return; }
            DomainEffect::query()->where('outbox_id',$invoice->outbox_id)->where('channel','receipt')
                ->where('status','pending_delivery')->update(['status'=>'ready_for_delivery']);
        },3);
    }
}
