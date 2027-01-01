<?php
namespace App\Console\Commands;
use App\Models\CommerceTransfer;
use App\Services\Operations\DispatchTransfer;
use Illuminate\Console\Command;
final class ResumeTransfers extends Command {
    protected $signature='laracom:resume-transfers {--limit=50} {--retry-failed= : Reviewed transfer ID} {--confirm : Acknowledge retry of pending work only}';
    protected $description='Redispatch bounded committed pending transfers or explicitly requeue one failed transfer';
    public function handle(DispatchTransfer $dispatch): int {
        $limit=filter_var($this->option('limit'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
        if (!$limit) { $this->error('Invalid limit');return self::FAILURE; }
        if ($this->option('retry-failed')!==null) {
            $id=filter_var($this->option('retry-failed'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$id || !$this->option('confirm')) { return self::FAILURE; }
            CommerceTransfer::whereKey($id)->where('status','failed')->update(['status'=>'queued','dispatch_attempts'=>0,'next_dispatch_at'=>null]);
        }
        $failures=0;
        foreach(CommerceTransfer::where('status','queued')->where(fn($q)=>$q->whereNull('next_dispatch_at')->orWhere('next_dispatch_at','<=',now()))->orderBy('id')->limit($limit)->get() as $t) {
            try { $dispatch($t); } catch(\Throwable $e) { $failures++;logger()->warning('Transfer redispatch failed',['id'=>$t->id,'type'=>$e::class]); }
        }
        $this->line('Dispatch failures: '.$failures);
        return $failures?self::FAILURE:self::SUCCESS;
    }
}
