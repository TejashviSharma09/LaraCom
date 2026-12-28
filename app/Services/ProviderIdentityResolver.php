<?php

namespace App\Services;

use App\DTOs\ProviderIdentity;
use App\Enums\SocialProvider;
use App\Exceptions\SocialIdentityConflict;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User;

final class ProviderIdentityResolver
{
    public function resolve(SocialProvider $provider, User $remote): ProviderIdentity
    {
        $subject = (string) $remote->getId();
        if ($subject === '' || strlen($subject) > 191) {
            throw new SocialIdentityConflict('Missing provider identity.');
        }

        $raw = method_exists($remote, 'getRaw') ? $remote->getRaw() : [];
        $email = match ($provider) {
            SocialProvider::Google, SocialProvider::LinkedIn =>
                ($raw['email_verified'] ?? $raw['verified_email'] ?? false) === true ? $remote->getEmail() : null,
            SocialProvider::Github => $this->githubVerifiedEmail($remote),
            // Facebook profile email alone is not proof of verified mailbox ownership.
            SocialProvider::Facebook => null,
        };

        $email = is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 255
            ? Str::lower(trim($email))
            : null;

        return new ProviderIdentity(
            $provider,
            $subject,
            $email,
            Str::limit(trim($remote->getName() ?: 'Store Customer'), 160, ''),
        );
    }

    private function githubVerifiedEmail(User $remote): ?string
    {
        // No access/refresh tokens are persisted. This fixed provider endpoint is used only here.
        $token = $remote->token ?? null;
        if (! is_string($token) || $token === '') {
            return null;
        }
        $response = Http::withToken($token)->acceptJson()->timeout(5)
            ->withOptions(['allow_redirects' => false])
            ->get('https://api.github.com/user/emails', ['per_page' => 100]);
        if (! $response->successful()) {
            return null;
        }
        foreach ((array) $response->json() as $row) {
            if (is_array($row) && ($row['primary'] ?? false) === true && ($row['verified'] ?? false) === true) {
                return is_string($row['email'] ?? null) ? $row['email'] : null;
            }
        }

        return null;
    }
}
