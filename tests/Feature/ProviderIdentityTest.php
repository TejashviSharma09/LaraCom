<?php

namespace Tests\Feature;

use App\Actions\Auth\ResolveSocialAccount;
use App\DTOs\ProviderIdentity;
use App\Enums\SocialProvider;
use App\Models\User;
use App\Services\ProviderIdentityResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as RemoteUser;
use Mockery;
use Tests\TestCase;

class ProviderIdentityTest extends TestCase
{
    use RefreshDatabase;

    private function remote(array $raw = []): RemoteUser
    {
        return (new RemoteUser)->setRaw($raw)->map([
            'id' => 'provider-subject', 'email' => 'Claimed@Example.test', 'name' => 'Test Customer',
        ])->setToken('test-token-not-a-real-credential');
    }

    public function test_email_claim_must_be_explicitly_verified_and_facebook_is_link_only(): void
    {
        $resolver = app(ProviderIdentityResolver::class);
        foreach ([SocialProvider::Google, SocialProvider::LinkedIn] as $provider) {
            $this->assertNull($resolver->resolve($provider, $this->remote())->verifiedEmail);
            $this->assertNull($resolver->resolve($provider, $this->remote(['email_verified' => 'true']))->verifiedEmail);
            $this->assertSame('claimed@example.test', $resolver->resolve($provider, $this->remote(['email_verified' => true]))->verifiedEmail);
        }
        $this->assertNull($resolver->resolve(SocialProvider::Facebook, $this->remote(['email_verified' => true]))->verifiedEmail);
    }

    public function test_github_requires_a_verified_primary_email_from_provider_endpoint(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.github.com/user/emails*' => Http::response([
            ['email' => 'secondary@example.test', 'primary' => false, 'verified' => true],
            ['email' => 'verified@example.test', 'primary' => true, 'verified' => true],
        ])]);
        $identity = app(ProviderIdentityResolver::class)->resolve(SocialProvider::Github, $this->remote());
        $this->assertSame('verified@example.test', $identity->verifiedEmail);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer test-token-not-a-real-credential'));
    }

    public function test_github_unverified_primary_and_provider_failure_do_not_prove_email(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.github.com/user/emails*' => Http::sequence()
            ->push([['email' => 'unverified@example.test', 'primary' => true, 'verified' => false]])
            ->push([], 403)]);
        $resolver = app(ProviderIdentityResolver::class);
        $this->assertNull($resolver->resolve(SocialProvider::Github, $this->remote())->verifiedEmail);
        $this->assertNull($resolver->resolve(SocialProvider::Github, $this->remote())->verifiedEmail);
    }

    public function test_expired_or_mismatched_callback_context_never_contacts_provider(): void
    {
        Socialite::shouldReceive('driver')->never();
        $this->withSession(['social_oauth' => [
            'provider' => 'google', 'purpose' => 'login', 'user_id' => null, 'expires' => now()->subMinute()->timestamp,
        ]])->get('/api/v1/auth/google/callback')->assertRedirect('/login?error=oauth_failed')->assertSessionMissing('social_oauth');
        $this->withSession(['social_oauth' => [
            'provider' => 'github', 'purpose' => 'login', 'user_id' => null, 'expires' => now()->addMinute()->timestamp,
        ]])->get('/api/v1/auth/google/callback')->assertRedirect('/login?error=oauth_failed')->assertSessionMissing('social_oauth');
        $this->assertGuest('web');
    }

    public function test_link_callback_is_bound_to_original_signed_in_actor(): void
    {
        $initiator = User::factory()->create();
        $other = User::factory()->create();
        $other->markEmailAsVerified();
        Socialite::shouldReceive('driver')->never();
        $this->actingAs($other, 'web')->withSession(['social_oauth' => [
            'provider' => 'google', 'purpose' => 'link', 'user_id' => $initiator->id,
            'expires' => now()->addMinute()->timestamp,
        ]])->get('/api/v1/auth/google/callback')->assertRedirect('/login?error=oauth_failed');
        $this->assertDatabaseCount('social_accounts', 0);
        $this->assertAuthenticatedAs($other, 'web');
    }

    public function test_successful_mocked_link_consumes_context_and_does_not_store_provider_token(): void
    {
        $user = User::factory()->create();
        $user->markEmailAsVerified();
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($this->remote());
        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);

        $this->actingAs($user, 'web')->withSession(['social_oauth' => [
            'provider' => 'google', 'purpose' => 'link', 'user_id' => $user->id,
            'expires' => now()->addMinute()->timestamp,
        ]])->get('/api/v1/auth/google/callback')->assertRedirect('/account?linked=1')
            ->assertSessionMissing('social_oauth');
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google']);
        $this->assertStringNotContainsString('test-token-not-a-real-credential', $user->socialAccounts()->firstOrFail()->toJson());

        $this->get('/api/v1/auth/google/callback')->assertRedirect('/login?error=oauth_failed');
        $this->assertDatabaseCount('social_accounts', 1);
    }

    public function test_other_customer_cannot_unlink_account(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $other->markEmailAsVerified();
        app(ResolveSocialAccount::class)->link($owner, new ProviderIdentity(
            SocialProvider::Google, 'owned-subject', null, 'Owner',
        ));
        $account = $owner->socialAccounts()->firstOrFail();

        $this->actingAs($other, 'web')->deleteJson('/api/v1/user/social-accounts/'.$account->id, [])
            ->assertNotFound();
        $this->assertDatabaseHas('social_accounts', ['id' => $account->id, 'user_id' => $owner->id]);
    }
}
