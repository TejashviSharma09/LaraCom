<?php
namespace Tests\Feature;

use App\Services\Database\Phase2SchemaAudit;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase2UpgradeRehearsalTest extends TestCase
{
    public function test_upgrade_and_backfill_preserve_existing_commerce_projection():void
    {
        $name='phase2_upgrade_rehearsal';
        $original=DB::getDefaultConnection();
        $passport=config('passport.connection');
        config(['database.connections.'.$name=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true],
            'passport.connection'=>$name]);
        DB::setDefaultConnection($name);
        try {
            $paths=glob(database_path('migrations/*.php'));
            $old=array_values(array_filter($paths,fn($p)=>basename($p)<'2026_12_30_130200_create_catalog_taxonomy.php'));
            $new=array_values(array_diff($paths,$old));
            $this->assertSame(0,Artisan::call('migrate',['--database'=>$name,'--realpath'=>true,'--path'=>$old,'--force'=>true]));
            $db=DB::connection($name);
            $product=$db->table('products')->insertGetId(['title'=>'Historical','description'=>'Old','image'=>'old.jpg','price'=>'12.34']);
            $order=$db->table('orders')->insertGetId(['first_name'=>'Old','last_name'=>'Buyer','email'=>'old@example.test']);
            $db->table('order_items')->insert(['order_id'=>$order,'product_title'=>'Historical','price'=>'9.00','quantity'=>2]);
            $audit=app(Phase2SchemaAudit::class);
            $before=$audit->inspect($db)['legacy_snapshots'];
            $this->assertSame(0,Artisan::call('migrate',['--database'=>$name,'--realpath'=>true,'--path'=>$new,'--force'=>true]));
            $this->assertSame(0,Artisan::call('laracom:backfill-default-variants',['--apply'=>true,'--confirm'=>true]));
            $after=$audit->inspect($db);
            $this->assertSame($before,$after['legacy_snapshots']);
            $this->assertSame(0,$after['blockers']['reserved_sku_collisions']);
            $variant=$db->table('product_variants')->where('product_id',$product)->first();
            $this->assertSame(1234,(int)$variant->price_minor);
            $this->assertSame('LEGACY-P'.$product,$variant->sku);
            $this->assertSame(0,$db->table('inventories')->count());
            $this->assertNull($db->table('order_items')->first()->variant_id);
            $this->assertNull($db->table('orders')->find($order)->user_id);
        } finally {
            DB::purge($name);
            DB::setDefaultConnection($original);
            config(['passport.connection'=>$passport]);
        }
    }
}
