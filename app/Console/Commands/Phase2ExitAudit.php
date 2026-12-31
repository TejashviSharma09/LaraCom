<?php
namespace App\Console\Commands;
use App\Actions\Catalog\DefaultVariant;
use App\Services\Database\Phase2SchemaAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Phase2ExitAudit extends Command
{
    protected $signature='laracom:phase2-exit {--confirm-snapshot}';
    protected $description='Read-only Phase 2 reconciliation and manual release gate evidence';
    public function handle(Phase2SchemaAudit $baseline):int
    {
        if (!app()->environment(['local','testing']) || !$this->option('confirm-snapshot')) { $this->error('Use a private quiescent snapshot.');return self::FAILURE; }
        $db=DB::connection();
        $report=$baseline->inspect($db);
        $ledger=$db->table('inventory_movements')->select('inventory_id')->selectRaw('SUM(on_hand_delta) AS hand, SUM(reserved_delta) AS held')->groupBy('inventory_id');
        $held=$db->table('reservations')->where('status','held')->select('variant_id')->selectRaw('SUM(quantity) AS held')->groupBy('variant_id');
        $checks=[
            'legacy_lifecycle_unreviewed'=>$db->table('products')->whereNull('status')->count(),
            'missing_default_variants'=>$db->table('products as p')->leftJoin('product_variants as v',fn($j)=>$j->on('v.product_id','=','p.id')->where('v.fingerprint',DefaultVariant::fingerprint()))->whereNull('v.id')->count(),
            'published_variants_without_stock'=>$db->table('product_variants as v')->join('products as p','p.id','=','v.product_id')->leftJoin('inventories as i','i.variant_id','=','v.id')->where('v.active',true)->where('p.status','published')->whereNull('i.id')->count(),
            'inventory_ledger_mismatch'=>$db->table('inventories as i')->leftJoinSub($ledger,'m','m.inventory_id','=','i.id')->where(fn($q)=>$q->whereNull('m.inventory_id')->orWhereColumn('i.on_hand','!=','m.hand')->orWhereColumn('i.reserved','!=','m.held'))->count(),
            'held_reservation_mismatch'=>$db->table('inventories as i')->leftJoinSub($held,'r','r.variant_id','=','i.variant_id')->whereRaw('i.reserved <> COALESCE(r.held, 0)')->count(),
            'held_without_inventory'=>$db->table('reservations as r')->leftJoin('inventories as i','i.variant_id','=','r.variant_id')->where('r.status','held')->whereNull('i.id')->count(),
            'invalid_variant_prices'=>$db->table('product_variants')->where(fn($q)=>$q->where('price_minor','<',1)->orWhere('price_minor','>',99999999)->orWhere('currency','!=','USD'))->count(),
        ];
        $ready=$report['ready_for_manual_backfill_review'] && array_sum($checks)===0;
        $this->line(json_encode(['baseline_blockers'=>$report['blockers'],'phase2_blockers'=>$checks,'ready_for_manual_review'=>$ready,
            'manual_gates'=>['green Composer/npm audit and CI','production-like MySQL restore/backfill evidence','parallel contention proof','SPA and staging runtime checks','Phase 3 payment authorization remains separate']],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        return $ready?self::SUCCESS:self::FAILURE;
    }
}
