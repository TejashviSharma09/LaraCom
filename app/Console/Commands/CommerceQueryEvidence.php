<?php
namespace App\Console\Commands;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CommerceQueryEvidence extends Command
{
    protected $signature='laracom:commerce-query-evidence {--confirm-snapshot} {--user-id=1} {--brand-id=1} {--samples=20}';
    protected $description='Capture read-only catalog/order query plan and local timing evidence';
    public function handle():int
    {
        if (!app()->environment(['local','testing']) || !$this->option('confirm-snapshot')) {
            $this->error('Use a private quiescent snapshot.');return self::FAILURE;
        }
        $db=DB::connection();$driver=$db->getDriverName();
        if (!in_array($driver,['mysql','sqlite'],true)) {return self::FAILURE;}
        $user=max(1,(int)$this->option('user-id'));$brand=max(1,(int)$this->option('brand-id'));
        $samples=min(100,max(5,(int)$this->option('samples')));
        $queries=[
            'catalog_newest'=>$db->table('products')->where(fn($q)=>$q->whereNull('status')->orWhere('status','published'))->orderByDesc('id')->limit(15),
            'catalog_brand'=>$db->table('products')->where('brand_id',$brand)->where(fn($q)=>$q->whereNull('status')->orWhere('status','published'))->orderByDesc('id')->limit(15),
            'orders_owner'=>$db->table('orders')->where('user_id',$user)->orderByDesc('id')->limit(15),
            'variant_lookup'=>$db->table('product_variants')->where('sku','LEGACY-P1'),
        ];
        $report=['driver'=>$driver,'samples'=>$samples,'timing'=>'warm local database queries; no network/browser workload','queries'=>[]];
        foreach ($queries as $name=>$query) {
            $query->get();$times=[];$rows=0;
            for($i=0;$i<$samples;$i++) {
                $start=hrtime(true);$rows=$query->get()->count();$times[]=(hrtime(true)-$start)/1e6;
            }
            sort($times);
            $report['queries'][$name]=['rows'=>$rows,'p50_ms'=>$times[(int)ceil($samples*0.5)-1],'p95_ms'=>$times[(int)ceil($samples*0.95)-1],
                'plan'=>$db->select(($driver==='mysql'?'EXPLAIN ':'EXPLAIN QUERY PLAN ').$query->toSql(),$query->getBindings())];
        }
        $report['dataset']=['products'=>Product::count(),'orders'=>$db->table('orders')->count(),'variants'=>$db->table('product_variants')->count()];
        // Bounded-memory collection practice: no raw records are returned.
        $counts=Product::query()->select('id','status')->lazyById(500)->reduce(function(array $counts,Product $p):array {
            $key=$p->status?->value??'legacy';$counts[$key]=($counts[$key]??0)+1;return $counts;
        },[]);
        $report['catalog_status_counts']=$counts;
        $this->line(json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
