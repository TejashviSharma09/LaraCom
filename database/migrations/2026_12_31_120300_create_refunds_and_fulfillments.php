<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payment_attempts',fn(Blueprint $t)=>$t->timestamp('last_reconciled_at')->nullable());
        Schema::create('payment_refunds',function(Blueprint $t): void {
            $t->id();$t->foreignId('payment_attempt_id')->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('reference')->unique();$t->uuid('operation_key');$t->unsignedBigInteger('amount_minor');
            $t->string('currency',3);$t->string('status',20);$t->string('provider_refund_id',160)->nullable();
            $t->string('reason',200);$t->timestamp('last_reconciled_at')->nullable();$t->timestamps();
            $t->unique(['payment_attempt_id','operation_key']);
            $t->unique(['payment_attempt_id','provider_refund_id']);
            $t->index(['status','last_reconciled_at','id']);
        });
        Schema::create('order_fulfillments',function(Blueprint $t): void {
            $t->id();$t->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $t->string('status',20);$t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('fulfilled_at')->nullable();$t->timestamps();
        });
        foreach (['manage_refunds','manage_fulfillment'] as $name) {
            DB::table('permissions')->insertOrIgnore(['name'=>$name]);
        }
    }
    public function down(): void
    {
        Schema::dropIfExists('order_fulfillments');
        Schema::dropIfExists('payment_refunds');
        Schema::table('payment_attempts',fn(Blueprint $t)=>$t->dropColumn('last_reconciled_at'));
    }
};
