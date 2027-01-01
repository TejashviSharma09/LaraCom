<?php
namespace App\Jobs;
use App\Models\{CommerceTransfer,Order};
use App\Services\Operations\{Csv,TransferAccess};
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
final class BuildOrderExport implements ShouldQueue {
    use Queueable;
    public int $tries=3; public int $timeout=60;
    public function __construct(public int $transferId) {}
    public function backoff(): array { return [10,30,60]; }
    public function middleware(): array { return [(new WithoutOverlapping('export:'.$this->transferId))->expireAfter(100)->releaseAfter(15)]; }
    public function handle(TransferAccess $access): void {
        $transfer=CommerceTransfer::find($this->transferId);
        if (!$transfer || $transfer->status!=='queued') { return; }
        if (!$access->current($transfer)) { $transfer->newQuery()->whereKey($transfer->id)->where('status','queued')->update(['status'=>'cancelled']); return; }
        $stream=tmpfile(); if (!$stream) { throw new \RuntimeException('Export stream unavailable.'); }
        $path='commerce/exports/'.Str::uuid().'.csv'; $keep=false;
        try {
            fputcsv($stream,['order_id','status','currency','total_minor'],',','"','');
            Order::query()->where('id','<=',$transfer->high_water)->select(['id','status','currency','total_minor'])->chunkById(200,function($rows) use($stream) {
                foreach($rows as $order) { fputcsv($stream,array_map([Csv::class,'cell'],[$order->id,$order->status->value,$order->currency,$order->total_minor]),',','"',''); }
            });
            rewind($stream);
            if (!Storage::disk('local')->put($path,$stream)) { throw new \RuntimeException('Export storage unavailable.'); }
            $keep=DB::transaction(function() use($transfer,$path,$access) {
                $locked=CommerceTransfer::query()->lockForUpdate()->findOrFail($transfer->id);
                if ($locked->status!=='queued') { return false; }
                if (!$access->current($locked)) { $locked->update(['status'=>'cancelled']); return false; }
                $locked->update(['status'=>'completed','artifact'=>$path,'expires_at'=>now()->addDay()]);
                return true;
            },3);
        } finally { fclose($stream); if (!$keep) { Storage::disk('local')->delete($path); } }
    }
    public function failed(?\Throwable $e): void { logger()->warning('Export failed',['transfer_id'=>$this->transferId,'type'=>$e?$e::class:null]); }
}
