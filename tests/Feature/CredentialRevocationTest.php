<?php

namespace Tests\Feature;

use App\Actions\Auth\RevokeCredentials;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

class CredentialRevocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_revocation_clears_only_target_users_credentials(): void
    {
        config(['session.driver' => 'database', 'session.connection' => null]);
        $target = User::factory()->create();
        $other = User::factory()->create();
        $client = (string) Str::uuid();
        DB::table('oauth_clients')->insert([
            'id' => $client, 'name' => 'Test client', 'provider' => 'users',
            'redirect_uris' => '[]', 'grant_types' => '["authorization_code","refresh_token"]',
            'revoked' => false,
        ]);
        foreach ([$target, $other] as $user) {
            DB::table('oauth_access_tokens')->insert([
                'id' => 'access-'.$user->id, 'user_id' => $user->id, 'client_id' => $client,
                'scopes' => '[]', 'revoked' => false, 'expires_at' => now()->addHour(),
            ]);
            DB::table('oauth_refresh_tokens')->insert([
                'id' => 'refresh-'.$user->id, 'access_token_id' => 'access-'.$user->id,
                'revoked' => false, 'expires_at' => now()->addDay(),
            ]);
            DB::table(config('session.table'))->insert([
                'id' => 'session-'.$user->id, 'user_id' => $user->id,
                'payload' => base64_encode(serialize([])), 'last_activity' => now()->timestamp,
            ]);
        }
        $targetReset = Password::broker()->createToken($target);
        $otherReset = Password::broker()->createToken($other);

        app(RevokeCredentials::class)($target);

        $this->assertDatabaseHas('oauth_access_tokens', ['id' => 'access-'.$target->id, 'revoked' => true]);
        $this->assertDatabaseHas('oauth_refresh_tokens', ['id' => 'refresh-'.$target->id, 'revoked' => true]);
        $this->assertDatabaseMissing(config('session.table'), ['user_id' => $target->id]);
        $this->assertFalse(Password::broker()->tokenExists($target, $targetReset));
        $this->assertDatabaseHas('oauth_access_tokens', ['id' => 'access-'.$other->id, 'revoked' => false]);
        $this->assertDatabaseHas('oauth_refresh_tokens', ['id' => 'refresh-'.$other->id, 'revoked' => false]);
        $this->assertDatabaseHas(config('session.table'), ['user_id' => $other->id]);
        $this->assertTrue(Password::broker()->tokenExists($other, $otherReset));
    }
}
