<?php

namespace Tests\Feature;

use App\Actions\Auth\ResolveSocialAccount;
use App\DTOs\ProviderIdentity;
use App\Enums\SocialProvider;
use App\Exceptions\SocialIdentityConflict;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Mockery;
use Tests\TestCase;

class SocialAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_callback_without_session_context_does_not_log_in(): void
    {
        $this->get('/api/v1/auth/google/callback')->assertRedirect('/login?error=oauth_failed');
        $this->assertGuest('web');
    }

    public function test_socialite_invalid_state_cannot_authenticate(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);
        $this->withSession(['social_oauth' => [
            'provider' => 'google', 'purpose' => 'login', 'user_id' => null, 'expires' => now()->addMinutes(5)->timestamp,
        ]])->get('/api/v1/auth/google/callback')->assertRedirect('/login?error=oauth_failed');
        $this->assertGuest('web');
    }

    public function test_verified_provider_email_never_auto_links_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'existing@example.test']);
        try {
            app(ResolveSocialAccount::class)->signIn(new ProviderIdentity(SocialProvider::Google, 'external-subject', $user->email, 'Test User'));
            $this->fail('Existing email was auto-linked.');
        } catch (SocialIdentityConflict) {
            $this->assertDatabaseCount('social_accounts', 0);
            $this->assertDatabaseCount('users', 1);
        }
    }

    public function test_unverified_or_missing_provider_email_cannot_create_account(): void
    {
        $this->expectException(SocialIdentityConflict::class);
        app(ResolveSocialAccount::class)->signIn(new ProviderIdentity(SocialProvider::Facebook, 'face-subject', null, 'Test User'));
    }

    public function test_provider_identity_is_stable_and_creates_only_a_customer(): void
    {
        Notification::fake();
        $resolve = app(ResolveSocialAccount::class);
        $identity = new ProviderIdentity(SocialProvider::Google, 'subject-1', 'new@example.test', 'Test User');
        $user = $resolve->signIn($identity);
        $this->assertSame('customer', $user->role->system_key);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertSame($user->id, $resolve->signIn(new ProviderIdentity(SocialProvider::Google, 'subject-1', 'other@example.test', 'New Name'))->id);
        $this->assertDatabaseCount('social_accounts', 1);
    }

    public function test_social_provider_cannot_be_linked_to_two_accounts(): void
    {
        $resolve = app(ResolveSocialAccount::class);
        $first = User::factory()->create();
        $second = User::factory()->create();
        $identity = new ProviderIdentity(SocialProvider::Github, 'subject-2', null, 'Test User');
        $resolve->link($first, $identity);
        $this->expectException(SocialIdentityConflict::class);
        $resolve->link($second, $identity);
    }

    public function test_link_requires_current_password(): void
    {
        $user = User::factory()->create();
        $user->markEmailAsVerified();
        $this->actingAs($user, 'web')->postJson('/api/v1/user/social-accounts/google/link', [
            'current_password' => 'incorrect',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
    }
}
