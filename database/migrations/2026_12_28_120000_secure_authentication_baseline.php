<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
        });

        if (! DB::table('roles')->whereRaw('LOWER(TRIM(name)) = ?', ['customer'])->exists()) {
            DB::table('roles')->insert(['name' => 'Customer']);
        }

        // Retire legacy browser bearer credentials on deployment.
        DB::table('oauth_access_tokens')->update(['revoked' => true]);
        DB::table('oauth_refresh_tokens')->update(['revoked' => true]);
        DB::table('sessions')->delete();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['email_verified_at', 'remember_token']);
        });

        // Do not revive revoked tokens or remove a role that may own users.
    }
};
