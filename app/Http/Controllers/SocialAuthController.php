<?php

namespace App\Http\Controllers;

use App\Actions\Auth\ResolveSocialAccount;
use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use App\Services\ProviderIdentityResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class SocialAuthController extends Controller
{
    public function redirect(Request $request, string $provider): JsonResponse
    {
        abort_if(Auth::guard('web')->check(), 409, 'Use the account settings to link another sign-in method.');

        return $this->begin($request, $provider, 'login');
    }

    public function link(Request $request, string $provider): JsonResponse
    {
        abort_if($request->user()->isAdministrator(), 403, 'Administrators use local password authentication.');
        $request->validate(['current_password' => ['required', 'string', 'current_password:web']]);

        return $this->begin($request, $provider, 'link');
    }

    public function callback(Request $request, string $provider, ProviderIdentityResolver $resolver, ResolveSocialAccount $accounts): RedirectResponse
    {
        $selected = SocialProvider::tryFrom($provider);
        $context = $request->session()->pull('social_oauth');
        $failed = fn () => redirect('/login?error=oauth_failed')->header('Referrer-Policy', 'no-referrer');

        if (! $selected || ! is_array($context) || ($context['provider'] ?? null) !== $provider
            || ($context['expires'] ?? 0) < now()->timestamp) {
            $request->session()->forget(['state', 'code_verifier']);
            return $failed();
        }

        $linking = ($context['purpose'] ?? null) === 'link';
        $actor = Auth::guard('web')->user();
        if (($linking && (! $actor || ! $actor->hasVerifiedEmail() || $actor->isAdministrator() || $actor->id !== $context['user_id']))
            || (! $linking && $actor)) {
            $request->session()->forget(['state', 'code_verifier']);
            return $failed();
        }

        try {
            // Never call stateless(): Socialite verifies single-use session OAuth state.
            $driver = Socialite::driver($provider);
            if (in_array($selected, [SocialProvider::Google, SocialProvider::Github], true) && method_exists($driver, 'enablePKCE')) {
                $driver->enablePKCE();
            }
            $remote = $driver->user();
            $identity = $resolver->resolve($selected, $remote);
            if ($linking) {
                $accounts->link($actor, $identity);
                $request->session()->regenerate();

                return redirect('/account?linked=1')->header('Referrer-Policy', 'no-referrer');
            }
            $user = $accounts->signIn($identity);
            Auth::guard('web')->login($user);
            $request->session()->regenerate();

            return redirect($user->hasVerifiedEmail() ? '/account' : '/verify-email')->header('Referrer-Policy', 'no-referrer');
        } catch (Throwable $exception) {
            // Avoid logging callback URLs, codes, provider tokens or raw exception messages.
            Log::warning('Social authentication failed', ['provider' => $provider, 'type' => get_class($exception)]);

            return $linking ? redirect('/account?error=link_failed')->header('Referrer-Policy', 'no-referrer') : $failed();
        } finally {
            $request->session()->forget(['state', 'code_verifier']);
        }
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->socialAccounts()->get(['id', 'provider', 'created_at'])]);
    }

    public function unlink(Request $request, SocialAccount $socialAccount): JsonResponse
    {
        abort_unless((int) $socialAccount->user_id === (int) $request->user()->id, 404);
        $request->validate(['current_password' => ['required', 'string', 'current_password:web']]);
        // Current-password verification proves that a local sign-in method remains available.
        $socialAccount->delete();

        return response()->json(['message' => 'Sign-in method removed.']);
    }

    private function begin(Request $request, string $provider, string $purpose): JsonResponse
    {
        $selected = SocialProvider::tryFrom($provider);
        abort_unless($selected, 404);
        abort_unless(config("services.{$provider}.client_id") && config("services.{$provider}.client_secret"), 503, 'Provider is not configured.');

        $driver = Socialite::driver($provider);
        if ($selected === SocialProvider::Github) {
            $driver->scopes(['user:email']);
        }
        // Confidential server-side code exchange with a session-bound state.
        // Enable PKCE for supported providers/drivers; do so consistently in the callback.
        if (in_array($selected, [SocialProvider::Google, SocialProvider::Github], true) && method_exists($driver, 'enablePKCE')) {
            $driver->enablePKCE();
        }
        $url = $driver->redirect()->getTargetUrl();

        $request->session()->put('social_oauth', [
            'provider' => $provider,
            'purpose' => $purpose,
            'user_id' => Auth::guard('web')->id(),
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return response()->json(['redirect_url' => $url]);
    }
}
