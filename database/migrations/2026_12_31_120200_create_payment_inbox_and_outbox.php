<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payment_events',function(Blueprint $t): void {
            $t->id();$t->string('gateway',16);$t->string('provider_account',120);
            $t->string('event_id',160);$t->string('event_type',100);$t->string('provider_order_id',160);
            $t->string('payload_hash',64);$t->string('status',20)->default('pending');
            $t->unsignedInteger('attempts')->default(0);$t->timestamp('next_attempt_at')->nullable();$t->timestamps();
            $t->unique(['gateway','provider_account','event_id'],'payment_event_unique');
            $t->index(['status','next_attempt_at','id']);
        });
        Schema::create('commerce_outbox',function(Blueprint $t): void {
            $t->id();$t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->string('event_type',60);$t->json('payload');$t->timestamp('published_at')->nullable();$t->timestamps();
            $t->unique(['order_id','event_type']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('commerce_outbox');
        Schema::dropIfExists('payment_events');
    }
};
