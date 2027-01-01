<?php
namespace App\Services\Operations;
use App\Jobs\{BuildOrderExport,ImportProductChunk};
use App\Models\CommerceTransfer;
use Illuminate\Support\Facades\{Bus,DB};
final class DispatchTransfer {
    public function __invoke(CommerceTransfer $transfer): void {
        $transfer=DB::transaction(function() use($transfer) {
            $row=CommerceTransfer::query()->lockForUpdate()->findOrFail($transfer->id);
            if ($row->status!=='queued' || $row->next_dispatch_at?->isFuture()) { return null; }
            if ($row->dispatch_attempts>=5) { $row->update(['status'=>'failed']); return null; }
            $row->update(['next_dispatch_at'=>now()->addMinutes(5),'dispatch_attempts'=>$row->dispatch_attempts+1]);
            return $row;
        },3);
        if (!$transfer) { return; }
        if ($transfer->kind==='export') { BuildOrderExport::dispatch($transfer->id)->onQueue('exports'); return; }
        $jobs=[];
        foreach ($transfer->rows()->where('status','pending')->pluck('id')->chunk(50) as $chunk) {
            $jobs[]=new ImportProductChunk($transfer->id,$chunk->values()->all());
        }
        if (!$jobs) { $transfer->newQuery()->whereKey($transfer->id)->where('status','queued')->update(['status'=>'completed']); return; }
        Bus::batch($jobs)->name('catalog-import-'.$transfer->id)->onQueue('imports')->allowFailures()->dispatch();
    }
}
