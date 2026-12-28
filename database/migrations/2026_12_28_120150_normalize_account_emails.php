<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('users')->selectRaw('LOWER(TRIM(email)) AS normalized')
            ->groupByRaw('LOWER(TRIM(email))')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Duplicate normalized user emails. Resolve before migrating.');
        }
        DB::table('users')->update(['email' => DB::raw('LOWER(TRIM(email))')]);
        // Old reset links and old email spellings are not trusted after normalization.
        DB::table('password_reset_tokens')->delete();
        DB::table('users')->whereNull('password')->orderBy('id')->chunkById(100, function ($users): void {
            foreach ($users as $user) {
                DB::table('users')->where('id', $user->id)->update([
                    'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(48)),
                ]);
            }
        });
    }

    public function down(): void
    {
        // The canonical address and invalidated reset tokens are intentionally irreversible.
    }
};
