<?php
namespace App\Jobs;
use App\Models\DomainEffect;
use App\Payments\SandboxGuard;
use Illuminate\Contracts\Queue\{ShouldQueue,ShouldBeUnique};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
final class BuildInvoiceArtifact implements ShouldQueue, ShouldBeUnique {
    use Queueable;
    public int $tries=3;public int $timeout=30;public int $uniqueFor=180;
    public function __construct(public int $effectId) {}
    public function uniqueId(): string { return 'invoice:'.$this->effectId; }
    public function backoff(): array { return [10,30,60]; }
    public function handle(): void {
        if (!SandboxGuard::enabled()) { return; }
        DB::transaction(function(){
            $effect=DomainEffect::query()->where('channel','invoice_snapshot')->lockForUpdate()->find($this->effectId);
            if (!$effect || $effect->status!=='recorded') { return; }
            // Versioned JSON artifact, no tax invoice or remote file write.
            $effect->update(['status'=>'artifact_ready','payload'=>$effect->payload+['document_version'=>1,'document_kind'=>'sandbox_invoice_json']]);
        },3);
    }
}
