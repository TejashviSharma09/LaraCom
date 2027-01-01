<?php
namespace App\Console\Commands;
use App\Jobs\{BuildInvoiceArtifact,PrepareReceipt};
use App\Models\DomainEffect;
use App\Payments\SandboxGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
final class DispatchInvoiceJobs extends Command {
    protected $signature='laracom:dispatch-invoices';
    protected $description='Dispatch durable pending sandbox invoice and receipt chains';
    public function handle(): int {
        if (!SandboxGuard::enabled()) { return self::SUCCESS; }
        DomainEffect::query()->where('channel','invoice_snapshot')->whereIn('status',['recorded','artifact_ready'])
            ->whereExists(fn($q)=>$q->selectRaw('1')->from('domain_effects as receipt')->whereColumn('receipt.outbox_id','domain_effects.outbox_id')->where('receipt.channel','receipt')->where('receipt.status','pending_delivery'))
            ->orderBy('id')->limit(100)->pluck('id')->each(fn($id)=>Bus::chain([new BuildInvoiceArtifact($id),new PrepareReceipt($id)])->onQueue('notifications')->dispatch());
        return self::SUCCESS;
    }
}
