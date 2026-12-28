<?php

namespace App\Actions\Auth;

use App\DTOs\ProviderIdentity;
use App\Exceptions\SocialIdentityConflict;
use App\Models\Role;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class ResolveSocialAccount
{
    public function signIn(ProviderIdentity $identity): User
    {
        $created = false;
        $user = DB::transaction(function () use ($identity, &$created): User {
            $account = $this->find($identity);
            if ($account) {
                if ($account->user->isAdministrator()) {
                    throw new SocialIdentityConflict('Administrators use local password authentication.');
                }
                return $account->user;
            }
            if (! $identity->verifiedEmail || User::whereRaw('LOWER(email) = ?', [$identity->verifiedEmail])->exists()) {
                throw new SocialIdentityConflict('Sign in with your existing account and explicitly link the provider.');
            }

            $parts = preg_split('/\s+/', $identity->name, 2);
            $user = User::create([
                'first_name' => $parts[0] ?: 'Store',
                'last_name' => $parts[1] ?? 'Customer',
                'email' => $identity->verifiedEmail,
                'password' => Hash::make(Str::random(48)),
                'role_id' => Role::customer()->id,
            ]);
            $this->link($user, $identity);
            $created = true;

            return $user;
        });

        if ($created) {
            // Independent LaraCom verification is still required for protected resources.
            event(new Registered($user));
        }

        return $user;
    }

    public function link(User $user, ProviderIdentity $identity): void
    {
        DB::transaction(function () use ($user, $identity): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $account = $this->find($identity);
            if ($account) {
                if ((int) $account->user_id !== (int) $user->id) {
                    throw new SocialIdentityConflict('Provider account already linked.');
                }

                return;
            }
            if ($user->socialAccounts()->where('provider', $identity->provider->value)->exists()) {
                throw new SocialIdentityConflict('A different identity is already linked for this provider.');
            }
            $user->socialAccounts()->create([
                'provider' => $identity->provider->value,
                'provider_subject' => hash('sha256', $identity->subject),
            ]);
        });
    }

    private function find(ProviderIdentity $identity): ?SocialAccount
    {
        return SocialAccount::with('user')->where('provider', $identity->provider->value)
            ->where('provider_subject', hash('sha256', $identity->subject))->first();
    }
}
