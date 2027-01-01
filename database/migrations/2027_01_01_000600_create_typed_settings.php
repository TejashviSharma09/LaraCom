<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void {
        Schema::table('users',fn(Blueprint $t)=>$t->string('locale',8)->nullable());
        Schema::create('store_settings',function(Blueprint $t){
            $t->string('key',90)->primary();$t->json('value');$t->unsignedInteger('version')->default(0);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();
        });
        Schema::create('store_setting_audits',function(Blueprint $t){
            $t->id();$t->string('key',90);$t->unsignedInteger('version');$t->json('previous');$t->json('value');
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('created_at');$t->unique(['key','version']);
        });
        foreach(['store.name'=>'LaraCom','store.locale'=>'en','catalog.low_stock_threshold'=>5,'notifications.email_enabled'=>false,'notifications.whatsapp_enabled'=>false] as $key=>$value) {
            DB::table('store_settings')->insert(['key'=>$key,'value'=>json_encode($value,JSON_THROW_ON_ERROR),'version'=>0,'created_at'=>now(),'updated_at'=>now()]);
        }
    }
    public function down(): void {
        Schema::dropIfExists('store_setting_audits');Schema::dropIfExists('store_settings');
        Schema::table('users',fn(Blueprint $t)=>$t->dropColumn('locale'));
    }
};
