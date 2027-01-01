<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('commerce_transfers',function(Blueprint $t){ $t->timestamp('next_dispatch_at')->nullable();$t->unsignedInteger('dispatch_attempts')->default(0);$t->index(['status','next_dispatch_at']); });
        Schema::create('operation_heartbeats',function(Blueprint $t){$t->string('name',100)->primary();$t->timestamp('last_success_at')->nullable();$t->timestamp('last_failure_at')->nullable();$t->timestamps();});
    }
    public function down(): void {
        Schema::dropIfExists('operation_heartbeats');
        Schema::table('commerce_transfers',function(Blueprint $t){$t->dropIndex(['status','next_dispatch_at']);$t->dropColumn(['next_dispatch_at','dispatch_attempts']);});
    }
};
