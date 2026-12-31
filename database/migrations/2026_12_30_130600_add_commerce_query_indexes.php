<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products',function(Blueprint $t):void{
            $t->index(['brand_id','id'],'products_brand_id_sort_index');
            $t->index(['price','id'],'products_price_sort_index');
        });
        Schema::table('orders',fn(Blueprint $t)=>$t->index(['user_id','id'],'orders_owner_sort_index'));
        Schema::table('order_items',fn(Blueprint $t)=>$t->index(['order_id','id'],'order_items_order_sort_index'));
    }
    public function down():void
    {
        Schema::table('products',function(Blueprint $t):void{$t->dropIndex('products_brand_id_sort_index');$t->dropIndex('products_price_sort_index');});
        Schema::table('orders',fn(Blueprint $t)=>$t->dropIndex('orders_owner_sort_index'));
        Schema::table('order_items',fn(Blueprint $t)=>$t->dropIndex('order_items_order_sort_index'));
    }
};
