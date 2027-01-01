<?php
namespace App\Console\Commands;
use App\Models\CommerceTransfer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB,Storage};
final class PruneTransfers extends Command {
    protected $signature='laracom:prune-transfers {--apply}';
    protected $description='Preview or remove expired private export artifacts and old staged catalog values';
    public function handle(): int {
        $exports=CommerceTransfer::where('kind','export')->whereNotNull('artifact')->where('expires_at','<=',now())->orderBy('id')->limit(100)->pluck('id');
        $imports=CommerceTransfer::where('kind','import')->whereIn('status',['completed','cancelled','failed'])->where('updated_at','<',now()->subDays(7))->whereHas('rows',fn($q)=>$q->where('data','!=','[]'))->orderBy('id')->limit(100)->pluck('id');
        $this->line('Expired exports: '.$exports->count().'; imports for data minimization: '.$imports->count());
        if (!$this->option('apply')) { return self::SUCCESS; }
        foreach($exports as $id) { DB::transaction(function() use($id) {
            $t=CommerceTransfer::query()->lockForUpdate()->findOrFail($id);
            if ($t->artifact && $t->expires_at?->isPast()) {
                if (Storage::disk('local')->exists($t->artifact) && !Storage::disk('local')->delete($t->artifact)) { throw new \RuntimeException('Export cleanup failed'); }
                $t->update(['artifact'=>null,'status'=>'expired']);
            }
        },3); }
        foreach($imports as $id) { DB::transaction(function() use($id){
            $t=CommerceTransfer::query()->lockForUpdate()->findOrFail($id);
            if (in_array($t->status,['completed','cancelled','failed'],true) && $t->updated_at->lt(now()->subDays(7))) {
                // Never purge unapplied pending rows from failed imports: may still need reviewed retry.
                $t->rows()->whereIn('status',['processed','invalid'])->update(['data'=>'[]']);
            }
        },3); }
        return self::SUCCESS;
    }
}
