<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->string('provider_account', 120)->nullable();
            $table->string('provider_order_id', 160)->nullable();
            $table->string('provider_payment_id', 160)->nullable();
            $table->text('client_session')->nullable();
            $table->timestamp('operation_started_at')->nullable();
            $table->unique(['gateway', 'environment', 'provider_account', 'provider_order_id'], 'attempt_provider_order_unique');
            $table->unique(['gateway', 'environment', 'provider_account', 'provider_payment_id'], 'attempt_provider_payment_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->dropUnique('attempt_provider_order_unique');
            $table->dropUnique('attempt_provider_payment_unique');
            $table->dropColumn(['provider_account', 'provider_order_id', 'provider_payment_id', 'client_session', 'operation_started_at']);
        });
    }
};
