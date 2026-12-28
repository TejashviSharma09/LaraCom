<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('provider_subject', 191);
            $table->unique(['provider', 'provider_subject']);
            $table->unique(['user_id', 'provider']);
            $table->timestamps();
        });

        // Legacy provider columns are deliberately not imported: old linking trusted email.
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
