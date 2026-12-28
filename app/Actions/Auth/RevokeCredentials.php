<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

final class RevokeCredentials
{
    public function __invoke(User $user, bool $clearPasswordReset = true): void
    {
        // Passport remains installed for future third-party OAuth clients.
        $user->tokens()->each(function ($token): void {
            $token->revoke();
            $token->refreshToken?->revoke();
        });

        // LaraCom's supported session driver is database.
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table'))
                ->where('user_id', $user->getKey())
                ->delete();
        }

        if ($clearPasswordReset) {
            Password::broker()->deleteToken($user);
        }
    }
}
