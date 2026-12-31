<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->timestamp('checkout_expires_at')->nullable();
            $table->index(['status', 'checkout_expires_at', 'id'], 'orders_checkout_expiry_index');
        });
        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $table->uuid('reference')->unique();
            $table->string('gateway', 16);
            $table->string('environment', 16);
            $table->string('status', 20);
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->json('pricing_snapshot');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_checkout_expiry_index');
            $table->dropColumn('checkout_expires_at');
        });
    }
};
