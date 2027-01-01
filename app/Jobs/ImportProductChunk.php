<?php
namespace App\Jobs;
use App\Actions\Catalog\SaveProduct;
use App\Models\CommerceTransfer;
use App\Services\Operations\TransferAccess;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class ImportProductChunk implements ShouldQueue {
    use Queueable,Batchable;
    public int $tries=3; public int $timeout=60;
    public function backoff(): array { return [10,30,60]; }
    public function __construct(public int $transferId,public array $rowIds) {}
    public function handle(TransferAccess $access,SaveProduct $save): void {
        foreach ($this->rowIds as $id) {
            if ($this->batch()?->cancelled()) { return; }
            DB::transaction(function () use($id,$access,$save) {
                $transfer=CommerceTransfer::query()->lockForUpdate()->find($this->transferId);
                if (!$transfer || $transfer->status!=='queued') { return; }
                if (!$access->current($transfer)) { $transfer->update(['status'=>'cancelled']); return; }
                $row=$transfer->rows()->lockForUpdate()->find($id);
                if (!$row || $row->status!=='pending') { return; }
                try {
                    $product=$save(null,$row->data);
                    $row->update(['status'=>'processed','product_id'=>$product->id]);
                } catch (ValidationException) { $row->update(['status'=>'invalid','error'=>'catalog validation failed','data'=>[]]); }
                if (!$transfer->rows()->where('status','pending')->exists()) { $transfer->update(['status'=>'completed']); }
            },3);
        }
    }
    public function failed(?\Throwable $e): void {
        // The transfer stays resumable; a scheduled dispatcher can retry pending row IDs.
        logger()->warning('Import chunk failed',['transfer_id'=>$this->transferId,'type'=>$e ? $e::class : null]);
    }
}
