<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 32)->default('legacy_unverified')->index();
            $table->string('currency', 3)->nullable();
            $table->unsignedBigInteger('total_minor')->nullable();
            $table->text('shipping_address')->nullable();
            $table->uuid('checkout_key')->nullable();
            $table->string('checkout_fingerprint', 64)->nullable();
            $table->unique(['user_id', 'checkout_key']);
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('unit_price_minor')->nullable();
        });
        // Historical totals and ownership were client controlled. Never infer paid state
        // or ownership from legacy order email, and never auto-backfill a paid amount.
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn('unit_price_minor');
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'checkout_key']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'currency', 'total_minor', 'shipping_address', 'checkout_key', 'checkout_fingerprint']);
        });
    }
};
