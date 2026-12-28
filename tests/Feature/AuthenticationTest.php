<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Strong-Test-Pass!123';

    private function customer(bool $verified = false): User
    {
        $user = User::factory()->create(['password' => Hash::make(self::PASSWORD)]);
        if ($verified) {
            $user->markEmailAsVerified();
        }

        return $user;
    }

    private function registration(array $extra = []): array
    {
        return array_merge([
            'first_name' => 'Alice',
            'last_name' => 'Example',
            'email' => 'alice@example.test',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $extra);
    }

    public function test_public_registration_rejects_role_injection(): void
    {
        $admin = Role::where('system_key', 'admin')->firstOrFail();
        $this->postJson('/api/v1/register', $this->registration(['role_id' => $admin->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('role_id');
        $this->assertDatabaseMissing('users', ['email' => 'alice@example.test']);
    }

    public function test_registration_assigns_customer_and_sends_verification(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/register', $this->registration())->assertCreated();
        $user = User::where('email', 'alice@example.test')->firstOrFail();
        $this->assertSame('Customer', $user->role->name);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registration_rejects_weak_unconfirmed_password(): void
    {
        $this->postJson('/api/v1/register', $this->registration(['password' => 'short']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_session_login_and_logout_do_not_expose_a_bearer_token(): void
    {
        $user = $this->customer();
        $response = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk();
        $this->assertArrayNotHasKey('token', $response->json());
        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson('/api/v1/user')->assertOk()->assertJsonPath('data.email', $user->email);
        $this->postJson('/api/v1/logout')->assertOk();
        $this->assertGuest('web');
    }

    public function test_legacy_default_password_cannot_be_used_to_login(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password')]);
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertUnauthorized();
    }

    public function test_invalid_login_is_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/login', ['email' => 'nobody@example.test', 'password' => 'wrong'])
                ->assertUnauthorized();
        }
        $this->postJson('/api/v1/login', ['email' => 'nobody@example.test', 'password' => 'wrong'])
            ->assertStatus(429);
    }

    public function test_unverified_user_cannot_access_verified_routes(): void
    {
        $this->actingAs($this->customer(), 'web')
            ->getJson('/api/v1/users')->assertForbidden();
    }

    public function test_signed_verification_link_verifies_authenticated_account(): void
    {
        $user = $this->customer();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(10), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
        $this->actingAs($user, 'web')->get($url)->assertRedirect('/verify-email?verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_unsigned_verification_link_is_rejected(): void
    {
        $user = $this->customer();
        $this->actingAs($user, 'web')->get('/email/verify/'.$user->id.'/'.sha1($user->email))
            ->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_reset_request_does_not_disclose_account_existence(): void
    {
        Notification::fake();
        $user = $this->customer();
        $known = $this->postJson('/api/v1/forgot-password', ['email' => $user->email])->assertOk()->json();
        $unknown = $this->postJson('/api/v1/forgot-password', ['email' => 'unknown@example.test'])->assertOk()->json();
        $this->assertSame($known, $unknown);
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_password_reset_consumes_token(): void
    {
        $user = $this->customer();
        $token = Password::broker()->createToken($user);
        $data = ['email' => $user->email, 'token' => $token, 'password' => 'New-Strong-Pass!456', 'password_confirmation' => 'New-Strong-Pass!456'];
        $this->postJson('/api/v1/reset-password', $data)->assertOk();
        $this->assertTrue(Hash::check($data['password'], $user->fresh()->password));
        $this->postJson('/api/v1/reset-password', $data)->assertUnprocessable();
    }

    public function test_password_change_requires_current_password(): void
    {
        $user = $this->customer(true);
        $this->actingAs($user, 'web')->putJson('/api/v1/user/password', [
            'current_password' => 'wrong',
            'password' => 'New-Strong-Pass!456',
            'password_confirmation' => 'New-Strong-Pass!456',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    public function test_password_change_ends_current_session(): void
    {
        $user = $this->customer(true);
        $this->actingAs($user, 'web')->putJson('/api/v1/user/password', [
            'current_password' => self::PASSWORD,
            'password' => 'New-Strong-Pass!456',
            'password_confirmation' => 'New-Strong-Pass!456',
        ])->assertOk();
        $this->assertGuest('web');
        $this->assertTrue(Hash::check('New-Strong-Pass!456', $user->fresh()->password));
    }

    public function test_email_change_requires_current_password_and_reverification(): void
    {
        Notification::fake();
        $user = $this->customer(true);
        $this->actingAs($user, 'web')->putJson('/api/v1/user/info', [
            'email' => 'changed@example.test',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/v1/user/info', [
            'email' => 'changed@example.test',
            'current_password' => self::PASSWORD,
        ])->assertOk();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertGuest('web');
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_customer_cannot_create_users_or_roles(): void
    {
        $this->actingAs($this->customer(true), 'web')
            ->postJson('/api/v1/users', [])->assertForbidden();
        $this->postJson('/api/v1/roles', [])->assertForbidden();
    }

    public function test_social_callback_requires_oauth_session_state(): void
    {
        $this->get('/api/v1/auth/google/callback')->assertRedirect('/login?error=oauth_failed');
    }

    public function test_legacy_cookie_and_bearer_are_not_browser_credentials(): void
    {
        $this->withCookie('jwt', 'legacy-value')->withHeader('Authorization', 'Bearer legacy-value')
            ->getJson('/api/v1/user')->assertUnauthorized();
    }
}
