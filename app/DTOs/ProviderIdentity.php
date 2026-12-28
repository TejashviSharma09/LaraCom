<?php

namespace App\DTOs;

use App\Enums\SocialProvider;

final readonly class ProviderIdentity
{
    public function __construct(
        public SocialProvider $provider,
        public string $subject,
        public ?string $verifiedEmail,
        public string $name,
    ) {}
}
