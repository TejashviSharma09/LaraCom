<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('event_key', 100)->unique();
            $table->string('event_type', 40);
            $table->unsignedBigInteger('subject_id');
            $table->json('payload');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
            $table->index(['processed_at', 'failed_at', 'available_at', 'id'], 'domain_outbox_ready');
        });
        Schema::create('domain_effects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('outbox_id')->constrained('domain_outbox')->restrictOnDelete();
            $table->string('channel', 40);
            $table->string('recipient_key', 80);
            $table->string('status', 24);
            $table->json('payload');
            $table->timestamps();
            $table->unique(['outbox_id', 'channel', 'recipient_key'], 'domain_effect_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_effects');
        Schema::dropIfExists('domain_outbox');
    }
};
