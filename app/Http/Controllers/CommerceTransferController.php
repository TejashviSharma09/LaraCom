<?php
namespace App\Http\Controllers;
use App\Models\{CommerceTransfer,Order,User};
use App\Services\Operations\{Csv,DispatchTransfer,TransferAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
final class CommerceTransferController extends Controller {
    public function store(Request $request,string $kind,TransferAccess $access,Csv $csv,DispatchTransfer $dispatch) {
        abort_unless($access->allowed($request->user(),$kind),403);
        $data=$request->validate(['operation_key'=>'required|uuid','file'=>$kind==='import'?'required|file|max:1024':'prohibited']);
        $file=$request->file('file');
        $fingerprint=$file?hash_file('sha256',$file->getRealPath()):hash('sha256','order-export-v1');
        $rows=$file?$csv->stage($file->getRealPath()):[];
        $transfer=DB::transaction(function() use($request,$kind,$data,$fingerprint,$rows) {
            $user=User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $existing=CommerceTransfer::where('user_id',$user->id)->where('operation_key',$data['operation_key'])->first();
            if ($existing) { abort_unless($existing->kind===$kind && hash_equals($existing->fingerprint,$fingerprint),409); return $existing; }
            $highWater=$kind==='export'?(int)Order::max('id'):null;
            abort_if($kind==='export' && Order::where('id','<=',$highWater)->count()>10000,422,'Export requires a narrower offline report.');
            $t=CommerceTransfer::create(['user_id'=>$user->id,'operation_key'=>$data['operation_key'],'kind'=>$kind,'fingerprint'=>$fingerprint,'high_water'=>$highWater]);
            foreach($rows as $row) { $t->rows()->create($row); }
            return $t;
        },3);
        // A committed transfer is durable even if broker dispatch fails; operations can resume.
        try { $dispatch($transfer->fresh()); } catch(\Throwable $e) { logger()->warning('Transfer dispatch failed',['id'=>$transfer->id,'type'=>$e::class]); }
        return response()->json(['data'=>$transfer->fresh()],202);
    }
    private function authorizeTransfer(Request $r,CommerceTransfer $transfer,TransferAccess $access): void {
        abort_unless((int)$transfer->user_id===(int)$r->user()->id && $access->allowed($r->user(),$transfer->kind),404);
    }
    public function show(Request $r,CommerceTransfer $transfer,TransferAccess $access) {
        $this->authorizeTransfer($r,$transfer,$access);
        return response()->json(['data'=>$transfer,'counts'=>$transfer->rows()->selectRaw('status,count(*) as total')->groupBy('status')->pluck('total','status'),
            'errors'=>$transfer->rows()->where('status','invalid')->orderBy('line')->paginate(100,['line','error'])]);
    }
    public function download(Request $r,CommerceTransfer $transfer,TransferAccess $access) {
        $this->authorizeTransfer($r,$transfer,$access);
        abort_unless($transfer->kind==='export' && $transfer->status==='completed' && $transfer->expires_at?->isFuture() && $transfer->artifact && Storage::disk('local')->exists($transfer->artifact),404);
        return Storage::disk('local')->download($transfer->artifact,'orders.csv',['Cache-Control'=>'private, no-store']);
    }
    public function errors(Request $r,CommerceTransfer $transfer,TransferAccess $access) {
        $this->authorizeTransfer($r,$transfer,$access); abort_unless($transfer->kind==='import',404);
        return response()->streamDownload(function() use($transfer){
            $out=fopen('php://output','w'); fputcsv($out,['line','error'],',','"','');
            $transfer->rows()->where('status','invalid')->chunkById(100,function($rows) use($out){ foreach($rows as $row){ fputcsv($out,[$row->line,Csv::cell($row->error)],',','"',''); } });
            fclose($out);
        },'import-errors.csv',['Cache-Control'=>'private, no-store']);
    }
    public function cancel(Request $r,CommerceTransfer $transfer,TransferAccess $access) {
        $this->authorizeTransfer($r,$transfer,$access);
        CommerceTransfer::whereKey($transfer->id)->where('status','queued')->update(['status'=>'cancelled']);
        return response()->json(['data'=>$transfer->fresh()]);
    }
}
