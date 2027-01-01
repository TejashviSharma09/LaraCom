<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('phone_challenges',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->text('recipient');$t->string('recipient_hash',64);$t->string('code_hash',64);
            $t->string('status',20);$t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at');$t->timestamp('consumed_at')->nullable();$t->timestamps();
            $t->index(['user_id','created_at']);$t->index(['recipient_hash','created_at']);
        });
        Schema::create('verified_phones',function(Blueprint $t){
            $t->id();$t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();$t->text('recipient');
            $t->timestamp('verified_at');$t->timestamp('whatsapp_opted_in_at')->nullable();$t->timestamps();
        });
        Schema::create('domain_deliveries',function(Blueprint $t){
            $t->id();$t->foreignId('effect_id')->constrained('domain_effects')->restrictOnDelete();
            $t->string('transport',20);$t->string('status',20);$t->string('provider_sid',100)->nullable()->unique();
            $t->timestamps();$t->unique(['effect_id','transport']);$t->index(['status','updated_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('domain_deliveries');Schema::dropIfExists('verified_phones');Schema::dropIfExists('phone_challenges'); }
};
