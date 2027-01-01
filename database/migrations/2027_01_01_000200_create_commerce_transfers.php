<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('commerce_transfers', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->uuid('operation_key'); $t->string('kind',20); $t->string('fingerprint',64);
            $t->string('status',24)->default('queued'); $t->unsignedBigInteger('high_water')->nullable();
            $t->string('artifact')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps();
            $t->unique(['user_id','operation_key']); $t->index(['status','id']);
        });
        Schema::create('commerce_transfer_rows', function (Blueprint $t) {
            $t->id(); $t->foreignId('transfer_id')->constrained('commerce_transfers')->cascadeOnDelete();
            $t->unsignedInteger('line'); $t->json('data'); $t->string('status',20)->default('pending');
            $t->string('error',120)->nullable(); $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->unique(['transfer_id','line']);
        });
    }
    public function down(): void { Schema::dropIfExists('commerce_transfer_rows'); Schema::dropIfExists('commerce_transfers'); }
};
